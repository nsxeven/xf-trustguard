<?php
/**
 * In-memory forum for scenario tests.
 *
 * Keeps user state and history rows between submissions the same way
 * Data\UserStateStore and Data\CounterStore do on a live forum, so a test
 * can post several items in a row and watch scores build up.
 */

namespace NSX\TrustGuard\Tests\Support;

use NSX\TrustGuard\Core\Account;
use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\Hasher;
use NSX\TrustGuard\Core\HistoryPlanner;
use NSX\TrustGuard\Core\Settings;

class Forum
{
    const START = 1767225600; // 2026-01-01 00:00 UTC
    const OWN_DOMAIN = 'f95zone.to';

    public $now = self::START;
    public $settings;
    public $counters = [];
    public $states = [];

    private $engine;
    private $nextThreadId = 1000;

    public function __construct(array $settings = [])
    {
        $this->settings = new Settings($settings + ['mode' => Settings::MODE_ENFORCE]);
        $this->engine = new Engine($this->settings, new Hasher(str_repeat('k', 32)), [self::OWN_DOMAIN]);
    }

    public function advance($seconds)
    {
        $this->now += $seconds;
    }

    /**
     * Submit a draft and store its pending writes, as Checker::commit() would.
     */
    public function submit(Draft $draft, Account $account)
    {
        $state = isset($this->states[$account->userId]) ? $this->states[$account->userId] : [];
        $counters = $this->counters;
        $prepared = $this->engine->prepare($draft);
        if (!$prepared) {
            return null;
        }
        $verdict = $this->engine->run($prepared, $account, $state, function (array $keys) use ($counters) {
            $rows = [];
            foreach ($keys as $key) {
                $id = HistoryPlanner::key($key[0], $key[1]);
                if (isset($counters[$id])) {
                    $rows[$id] = $counters[$id];
                }
            }
            return $rows;
        }, $this->now);

        if ($verdict) {
            foreach ($verdict->pending['counters'] as $row) {
                $this->counters[HistoryPlanner::key($row['user_id'], $row['counter_hash'])] = $row;
            }
            $this->states[$account->userId] = $verdict->pending['state'];
        }
        return $verdict;
    }

    public function reply(Account $account, $message, $threadId = null, $nodeId = 2)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_POST;
        $draft->message = $message;
        $draft->containerId = $threadId ?: $this->nextThreadId++;
        $draft->nodeId = $nodeId;
        return $this->submit($draft, $account);
    }

    public function edit(Account $account, $before, $after, $postDate)
    {
        $draft = new Draft();
        $draft->message = $after;
        $draft->previousMessage = $before;
        $draft->containerId = $this->nextThreadId++;
        $draft->contentDate = $postDate;
        return $this->submit($draft, $account);
    }

    public function startConversation(Account $account, $message, array $recipientIds)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_CONVERSATION;
        $draft->message = $message;
        $draft->recipientIds = $recipientIds;
        return $this->submit($draft, $account);
    }

    // Accounts

    /**
     * A long-standing, active member posting from a known network.
     */
    public function veteran($userId)
    {
        $account = new Account();
        $account->userId = $userId;
        $account->registerDate = $this->now - 3 * 365 * 86400;
        $account->messageCount = 300;
        $account->previousActivity = $this->now - 2 * 86400;
        $account->isNewNetwork = false;
        return $account;
    }

    /**
     * Same, but with an existing link history so "first link" does not fire.
     */
    public function veteranWithLinks($userId)
    {
        $this->states[$userId] = ['link_items' => 40];
        return $this->veteran($userId);
    }

    public function hijacked($userId, $dormantDays = 400)
    {
        $account = $this->veteran($userId);
        $account->previousActivity = $this->now - $dormantDays * 86400;
        $account->isNewNetwork = true;
        return $account;
    }

    public function newcomer($userId)
    {
        $account = new Account();
        $account->userId = $userId;
        $account->registerDate = $this->now - 2 * 86400;
        $account->messageCount = 1;
        $account->previousActivity = $this->now - 3600;
        return $account;
    }
}
