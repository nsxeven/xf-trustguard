<?php
/**
 * TrustGuard CPU / memory / query-count benchmark (pure engine, no XenForo).
 *
 *   php bench/bench.php [iterations-per-category=10000] [out.json]
 *
 * Builds an in-memory forum of 5,000 members (tests/Support/Forum.php),
 * generates a shuffled stream of submissions across the categories below,
 * runs a warm-up that is not recorded, then records every check: wall time
 * (hrtime, in-memory database stand-ins excluded), transient peak memory
 * (PHP 8.2+), and the queries Service\Checker would issue. Simulated time
 * advances 7 s per item (about F95's combined post + DM rate).
 */

namespace NSX\TrustGuard\Bench;

use NSX\TrustGuard\Core\Settings;

require dirname(__DIR__) . '/tests/bootstrap.php';
require __DIR__ . '/Corpus.php';
require __DIR__ . '/BenchForum.php';

$perCategory = isset($argv[1]) ? (int) $argv[1] : 10000;
$outFile = isset($argv[2]) ? $argv[2] : __DIR__ . '/results-' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '.json';
$warmup = 3000;
$users = 5000;

$categories = [
    'plain' => 2 * $perCategory,
    'allow_links' => $perCategory,
    'suspicious' => $perCategory,
    'long_nolink' => $perCategory,
    'long_links' => $perCategory,
    'link_heavy' => $perCategory,
    'edit_adds_link' => $perCategory,
    'quote_link' => $perCategory,
    'dm_1' => $perCategory,
    'dm_20' => $perCategory,
];

$corpus = new Corpus(20261208);
$forum = new BenchForum([
    'mode' => Settings::MODE_SHADOW,
    'trustedGroupIds' => [BenchForum::TRUSTED_GROUP],
]);

// Members: 80% veterans with link history, 10% veterans without, 6% newcomers, 4% hijacked.
// Members 1-800 are the uploaders who post release threads; half of them are in a trusted group.
for ($id = 1; $id <= $users; $id++) {
    $r = $id % 50;
    if ($r < 2) {
        $forum->hijacked($id, 200 + $id % 400);
    } elseif ($r < 5) {
        $forum->newcomer($id);
    } elseif ($r < 10) {
        $forum->veteran($id);
    } else {
        $forum->veteranWithLinks($id);
    }
    if ($id <= 800 && $id % 2 === 0) {
        $forum->trust($id);
    }
}
$forum->indexIpLog();

$hijacked = [];
for ($id = 1; $id <= $users; $id++) {
    if ($id % 50 < 2) {
        $hijacked[] = $id;
    }
}

function makeItem($category, Corpus $corpus, BenchForum $forum, array $hijacked, $users)
{
    $userId = mt_rand(1, $users);
    switch ($category) {
        case 'plain':
            $item = $corpus->plain();
            break;
        case 'allow_links':
            $item = $corpus->allowLinks();
            $userId = mt_rand(1, 800);
            break;
        case 'suspicious':
            $item = $corpus->suspicious();
            if (mt_rand(0, 1)) {
                $userId = $hijacked[mt_rand(0, count($hijacked) - 1)];
            }
            break;
        case 'long_nolink':
            $item = $corpus->long(false);
            break;
        case 'long_links':
            $item = $corpus->long(true);
            $userId = mt_rand(1, 800);
            break;
        case 'link_heavy':
            $item = $corpus->linkHeavy();
            $userId = mt_rand(1, 800);
            break;
        case 'edit_adds_link':
            $item = $corpus->editAddsLink();
            break;
        case 'quote_link':
            $postId = mt_rand(1, 1000);
            $author = $forum->quotable[$postId]['user_id'];
            $item = $corpus->quoteLink($postId, $author, $forum->quotable[$postId]['url']);
            if ($userId === $author) {
                $userId = $author % $users + 1;
            }
            break;
        case 'dm_1':
        case 'dm_20':
            $n = $category === 'dm_1' ? 1 : 20;
            $recipients = [];
            while (count($recipients) < $n) {
                $recipients[mt_rand(1, 11000000)] = true;
            }
            $item = $corpus->dm(array_keys($recipients));
            break;
    }
    $item['thread'] = mt_rand(1, 50000);
    return [$item, $userId];
}

// Posts that quote_link items can quote.
for ($postId = 1; $postId <= 1000; $postId++) {
    $url = $corpus->mirrorLink();
    $forum->quotable[$postId] = ['user_id' => mt_rand(1, $users), 'message' => "Mirror: $url", 'url' => $url];
}

// Schedule: warm-up first (all categories mixed), then the recorded stream, shuffled.
$schedule = [];
foreach ($categories as $category => $count) {
    for ($i = 0; $i < $count; $i++) {
        $schedule[] = $category;
    }
}
mt_srand(7);
shuffle($schedule);
$warm = array_slice($schedule, 0, $warmup);

$samples = [];
foreach (array_keys($categories) as $category) {
    $samples[$category] = ['ns' => [], 'prepare_ns' => [], 'mem' => [], 'ops' => [], 'tiers' => [], 'scored' => 0, 'bytes' => 0];
}

$started = microtime(true);
$simStart = $forum->now;
$i = 0;
foreach (array_merge($warm, $schedule) as $category) {
    list($item, $userId) = makeItem($category, $corpus, $forum, $hijacked, $users);
    $result = $forum->check($item, $userId);
    $forum->advance(7);
    if ($i++ < $warmup) {
        continue;
    }
    $s = &$samples[$category];
    $s['ns'][] = $result['ns'];
    $s['prepare_ns'][] = $result['prepare_ns'];
    $s['mem'][] = $result['mem'];
    $s['bytes'] += strlen($item['message']);
    $s['scored'] += $result['scored'] ? 1 : 0;
    $tier = $result['tier'];
    $s['tiers'][$tier] = (isset($s['tiers'][$tier]) ? $s['tiers'][$tier] : 0) + 1;
    foreach ($result['ops'] as $op => $value) {
        $s['ops'][$op] = (isset($s['ops'][$op]) ? $s['ops'][$op] : 0) + $value;
        $s['ops_max'][$op] = max(isset($s['ops_max'][$op]) ? $s['ops_max'][$op] : 0, $value);
    }
    unset($s);
}
$elapsed = microtime(true) - $started;

function pct(array $sorted, $p)
{
    $idx = (int) ceil($p / 100 * count($sorted)) - 1;
    return $sorted[max(0, min(count($sorted) - 1, $idx))];
}

$out = [
    'php' => PHP_VERSION,
    'php_build' => (PHP_ZTS ? 'TS' : 'NTS') . ' ' . (PHP_INT_SIZE * 8) . '-bit ' . PHP_OS,
    'opcache' => function_exists('opcache_get_status') && @opcache_get_status(false) ? 'on' : 'off',
    'intl' => extension_loaded('intl'),
    'iterations_per_category' => $perCategory,
    'warmup_items' => $warmup,
    'members' => $users,
    'simulated_hours' => round(($forum->now - $simStart) / 3600, 1),
    'elapsed_s' => round($elapsed, 1),
    'categories' => [],
    'store' => [
        'counter_rows' => count($forum->counters),
        'counter_rows_by_kind' => [],
        'state_rows' => count($forum->states),
        'events_logged' => $forum->eventsLogged,
        'new_rows_by_kind' => $forum->newRowsByKind,
    ],
];
foreach ($forum->counters as $row) {
    $k = (int) $row['kind'];
    $out['store']['counter_rows_by_kind'][$k] = (isset($out['store']['counter_rows_by_kind'][$k]) ? $out['store']['counter_rows_by_kind'][$k] : 0) + 1;
}

foreach ($samples as $category => $s) {
    $n = count($s['ns']);
    $ns = $s['ns'];
    sort($ns);
    $prep = $s['prepare_ns'];
    sort($prep);
    $mem = $s['mem'];
    sort($mem);
    $ops = [];
    foreach ($s['ops'] as $op => $total) {
        $ops[$op] = round($total / $n, 3);
    }
    ksort($s['tiers']);
    $out['categories'][$category] = [
        'n' => $n,
        'avg_bytes' => (int) round($s['bytes'] / $n),
        'scored_share' => round($s['scored'] / $n, 3),
        'us' => [
            'median' => round(pct($ns, 50) / 1000, 1),
            'p95' => round(pct($ns, 95) / 1000, 1),
            'p99' => round(pct($ns, 99) / 1000, 1),
            'max' => round(end($ns) / 1000, 1),
            'mean' => round(array_sum($ns) / $n / 1000, 1),
        ],
        'prepare_us_median' => round(pct($prep, 50) / 1000, 1),
        'mem_kb' => [
            'median' => round(pct($mem, 50) / 1024, 1),
            'p99' => round(pct($mem, 99) / 1024, 1),
            'max' => round(end($mem) / 1024, 1),
        ],
        'ops_avg' => $ops,
        'ops_max' => $s['ops_max'],
        'tiers' => $s['tiers'],
    ];
}

file_put_contents($outFile, json_encode($out, JSON_PRETTY_PRINT));
printf("PHP %s, %d items/category, %.1f s, simulated %.1f h\n", PHP_VERSION, $perCategory, $elapsed, $out['simulated_hours']);
printf("%-15s %6s %8s %8s %8s %9s %8s %7s  %s\n", 'category', 'n', 'med us', 'p95', 'p99', 'max', 'mean', 'memKB', 'queries r/w');
foreach ($out['categories'] as $category => $c) {
    $o = $c['ops_avg'];
    $reads = $o['q_quote'] + $o['q_secret'] + $o['q_state'] + $o['q_change_log'] + $o['q_ip'] + $o['q_counters'];
    $reads += $o['q_fanout'];
    $writes = $o['w_counters'] + $o['w_state'] + $o['w_stat'] + $o['w_event'] + $o['w_fanout'];
    printf("%-15s %6d %8.1f %8.1f %8.1f %9.1f %8.1f %7.1f  %.2f/%.2f\n", $category, $c['n'], $c['us']['median'], $c['us']['p95'],
        $c['us']['p99'], $c['us']['max'], $c['us']['mean'], $c['mem_kb']['median'], $reads, $writes);
}
echo "Wrote $outFile\n";
