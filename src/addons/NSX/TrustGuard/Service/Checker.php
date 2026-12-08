<?php
/**
 * Entry point for the service extensions in XF/Service/.
 *
 * check() runs before the content is saved and returns a Core\Verdict (or
 * null when there is nothing to do). commit() runs after the save and writes
 * history, the log row, the report and any opt-in actions.
 *
 * Always fail-open: if anything throws, the error is counted by
 * Data\Health (warning on the review and option pages, one server error
 * log entry per hour) and posting carries on untouched. Content is never
 * held because TrustGuard failed.
 */

namespace NSX\TrustGuard\Service;

use NSX\TrustGuard\Core\AccountFacts;
use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\Hasher;
use NSX\TrustGuard\Core\HostInspector;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\Verdict;
use NSX\TrustGuard\Data\AccountHistory;
use NSX\TrustGuard\Data\CounterStore;
use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Data\Health;
use NSX\TrustGuard\Data\Secret;
use NSX\TrustGuard\Data\SettingsLoader;
use NSX\TrustGuard\Data\Stats;
use NSX\TrustGuard\Data\UserStateStore;
use NSX\TrustGuard\Data\WriteTransaction;
use XF\Entity\User;

class Checker
{
    const MAX_QUOTED_POSTS = 20;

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
        try {
            return $this->runCheck($draft, $author);
        } catch (\Throwable $e) {
            Health::checkFailed($e, 'check');
            return null;
        }
    }

    /**
     * Write history, log and actions once the content has been saved.
     */
    public function commit(?Verdict $verdict, $contentType = '', $contentId = 0)
    {
        if (!$verdict || !$verdict->pending || !$this->settings || !$this->author) {
            return;
        }
        $userId = (int) $this->author->user_id;

        try {
            // Checker owns the one transaction of a check: the writes commit
            // (and wait for the log flush) once, and a failure in any of them
            // rolls back all of them. The stores never commit on their own.
            $eventId = WriteTransaction::run(\XF::db(), function () use ($verdict, $userId, $contentType, $contentId) {
                (new CounterStore())->save($verdict->pending['counters']);
                (new UserStateStore())->applyDelta($userId, $verdict->pending['delta']);
                (new Stats())->bump('tier' . $verdict->tier, \XF::$time);
                if (!$verdict->isWorthLogging($this->settings->float('logMinScore'))) {
                    return 0;
                }
                return (new EventLog())->insert($verdict, $userId, $contentType, $contentId, $this->settings->threatLevel());
            });
        } catch (\Throwable $e) {
            Health::checkFailed($e, 'commit');
            return;
        }

        if ($eventId && $verdict->enforced && $verdict->actions) {
            (new ActionRunner($this->settings))->run($verdict, $this->author, $eventId, $contentType, $contentId);
        }
    }

    private function runCheck(Draft $draft, ?User $author)
    {
        $this->author = $author ?: \XF::visitor();
        if (!$this->author->user_id) {
            return null;
        }
        $draft->authorId = (int) $this->author->user_id;

        $this->settings = SettingsLoader::load();
        if ($this->settings->mode() === Settings::MODE_OFF) {
            return null;
        }
        $isExempt = AccountFacts::isExempt(AccountHistory::userRow($this->author), $this->settings);
        if ($isExempt && !$this->settings->int('logStaff')) {
            return null;
        }

        $engine = new Engine($this->settings, new Hasher(function () {
            return Secret::get();
        }), $this->ownDomains());
        $prepared = $engine->prepare($draft, function (array $postIds) {
            return $this->quotedPosts($postIds);
        });
        if (!$prepared) {
            return null;
        }

        $counters = new CounterStore();
        $fetch = function (array $keys) use ($counters) {
            return $counters->fetch($keys);
        };
        $fanOutRows = $engine->fanOutGate($prepared, $this->author->user_id, $fetch, \XF::$time);
        if ($fanOutRows !== null) {
            // Ordinary conversation without links: one read and one write.
            $counters->save($fanOutRows);
            return null;
        }

        $state = (new UserStateStore())->get($this->author->user_id);
        $verdict = $engine->run(
            $prepared,
            (new AccountHistory())->describe($this->author, $this->settings, $state, \XF::$time),
            $state,
            $fetch,
            \XF::$time
        );
        if ($verdict->result->errors) {
            Health::signalsFailed($verdict->result->errors);
        }
        return $verdict;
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
}
