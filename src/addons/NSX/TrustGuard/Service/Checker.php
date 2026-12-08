<?php
/**
 * Entry point for the service extensions in XF/Service/.
 *
 * check() runs before the content is saved and returns a Core\Verdict (or
 * null when there is nothing to do). commit() runs after the save and writes
 * history, the log row and any enforced actions.
 *
 * Scoring is fail-open: an exception is logged to XenForo's server error log
 * and posting carries on. Two rules are fail-closed in enforce mode: a link
 * on the deny list, and a link post from a member whose link hold is
 * running, still go to review when the full check fails (Engine::failSafeVerdict).
 */

namespace NSX\TrustGuard\Service;

use NSX\TrustGuard\Core\AccountFacts;
use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Core\DomainLists;
use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\Hasher;
use NSX\TrustGuard\Core\HostInspector;
use NSX\TrustGuard\Core\LinkExtractor;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\Verdict;
use NSX\TrustGuard\Data\AccountHistory;
use NSX\TrustGuard\Data\CounterStore;
use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Data\Secret;
use NSX\TrustGuard\Data\SettingsLoader;
use NSX\TrustGuard\Data\Stats;
use NSX\TrustGuard\Data\UserStateStore;
use XF\Entity\User;

class Checker
{
    const MAX_QUOTED_POSTS = 20;

    /** @var string[] Signal ids whose errors were already logged in this request. */
    private static $loggedErrors = [];

    /** @var Settings|null */
    private $settings;

    /** @var User|null */
    private $author;

    /**
     * Score an item about to be saved.
     *
     * @param User|null $author The content's author; defaults to the visitor.
     * @return Verdict|null
     */
    public function check(Draft $draft, ?User $author = null)
    {
        $this->author = $author ?: \XF::visitor();
        if (!$this->author->user_id) {
            return null;
        }
        $draft->authorId = (int) $this->author->user_id;

        try {
            $this->settings = SettingsLoader::load();
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard settings failed to load: ');
            $this->settings = SettingsLoader::loadMinimal();
            return $this->settings ? $this->denyListOnly($draft) : null;
        }
        if ($this->settings->mode() === Settings::MODE_OFF) {
            return null;
        }

        $isExempt = AccountFacts::isExempt(AccountHistory::userRow($this->author), $this->settings);
        if ($isExempt && !$this->settings->int('logStaff')) {
            return null;
        }

        try {
            $engine = new Engine($this->settings, new Hasher(function () {
                return Secret::get();
            }), $this->ownDomains());
            $prepared = $engine->prepare($draft, function (array $postIds) {
                return $this->quotedPosts($postIds);
            });
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard check skipped: ');
            return $isExempt ? null : $this->denyListOnly($draft);
        }
        if (!$prepared) {
            return null;
        }

        try {
            $state = (new UserStateStore())->get($this->author->user_id);
            $counters = new CounterStore();
            $verdict = $engine->run(
                $prepared,
                (new AccountHistory())->describe($this->author, $this->settings, $state, \XF::$time),
                $state,
                function (array $keys) use ($counters) {
                    return $counters->fetch($keys);
                },
                \XF::$time
            );
            $this->logSignalErrors($verdict);
            return $verdict;
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard check failed: ');
            return $engine->failSafeVerdict($prepared, $this->holdActive(), $isExempt);
        }
    }

    /**
     * Write history, log and actions once the content has been saved.
     */
    public function commit(?Verdict $verdict, $contentType = '', $contentId = 0)
    {
        if (!$verdict || !$this->settings || !$this->author) {
            return;
        }
        $userId = (int) $this->author->user_id;

        if ($verdict->failSafe) {
            try {
                (new EventLog())->insertFailSafe($verdict, $userId, $contentType, $contentId);
            } catch (\Throwable $e) {
                \XF::logException($e, false, 'TrustGuard fail-safe log failed: ');
            }
            return;
        }
        if (!$verdict->pending) {
            return;
        }

        try {
            (new CounterStore())->save($verdict->pending['counters']);
            (new UserStateStore())->applyDelta($userId, $verdict->pending['delta']);
            (new Stats())->bump('tier' . $verdict->tier, \XF::$time);
            if (!$verdict->isWorthLogging($this->settings->float('logMinScore'))) {
                return;
            }
            $preset = $this->settings->isHeightened() ? Settings::PRESET_HEIGHTENED : Settings::PRESET_NORMAL;
            $eventId = (new EventLog())->insert($verdict, $userId, $contentType, $contentId, $preset);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard commit failed: ');
            return;
        }

        if ($verdict->enforced && $verdict->actions) {
            (new ActionRunner($this->settings))->run($verdict, $this->author, $eventId, $contentType, $contentId);
        }
    }

    /**
     * Signal exceptions are skipped by the Scorer; report each signal once
     * per request so a broken signal does not go unnoticed.
     */
    private function logSignalErrors(Verdict $verdict)
    {
        foreach ($verdict->result->errors as $id => $message) {
            if (!isset(self::$loggedErrors[$id])) {
                self::$loggedErrors[$id] = true;
                \XF::logError(sprintf('TrustGuard signal "%s" failed and was skipped: %s', $id, $message));
            }
        }
    }

    /**
     * Posts quoted by ID, for Engine's quote check.
     */
    private function quotedPosts(array $postIds)
    {
        $postIds = array_slice(array_map('intval', $postIds), 0, self::MAX_QUOTED_POSTS);
        if (!$postIds) {
            return [];
        }
        return \XF::db()->fetchAllKeyed(
            'SELECT post_id, user_id, message FROM xf_post WHERE post_id IN ('
            . implode(',', array_fill(0, count($postIds), '?')) . ')',
            'post_id',
            $postIds
        );
    }

    private function holdActive()
    {
        try {
            return (new UserStateStore())->holdUntil($this->author->user_id) > \XF::$time;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Registrable domains of the board itself, never treated as external.
     *
     * @return string[]
     */
    private function ownDomains()
    {
        $host = parse_url((string) \XF::options()->boardUrl, PHP_URL_HOST);
        return $host ? [HostInspector::registrableDomain(HostInspector::clean($host))] : [];
    }

    /**
     * Deny-list check that needs neither the database nor the full settings.
     */
    private function denyListOnly(Draft $draft)
    {
        try {
            if ($this->settings->mode() !== Settings::MODE_ENFORCE || $this->author->is_staff) {
                return null;
            }
            $lists = new DomainLists($this->settings);
            $extract = (new LinkExtractor())->extract($draft->message);
            $links = $extract->links;
            foreach ($extract->quotedLinks as $quoted) {
                $links += $quoted;
            }
            foreach ($links as $link) {
                if ($lists->isDenied($link)) {
                    $verdict = new Verdict();
                    $verdict->tier = 1;
                    $verdict->actions = [ActionLadder::MODERATE];
                    $verdict->enforced = true;
                    $verdict->failSafe = true;
                    $verdict->reason = 'deny_list';
                    return $verdict;
                }
            }
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard deny-list fallback failed: ');
        }
        return null;
    }
}
