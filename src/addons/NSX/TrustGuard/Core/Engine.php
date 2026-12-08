<?php
/**
 * Runs one check from submitted item to verdict, with no XenForo calls.
 *
 *   prepare(): extract links (edits: only links the edit added) and bail out
 *              if there is nothing to score
 *   run():     read history through the $fetchCounters callback (one query
 *              on a live forum), score the signals, update the decaying user
 *              score, map it to a tier and actions, and attach the writes to
 *              perform after save
 *
 * Service\Checker wraps this with XenForo lookups and storage; the tests
 * drive it directly with in-memory history.
 */

namespace NSX\TrustGuard\Core;

use NSX\TrustGuard\Signal\Registry;

class Engine
{
    const STATE_DEFAULTS = [
        'score' => 0.0,
        'score_date' => 0,
        'hold_links_until' => 0,
        'last_alert_date' => 0,
        'dampen_until' => 0,
        'fingerprints' => '',
        'countries' => '',
        'link_items' => 0,
        'last_seen' => 0,
    ];

    private $settings;
    private $hasher;
    private $extractor;
    private $scorer;

    /**
     * @param string[]               $ownDomains Registrable domains of the forum.
     * @param SignalInterface[]|null $signals    Defaults to Signal\Registry::all().
     */
    public function __construct(Settings $settings, Hasher $hasher, array $ownDomains = [], ?array $signals = null)
    {
        $this->settings = $settings;
        $this->hasher = $hasher;
        $this->extractor = new LinkExtractor($ownDomains);
        $this->scorer = new Scorer($signals === null ? Registry::all() : $signals);
    }

    /**
     * Extract links and decide whether the item needs scoring at all.
     * Cheap: no history and no database work.
     *
     * @return Prepared|null Null when the item carries nothing to score.
     */
    public function prepare(Draft $draft)
    {
        $extract = $this->extractor->extract($draft->message);
        $links = $this->linksToScore($draft, $extract);

        if (!$links && $draft->contentType !== Draft::TYPE_CONVERSATION) {
            return null;
        }
        return new Prepared($draft, $extract, $links);
    }

    /**
     * @param array    $state         User state row (STATE_DEFAULTS shape).
     * @param callable $fetchCounters function(array $keys): array of rows keyed by HistoryPlanner::key().
     */
    public function run(Prepared $prepared, Account $account, array $state, callable $fetchCounters, $now)
    {
        $draft = $prepared->draft;
        $state = array_merge(self::STATE_DEFAULTS, $state);

        $context = $this->buildContext($draft, $account, $prepared->extract, $prepared->links, $state, $now);
        $planner = new HistoryPlanner($this->settings, $this->hasher, $now);
        $keys = $planner->plan($context, $draft);
        $rows = $keys ? $fetchCounters($keys) : [];
        $newState = $planner->apply($context, is_array($rows) ? $rows : [], $state);
        $newState = $this->trackCountry($context, $account, $newState);

        $result = $this->scorer->score($context);
        return $this->decide($context, $account, $result, $state, $newState, $planner->pendingRows(), $now);
    }

    // Steps

    /**
     * @return Link[]
     */
    private function linksToScore(Draft $draft, ExtractResult $extract)
    {
        if (!$draft->isEdit()) {
            return array_values($extract->links);
        }
        $before = $this->extractor->extract($draft->previousMessage)->links;
        return array_values(array_diff_key($extract->links, $before));
    }

    private function buildContext(Draft $draft, Account $account, ExtractResult $extract, array $links, array $state, $now)
    {
        $c = new Context($this->settings, $extract, $now);
        $c->links = $links;

        $c->userId = (int) $account->userId;
        $c->registerDate = (int) $account->registerDate;
        $c->messageCount = (int) $account->messageCount;
        $c->previousActivity = (int) $account->previousActivity;
        $c->passwordChangedAt = (int) $account->passwordChangedAt;
        $c->emailChangedAt = (int) $account->emailChangedAt;
        $c->isNewNetwork = $account->isNewNetwork;
        $c->isTrusted = (bool) $account->isTrusted;
        $c->isDampened = $state['dampen_until'] > $now;

        $c->contentType = $draft->contentType;
        $c->isEdit = $draft->isEdit();
        $c->isConversation = $draft->isConversation();
        $c->isOwnThread = (bool) $draft->isOwnThread;
        $c->contentDate = (int) $draft->contentDate;
        $c->nodeId = (int) $draft->nodeId;
        return $c;
    }

    private function trackCountry(Context $context, Account $account, array $state)
    {
        $code = strtoupper((string) $account->countryCode);
        if (!preg_match('/^[A-Z]{2}$/', $code) || $code === 'XX' || $code === 'T1') {
            return $state;
        }
        $member = $this->hasher->shortHash('country', $code);
        if ($state['countries'] !== '') {
            $context->isNewCountry = !StateRing::hasMember($state['countries'], $member);
        }
        $state['countries'] = StateRing::addMember($state['countries'], $member);
        return $state;
    }

    private function decide(Context $context, Account $account, ScoreResult $result, array $oldState, array $state, array $rows, $now)
    {
        $s = $this->settings;
        $ladder = new ActionLadder($s);

        $userScore = UserScore::add($oldState['score'], $oldState['score_date'], $now, $result->itemScore, $s);
        $decision = UserScore::decisionScore($result->itemScore, $userScore);
        $holdActive = $context->links && $oldState['hold_links_until'] > $now;

        $verdict = new Verdict();
        $verdict->tier = $ladder->tierFor($decision, $result->forcesReview || $holdActive);
        $verdict->actions = $ladder->actionsFor($verdict->tier);
        $verdict->enforced = $ladder->isEnforcing() && !$account->isExempt;
        $verdict->itemScore = $result->itemScore;
        $verdict->userScore = $userScore;
        $verdict->result = $result;

        $state['score'] = $userScore;
        $state['score_date'] = $now;
        $state['last_seen'] = $now;
        if ($verdict->wants(ActionLadder::HOLD_LINKS)) {
            $state['hold_links_until'] = $now + $s->int('holdLinksHours') * 3600;
        }

        $verdict->pending = ['state' => $state, 'counters' => $rows];
        return $verdict;
    }
}
