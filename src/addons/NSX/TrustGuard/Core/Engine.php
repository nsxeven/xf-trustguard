<?php
/**
 * Runs one check from submitted item to verdict, with no XenForo calls.
 *
 *   prepare(): extract links, settle quoted links (see resolveQuotes), check
 *              the deny list, and bail out if there is nothing to score. With
 *              the default "Links only" scope that is every item without an
 *              external link; with "All posts and DMs" only link-free edits
 *   run():     read history through the $fetchCounters callback (one query
 *              on a live forum), score the signals, update the decaying user
 *              score, map it to a tier and actions, and attach the writes to
 *              perform after save
 *
 * The deny list and an active link hold are applied here, outside the
 * signals, so a signal that throws cannot switch them off.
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
        'contained_at' => 0,
        'rate_limit_until' => 0,
        'last_link_at' => 0,
        'last_report_at' => 0,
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
        $this->extractor = new LinkExtractor($ownDomains, array_keys($settings->lineSet('suspiciousTlds')));
        $this->scorer = new Scorer($signals === null ? Registry::all() : $signals);
    }

    /**
     * Extract links and decide whether the item needs scoring at all.
     * Cheap: no history and at most one lookup of quoted posts.
     *
     * @param callable|null $quoteLookup function(int[] $postIds): array of
     *                                   post ID => ['user_id' => int, 'message' => string]
     * @return Prepared|null Null when the item carries nothing to score.
     */
    public function prepare(Draft $draft, ?callable $quoteLookup = null)
    {
        $extract = $this->extractor->extract($draft->message);
        $quotedKept = $this->resolveQuotes($extract, $draft, $quoteLookup);
        $links = $this->linksToScore($draft, $extract);

        $lists = new DomainLists($this->settings);
        $denied = false;
        foreach (array_merge($links, $quotedKept) as $link) {
            $denied = $denied || $lists->isDenied($link);
        }

        $nothingToScore = !$links && !$denied && !$extract->linksBeyondScan;
        if ($nothingToScore && ($this->settings->scope() === Settings::SCOPE_LINKS || $draft->isEdit())) {
            return null;
        }
        $prepared = new Prepared($draft, $extract, $links, $denied);
        $prepared->fanOutOnly = $nothingToScore && $draft->contentType === Draft::TYPE_CONVERSATION;
        return $prepared;
    }

    /**
     * For a link-free conversation: count its recipients in the sender's
     * fan-out row and decide whether the full check is needed.
     *
     * @param callable $fetchCounters Same as for run().
     * @return array|null Counter rows to save when the full check is not
     *                    needed; null when it is (the recipient count was
     *                    reached, or the item is not fan-out-only).
     */
    public function fanOutGate(Prepared $prepared, $userId, callable $fetchCounters, $now)
    {
        if (!$prepared->fanOutOnly || !$prepared->draft->recipientIds) {
            return $prepared->fanOutOnly ? [] : null;
        }
        $hash = $this->hasher->hash('dm', 'recipients');
        $rows = $fetchCounters([[(int) $userId, $hash]]);
        $key = HistoryPlanner::key($userId, $hash);
        $members = [];
        foreach ($prepared->draft->recipientIds as $recipientId) {
            $members[] = $this->hasher->memberHash('user', $recipientId);
        }

        $row = CounterWindow::record(
            isset($rows[$key]) ? $rows[$key] : null,
            $now,
            max(60, $this->settings->int('dmFanoutWindowHours') * 3600),
            $members
        );
        if (CounterWindow::memberCount($row['members']) >= $this->settings->int('dmFanoutMinRecipients')) {
            return null;
        }
        return [$row + ['user_id' => (int) $userId, 'counter_hash' => $hash, 'kind' => HistoryPlanner::KIND_DM]];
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
        $planner->apply($context, is_array($rows) ? $rows : [], $state);
        $country = $this->trackCountry($context, $account, $state);

        $result = $this->scorer->score($context);
        $result->denied = $prepared->denied;
        $verdict = $this->decide($context, $draft, $account, $result, $state, $now);
        $verdict->pending = [
            'previous' => $state,
            'delta' => $this->delta($context, $verdict, $planner->fingerprint($context), $country, $now),
            'counters' => $planner->pendingRows(),
        ];
        return $verdict;
    }

    /**
     * Links in quotes of other members' posts are only set aside when the
     * quote checks out: the post exists, was written by someone else, and
     * contains the link's host. Anything else counts as written by the
     * poster, so wrapping a link in [QUOTE] does not hide it.
     *
     * @return Link[] Links from genuine quotes (still checked against the deny list).
     */
    private function resolveQuotes(ExtractResult $extract, Draft $draft, ?callable $quoteLookup)
    {
        if (!$extract->quotedLinks) {
            return [];
        }
        $posts = $quoteLookup ? $quoteLookup(array_keys($extract->quotedLinks)) : [];
        $kept = [];
        foreach ($extract->quotedLinks as $postId => $links) {
            $post = isset($posts[$postId]) ? $posts[$postId] : null;
            $genuine = $post && (int) $post['user_id'] !== (int) $draft->authorId;
            foreach ($links as $key => $link) {
                if ($genuine && self::postMentions((string) $post['message'], $link)) {
                    $kept[] = $link;
                } else {
                    $extract->adoptQuotedLinks([$key => $link]);
                }
            }
        }
        return $kept;
    }

    private static function postMentions($message, Link $link)
    {
        $message = Text::lower($message);
        $unicodeHost = implode('.', array_map([HostInspector::class, 'labelToUnicode'], explode('.', $link->host)));
        return stripos($message, $link->host) !== false
            || stripos($message, $link->domain) !== false
            || ($unicodeHost !== $link->host && strpos($message, $unicodeHost) !== false);
    }

    /**
     * @return Link[]
     */
    private function linksToScore(Draft $draft, ExtractResult $extract)
    {
        if (!$draft->isEdit()) {
            return array_values($extract->links);
        }
        $previous = $this->extractor->extract($draft->previousMessage);
        $before = $previous->links;
        foreach ($previous->quotedLinks as $links) {
            $before += $links;
        }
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

    /**
     * Set isNewCountry and return the hashed country to remember ('' if none).
     */
    private function trackCountry(Context $context, Account $account, array $state)
    {
        $code = strtoupper((string) $account->countryCode);
        if (!preg_match('/^[A-Z]{2}$/', $code) || $code === 'XX' || $code === 'T1') {
            return '';
        }
        $member = $this->hasher->memberHash('country', $code);
        if ($state['countries'] !== '') {
            $context->isNewCountry = !StateRing::hasMember($state['countries'], $member);
        }
        return $member;
    }

    /**
     * What this item changes in the user's stored state; applied under a row
     * lock by Data\UserStateStore (see Core\StateMerge).
     */
    private function delta(Context $context, Verdict $verdict, $fingerprint, $country, $now)
    {
        $s = $this->settings;
        return [
            'now' => (int) $now,
            'item_score' => $verdict->itemScore,
            'score_share' => $s->float('userScoreShare'),
            'half_life_hours' => $s->float('halfLifeHours'),
            'fingerprint' => (string) $fingerprint,
            'country' => (string) $country,
            'link_item' => (bool) $context->links,
            'hold_until' => $verdict->wants(ActionLadder::HOLD_LINKS) ? $now + $s->int('holdLinksHours') * 3600 : 0,
            'rate_limit_until' => $verdict->wants(ActionLadder::RATE_LIMIT) ? $now + $s->int('rateLimitHours') * 3600 : 0,
        ];
    }

    private function decide(Context $context, Draft $draft, Account $account, ScoreResult $result, array $oldState, $now)
    {
        $s = $this->settings;
        $ladder = new ActionLadder($s);

        $userScore = UserScore::add($oldState['score'], $oldState['score_date'], $now, $result->itemScore, $s);
        $decision = UserScore::decisionScore($result->itemScore, $userScore);
        $forced = ($result->forcesReview || $result->denied) ? $ladder->forcedTier() : 0;

        $verdict = new Verdict();
        $verdict->tier = $ladder->tierFor($decision, $forced);
        $verdict->actions = $ladder->actionsFor($verdict->tier);
        $verdict->highConfidence = $ladder->isHighConfidence($verdict->tier);
        if ($context->links) {
            $verdict->linkHeld = $s->int('holdLinksFromTier') > 0 && $oldState['hold_links_until'] > $now;
            $verdict->rateLimited = $s->int('rateLimitFromTier') > 0 && $oldState['rate_limit_until'] > $now
                && $now - $oldState['last_link_at'] < $s->int('rateLimitMinutes') * 60;
        }
        if ($draft->isConversation() && $draft->toStaffOnly && !$context->links) {
            // A member writing to staff without links is never refused or reported.
            $verdict->actions = [];
            $verdict->linkHeld = $verdict->rateLimited = false;
        }
        $verdict->enforced = $ladder->isEnforcing() && !$account->isExempt;
        $verdict->itemScore = $result->itemScore;
        $verdict->userScore = $userScore;
        $verdict->score = Scale::of($decision);
        $verdict->result = $result;
        return $verdict;
    }
}
