<?php
/**
 * In-memory forum with storage instrumentation, for the benchmark.
 *
 * Extends the test harness (tests/Support/Forum.php) for its accounts,
 * IP log, state rows and counter rows, but runs each check the way
 * Service\Checker does on a live board: a fresh Settings, Hasher and Engine
 * per check, the exemption test, prepare(), AccountFacts, run(), and the
 * commit-side work. Every place where Service\Checker or the Data classes
 * would issue a query is counted (see BENCHMARK.md, "Query mapping").
 *
 * Wall time excludes the in-memory stand-ins for the database (IP log
 * filter, counter lookup, quoted-post lookup); those are measured on
 * MariaDB separately by bench/db_bench.php.
 */

namespace NSX\TrustGuard\Bench;

use NSX\TrustGuard\Core\AccountFacts;
use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\Hasher;
use NSX\TrustGuard\Core\HistoryPlanner;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Tests\Support\Forum;

class BenchForum extends Forum
{
    const SECRET = 'kkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk';

    /** @var array Option values, turned into a new Settings object per check as SettingsLoader does. */
    public $values;

    /** @var array user_id => list of [ip, date] */
    private $ipIndex = [];

    /** @var array post_id => ['user_id', 'message'] for posts that may be quoted. */
    public $quotable = [];

    public $eventsLogged = 0;
    public $newRowsByKind = [];

    public function __construct(array $values)
    {
        parent::__construct($values);
        $this->values = $values;
    }

    /** Move the harness IP log into a per-user index so lookups stay O(1). */
    public function indexIpLog()
    {
        foreach ($this->ipLog as $entry) {
            $this->ipIndex[$entry[0]][] = [$entry[1], $entry[2]];
        }
        $this->ipLog = [];
    }

    /**
     * Run one item through the live check sequence.
     *
     * @return array ['ns' => int, 'prepare_ns' => int, 'mem' => int, 'ops' => array, 'scored' => bool, 'tier' => int]
     */
    public function check(array $item, $userId)
    {
        $ops = [
            'q_quote' => 0, 'q_secret' => 0, 'q_state' => 0, 'q_change_log' => 0,
            'q_ip' => 0, 'q_counters' => 0, 'w_counters' => 0, 'w_state' => 0, 'w_stat' => 0, 'w_event' => 0,
            'q_fanout' => 0, 'w_fanout' => 0,
            'counter_keys' => 0, 'counter_rows_found' => 0, 'counter_rows_written' => 0, 'counter_rows_new' => 0,
        ];
        $external = 0; // ns spent in the in-memory database stand-ins

        $draft = new Draft();
        $draft->message = $item['message'];
        $draft->authorId = $userId;
        if ($item['type'] === 'dm') {
            $draft->contentType = Draft::TYPE_CONVERSATION;
            $draft->recipientIds = $item['recipients'];
        } elseif ($item['type'] === 'edit') {
            $draft->previousMessage = $item['before'];
            $draft->containerId = mt_rand(1, 200000);
            $draft->contentDate = $this->now - $item['age_days'] * 86400;
        } else {
            $draft->containerId = $item['thread'];
            $draft->nodeId = 2;
        }
        $user = $this->users[$userId];
        $this->ipIndex[$userId][] = [$user['current_ip'], $this->now];

        if (function_exists('memory_reset_peak_usage')) {
            memory_reset_peak_usage();
        }
        $memBase = memory_get_usage();
        $t0 = hrtime(true);

        // Service\Checker::check()
        $settings = new Settings($this->values);
        $isExempt = AccountFacts::isExempt($user['row'], $settings);
        $hasher = new Hasher(function () use (&$ops) {
            $ops['q_secret']++;
            return self::SECRET;
        });
        $engine = new Engine($settings, $hasher, [self::OWN_DOMAIN]);
        $prepared = $engine->prepare($draft, function (array $postIds) use (&$ops, &$external) {
            $s = hrtime(true);
            $ops['q_quote']++;
            $rows = array_intersect_key($this->quotable, array_flip($postIds));
            $external += hrtime(true) - $s;
            return $rows;
        });
        $tPrepared = hrtime(true);

        $verdict = null;
        $fanOutRows = null;
        if ($prepared && !$isExempt) {
            // Checker: link-free conversations only touch the fan-out counter.
            $fanOutRows = $engine->fanOutGate($prepared, $userId, function (array $keys) use (&$ops, &$external) {
                $s = hrtime(true);
                $ops['q_fanout']++;
                $rows = [];
                foreach ($keys as $key) {
                    $id = HistoryPlanner::key($key[0], $key[1]);
                    if (isset($this->counters[$id])) {
                        $rows[$id] = $this->counters[$id];
                    }
                }
                $external += hrtime(true) - $s;
                return $rows;
            }, $this->now);
            if ($fanOutRows !== null) {
                $s = hrtime(true);
                $ops['w_fanout']++;
                foreach ($fanOutRows as $row) {
                    $this->counters[HistoryPlanner::key($row['user_id'], $row['counter_hash'])] = $row;
                }
                $external += hrtime(true) - $s;
            }
        }
        if ($prepared && !$isExempt && $fanOutRows === null) {
            // UserStateStore::get()
            $ops['q_state']++;
            $state = isset($this->states[$userId]) ? $this->states[$userId] : Engine::STATE_DEFAULTS;

            // Data\AccountHistory::describe(): change log + IP log queries
            $previous = AccountFacts::previousActivity($user['session_previous'], $user['row']['last_activity']);
            list($from, $to) = AccountFacts::ipWindow($this->now, $previous, $settings->int('newNetworkHistoryDays'));
            $s = hrtime(true);
            $ops['q_change_log']++;
            $ops['q_ip']++;
            $history = [];
            $entries = isset($this->ipIndex[$userId]) ? $this->ipIndex[$userId] : [];
            for ($i = count($entries) - 1; $i >= 0 && count($history) < 200; $i--) {
                if ($entries[$i][1] >= $from && $entries[$i][1] <= $to) {
                    $history[] = inet_pton($entries[$i][0]);
                }
            }
            $external += hrtime(true) - $s;
            $account = AccountFacts::build([
                'user' => $user['row'],
                'session_previous' => $user['session_previous'],
                'password_date' => $user['password_date'],
                'change_log' => $user['change_log'],
                'ip_history' => $history,
                'current_ip' => inet_pton($user['current_ip']),
                'country' => null,
                'contained_at' => isset($state['contained_at']) ? $state['contained_at'] : 0,
            ], $settings, $this->now);

            $verdict = $engine->run($prepared, $account, $state, function (array $keys) use (&$ops, &$external) {
                $s = hrtime(true);
                $ops['q_counters']++;
                $ops['counter_keys'] = count($keys);
                $rows = [];
                foreach ($keys as $key) {
                    $id = HistoryPlanner::key($key[0], $key[1]);
                    if (isset($this->counters[$id])) {
                        $rows[$id] = $this->counters[$id];
                    }
                }
                $ops['counter_rows_found'] = count($rows);
                $external += hrtime(true) - $s;
                return $rows;
            }, $this->now);

            // Service\Checker::commit()
            $s = hrtime(true);
            $rows = $verdict->pending['counters'];
            if ($rows) {
                $ops['w_counters']++;
                $ops['counter_rows_written'] = count($rows);
                foreach ($rows as $row) {
                    $id = HistoryPlanner::key($row['user_id'], $row['counter_hash']);
                    if (!isset($this->counters[$id])) {
                        $ops['counter_rows_new']++;
                        $kind = (int) $row['kind'];
                        $this->newRowsByKind[$kind] = (isset($this->newRowsByKind[$kind]) ? $this->newRowsByKind[$kind] : 0) + 1;
                    }
                    $this->counters[$id] = $row;
                }
            }
            // UserStateStore::applyDelta(): INSERT IGNORE, SELECT ... FOR UPDATE, UPDATE
            $ops['w_state'] += 3;
            $current = isset($this->states[$userId]) ? $this->states[$userId] : [];
            $this->states[$userId] = \NSX\TrustGuard\Core\StateMerge::apply($current, $verdict->pending['delta']);
            // Stats::bump() for the tier counters
            $ops['w_stat']++;
            $external += hrtime(true) - $s;

            if ($verdict->isWorthLogging($settings->float('logMinScore'))) {
                $ops['w_event']++;
                $this->eventsLogged++;
                $signals = [];
                foreach ($verdict->result->hits as $id => $hit) {
                    $signals[$id] = [$hit->points, $hit->reason];
                }
                EventLog::encodeSignals($signals);
            }
        }
        $t1 = hrtime(true);
        $mem = memory_get_peak_usage() - $memBase;

        return [
            'ns' => ($t1 - $t0) - $external,
            'prepare_ns' => $tPrepared - $t0,
            'mem' => $mem,
            'ops' => $ops,
            'scored' => $verdict !== null,
            'tier' => $verdict ? $verdict->tier : -1,
        ];
    }
}
