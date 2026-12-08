<?php
/**
 * In-memory forum for scenario tests.
 *
 * Keeps users, an IP log, posts, user state and history rows between
 * submissions the way the XenForo tables do, and builds each poster's
 * Account through Core\AccountFacts with the same IP window the live
 * Data\AccountHistory query uses. Tests describe what happened to an
 * account (dormant, new network, password changed) and the real logic turns
 * that into signal input.
 */

namespace NSX\TrustGuard\Tests\Support;

use NSX\TrustGuard\Core\AccountFacts;
use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\Hasher;
use NSX\TrustGuard\Core\HistoryPlanner;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\StateMerge;

class Forum
{
    const START = 1767225600; // 2026-01-01 00:00 UTC
    const OWN_DOMAIN = 'f95zone.to';
    const TRUSTED_GROUP = 5;
    const QUARANTINE_GROUP = 9;
    const HOME_NET = '203.0.113.';
    const AWAY_NET = '198.51.100.';

    public $now = self::START;
    public $settings;
    public $hasher;
    public $counters = [];
    public $states = [];
    public $users = [];
    public $ipLog = [];
    public $posts = [];
    public $lastPostId = 0;

    /** @var int Conversations that only updated the fan-out counter. */
    public $fanOutOnlyChecks = 0;

    private $engine;
    private $nextThreadId = 1000;

    public function __construct(array $settings = [])
    {
        $this->settings = new Settings($settings + [
            'mode' => Settings::MODE_ENFORCE,
            'trustedGroupIds' => [self::TRUSTED_GROUP],
        ]);
        $this->hasher = new Hasher(str_repeat('k', 32));
        $this->engine = new Engine($this->settings, $this->hasher, [self::OWN_DOMAIN]);
    }

    public function advance($seconds)
    {
        $this->now += $seconds;
    }

    // Accounts

    /**
     * A long-standing, active member posting from their usual network.
     */
    public function veteran($userId, $withLinkHistory = false)
    {
        $this->addUser($userId, $this->now - 3 * 365 * 86400, 300, $this->now - 2 * 86400);
        if ($withLinkHistory) {
            $this->states[$userId] = ['link_items' => 40];
        }
        return $userId;
    }

    /**
     * Same, with an existing link history so "first link" does not fire.
     */
    public function veteranWithLinks($userId)
    {
        return $this->veteran($userId, true);
    }

    /**
     * An aged account that was silent for $dormantDays and now posts from a
     * network it never used. Its IP history ends with its last activity.
     */
    public function hijacked($userId, $dormantDays = 400)
    {
        $this->addUser($userId, $this->now - 4 * 365 * 86400, 300, $this->now - $dormantDays * 86400);
        $this->users[$userId]['current_ip'] = self::AWAY_NET . '7';
        return $userId;
    }

    public function newcomer($userId)
    {
        $this->addUser($userId, $this->now - 2 * 86400, 1, $this->now - 3600);
        return $userId;
    }

    public function trust($userId)
    {
        $this->users[$userId]['row']['secondary_group_ids'][] = self::TRUSTED_GROUP;
        return $userId;
    }

    public function makeStaff($userId)
    {
        $this->users[$userId]['row']['is_staff'] = true;
        return $userId;
    }

    public function moveToNewNetwork($userId)
    {
        $this->users[$userId]['current_ip'] = self::AWAY_NET . '9';
        return $userId;
    }

    public function changeEmail($userId, $secondsAgo)
    {
        $this->users[$userId]['change_log']['email'] = $this->now - $secondsAgo;
        return $userId;
    }

    public function changePassword($userId, $secondsAgo)
    {
        $this->users[$userId]['password_date'] = $this->now - $secondsAgo;
        return $userId;
    }

    /**
     * What TrustGuard's containment step does to the profile and state row.
     */
    public function contain($userId)
    {
        $this->users[$userId]['password_date'] = $this->now;
        $this->states[$userId]['contained_at'] = $this->now;
    }

    /**
     * Account facts exactly as Data\AccountHistory would build them.
     */
    public function account($userId)
    {
        $user = $this->users[$userId];
        $previous = AccountFacts::previousActivity($user['session_previous'], $user['row']['last_activity']);
        list($from, $to) = AccountFacts::ipWindow($this->now, $previous, $this->settings->int('newNetworkHistoryDays'));

        $history = [];
        foreach ($this->ipLog as $entry) {
            if ($entry[0] === $userId && $entry[2] >= $from && $entry[2] <= $to) {
                $history[] = inet_pton($entry[1]);
            }
        }
        $state = isset($this->states[$userId]) ? $this->states[$userId] : [];
        return AccountFacts::build([
            'user' => $user['row'],
            'session_previous' => $user['session_previous'],
            'password_date' => $user['password_date'],
            'change_log' => $user['change_log'],
            'ip_history' => $history,
            'current_ip' => inet_pton($user['current_ip']),
            'country' => null,
            'contained_at' => isset($state['contained_at']) ? $state['contained_at'] : 0,
        ], $this->settings, $this->now);
    }

    // Posting

    /**
     * Submit a draft and store its pending writes, as Checker::commit() would.
     */
    public function submit(Draft $draft, $userId, $commit = true)
    {
        $draft->authorId = $userId;
        $this->ipLog[] = [$userId, $this->users[$userId]['current_ip'], $this->now];

        $prepared = $this->engine->prepare($draft, function (array $postIds) {
            return array_intersect_key($this->posts, array_flip($postIds));
        });
        if (!$prepared) {
            return null;
        }
        $account = $this->account($userId);
        if ($account->isExempt && !$this->settings->int('logStaff')) {
            return null;
        }
        $counters = $this->counters;
        $fetch = function (array $keys) use ($counters) {
            $rows = [];
            foreach ($keys as $key) {
                $id = HistoryPlanner::key($key[0], $key[1]);
                if (isset($counters[$id])) {
                    $rows[$id] = $counters[$id];
                }
            }
            return $rows;
        };
        $fanOutRows = $this->engine->fanOutGate($prepared, $userId, $fetch, $this->now);
        if ($fanOutRows !== null) {
            $this->fanOutOnlyChecks++;
            foreach ($fanOutRows as $row) {
                $this->counters[HistoryPlanner::key($row['user_id'], $row['counter_hash'])] = $row;
            }
            return null;
        }
        $state = isset($this->states[$userId]) ? $this->states[$userId] : [];
        $verdict = $this->engine->run($prepared, $account, $state, $fetch, $this->now);

        if ($commit) {
            $this->commit($verdict, $userId);
        }
        return $verdict;
    }

    /**
     * Store a verdict's pending writes the way Checker::commit() does: the
     * state delta is merged into whatever the state is now.
     */
    public function commit($verdict, $userId)
    {
        foreach ($verdict->pending['counters'] as $row) {
            $this->counters[HistoryPlanner::key($row['user_id'], $row['counter_hash'])] = $row;
        }
        $current = isset($this->states[$userId]) ? $this->states[$userId] : [];
        $this->states[$userId] = StateMerge::apply($current, $verdict->pending['delta']);
    }

    public function reply($userId, $message, $threadId = null, $nodeId = 2)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_POST;
        $draft->message = $message;
        $draft->containerId = $threadId ?: $this->nextThreadId++;
        $draft->nodeId = $nodeId;
        $verdict = $this->submit($draft, $userId);
        $this->posts[++$this->lastPostId] = ['user_id' => $userId, 'message' => $message];
        return $verdict;
    }

    public function edit($userId, $before, $after, $postDate)
    {
        $draft = new Draft();
        $draft->message = $after;
        $draft->previousMessage = $before;
        $draft->containerId = $this->nextThreadId++;
        $draft->contentDate = $postDate;
        return $this->submit($draft, $userId);
    }

    /**
     * @param int[] $recipientIds
     */
    public function startConversation($userId, $message, array $recipientIds, $toStaffOnly = false)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_CONVERSATION;
        $draft->message = $message;
        $draft->recipientIds = $recipientIds;
        $draft->toStaffOnly = $toStaffOnly;
        return $this->submit($draft, $userId);
    }

    // Internals

    private function addUser($userId, $registered, $messages, $lastActivity)
    {
        $this->users[$userId] = [
            'row' => [
                'user_id' => $userId,
                'register_date' => $registered,
                'message_count' => $messages,
                'last_activity' => $lastActivity,
                'is_staff' => false,
                'user_group_id' => 2,
                'secondary_group_ids' => [],
            ],
            'session_previous' => $lastActivity,
            'password_date' => $registered,
            'change_log' => [],
            'current_ip' => self::HOME_NET . '20',
        ];
        // A year of activity from the home network, up to the last visit.
        for ($daysBack = 0; $daysBack <= 360; $daysBack += 30) {
            $date = $lastActivity - $daysBack * 86400;
            if ($date >= $registered) {
                $this->ipLog[] = [$userId, self::HOME_NET . (10 + $daysBack % 50), $date];
            }
        }
    }
}
