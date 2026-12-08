<?php
/**
 * SQL benchmark for the queries TrustGuard issues per check, on MariaDB.
 *
 *   php bench/db_bench.php <port> [iterations=10000] [out.json]
 *
 * Needs pdo_mysql and a disposable server on 127.0.0.1:<port> with user
 * root and no password (bench/run_mariadb.sh starts one in a scratch
 * directory). Creates database nsx_bench with:
 *   - the three add-on tables exactly as Setup.php defines them, written
 *     out as the DDL XenForo's schema manager produces (unsigned ints,
 *     NOT NULL, InnoDB);
 *   - stand-ins for the XenForo core tables the add-on reads (xf_ip,
 *     xf_change_log) with XenForo 2.2's columns and indexes.
 * Fills them (1M rows per add-on table, 3M IP log rows), then runs the
 * per-check query sequence of Service\Checker with prepared statements:
 * the reads in autocommit, the writes in one transaction as
 * Checker::commit() does. Also times the two-query path for link-free
 * conversations. Records per-query latency, rows touched (Handler_* status
 * deltas) and EXPLAIN, measures the Cron\Prune batch DELETEs, and the
 * on-disk size per row. Drops the database at the end.
 */

$port = isset($argv[1]) ? (int) $argv[1] : 33961;
$iterations = isset($argv[2]) ? (int) $argv[2] : 10000;
$outFile = isset($argv[3]) ? $argv[3] : __DIR__ . '/db-results.json';

define('ROWS', (int) (getenv('BENCH_ROWS') ?: 1000000));
define('IP_USERS', (int) (getenv('BENCH_IP_USERS') ?: 150000));
const IP_PER_USER = 20;
const NOW = 1796688000; // 2026-12-08 00:00 UTC

$pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$pdo->exec('DROP DATABASE IF EXISTS nsx_bench');
$pdo->exec('CREATE DATABASE nsx_bench');
$pdo->exec('USE nsx_bench');

function out($line)
{
    echo '[' . date('H:i:s') . "] $line\n";
}

// ---------------------------------------------------------------- Schema

$ddl = [
    // Setup.php: xf_nsx_tg_user_state
    "CREATE TABLE xf_nsx_tg_user_state (
        user_id INT UNSIGNED NOT NULL,
        score FLOAT NOT NULL DEFAULT 0,
        score_date INT UNSIGNED NOT NULL DEFAULT 0,
        hold_links_until INT UNSIGNED NOT NULL DEFAULT 0,
        last_alert_date INT UNSIGNED NOT NULL DEFAULT 0,
        dampen_until INT UNSIGNED NOT NULL DEFAULT 0,
        contained_at INT UNSIGNED NOT NULL DEFAULT 0,
        rate_limit_until INT UNSIGNED NOT NULL DEFAULT 0,
        last_link_at INT UNSIGNED NOT NULL DEFAULT 0,
        last_report_at INT UNSIGNED NOT NULL DEFAULT 0,
        fingerprints VARBINARY(240) NOT NULL DEFAULT '',
        countries VARBINARY(80) NOT NULL DEFAULT '',
        link_items SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        last_seen INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id),
        KEY last_seen (last_seen)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    // Setup.php: xf_nsx_tg_counter
    "CREATE TABLE xf_nsx_tg_counter (
        user_id INT UNSIGNED NOT NULL,
        counter_hash BINARY(8) NOT NULL,
        kind TINYINT UNSIGNED NOT NULL,
        hits SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        members VARBINARY(128) NOT NULL DEFAULT '',
        first_seen INT UNSIGNED NOT NULL,
        last_seen INT UNSIGNED NOT NULL,
        PRIMARY KEY (user_id, counter_hash),
        KEY kind_last_seen (kind, last_seen)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    // Setup.php: xf_nsx_tg_event
    "CREATE TABLE xf_nsx_tg_event (
        event_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id INT UNSIGNED NOT NULL,
        content_type VARBINARY(25) NOT NULL,
        content_id INT UNSIGNED NOT NULL DEFAULT 0,
        event_date INT UNSIGNED NOT NULL,
        item_score FLOAT NOT NULL DEFAULT 0,
        user_score FLOAT NOT NULL DEFAULT 0,
        tier TINYINT UNSIGNED NOT NULL DEFAULT 0,
        actions VARBINARY(100) NOT NULL DEFAULT '',
        applied VARBINARY(100) NOT NULL DEFAULT '',
        enforced TINYINT UNSIGNED NOT NULL DEFAULT 0,
        preset VARBINARY(20) NOT NULL DEFAULT '',
        signals BLOB NOT NULL,
        review_state TINYINT UNSIGNED NOT NULL DEFAULT 0,
        reviewed_by INT UNSIGNED NOT NULL DEFAULT 0,
        reviewed_date INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (event_id),
        KEY user_id_event_date (user_id, event_date),
        KEY event_date (event_date),
        KEY tier_event_date (tier, event_date),
        KEY review_state_tier_event_date (review_state, tier, event_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    // Setup.php: xf_nsx_tg_stat
    "CREATE TABLE xf_nsx_tg_stat (
        stat_hour INT UNSIGNED NOT NULL,
        bucket VARBINARY(16) NOT NULL,
        hits INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (stat_hour, bucket)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    // Setup.php: xf_nsx_tg_erase
    "CREATE TABLE xf_nsx_tg_erase (
        user_id INT UNSIGNED NOT NULL,
        queued_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (user_id),
        KEY queued_at (queued_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    // XenForo core stand-in: xf_ip (XF 2.2 columns and keys)
    "CREATE TABLE xf_ip (
        ip_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id INT UNSIGNED NOT NULL,
        content_type VARBINARY(25) NOT NULL,
        content_id INT UNSIGNED NOT NULL,
        action VARBINARY(25) NOT NULL DEFAULT '',
        ip VARBINARY(16) NOT NULL,
        log_date INT UNSIGNED NOT NULL,
        PRIMARY KEY (ip_id),
        KEY user_id_log_date (user_id, log_date),
        KEY ip_log_date (ip, log_date),
        KEY content_type_content_id (content_type, content_id),
        KEY log_date (log_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    // XenForo core stand-in: xf_change_log
    "CREATE TABLE xf_change_log (
        log_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        content_type VARBINARY(25) NOT NULL,
        content_id INT UNSIGNED NOT NULL,
        edit_user_id INT UNSIGNED NOT NULL,
        edit_date INT UNSIGNED NOT NULL,
        field VARCHAR(100) NOT NULL DEFAULT '',
        old_value TEXT NOT NULL,
        new_value TEXT NOT NULL,
        protected TINYINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (log_id),
        KEY content_type_content_id_date (content_type, content_id, edit_date),
        KEY content_type_date (content_type, edit_date),
        KEY edit_date (edit_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
];
foreach ($ddl as $sql) {
    $pdo->exec($sql);
}

// ---------------------------------------------------------------- Data

function bulk(PDO $pdo, $table, array $columns, $total, callable $row, $batch = 2000)
{
    $placeholder = '(' . implode(',', array_fill(0, count($columns), '?')) . ')';
    $done = 0;
    while ($done < $total) {
        $n = min($batch, $total - $done);
        $params = [];
        for ($i = 0; $i < $n; $i++) {
            foreach ($row($done + $i) as $v) {
                $params[] = $v;
            }
        }
        $sql = "INSERT INTO $table (" . implode(',', $columns) . ') VALUES ' . implode(',', array_fill(0, $n, $placeholder));
        $pdo->beginTransaction();
        $pdo->prepare($sql)->execute($params);
        $pdo->commit();
        $done += $n;
    }
}

mt_srand(1208);
$t = microtime(true);

// Counter rows: kind mix taken from the engine benchmark's store
// (URL 31%, URL_ALL 31%, SPREAD 31%, DOMAIN 4%, layouts 1.2%, DM 1.8%).
// Short-window rows were last seen 0-8 days ago, domain rows 0-100 days.
$kinds = array_merge(array_fill(0, 31, 1), array_fill(0, 31, 7), array_fill(0, 31, 3), array_fill(0, 4, 2), [4, 5, 6, 6]);
bulk($pdo, 'xf_nsx_tg_counter', ['user_id', 'counter_hash', 'kind', 'hits', 'members', 'first_seen', 'last_seen'], ROWS, function ($i) use ($kinds) {
    $kind = $kinds[mt_rand(0, count($kinds) - 1)];
    $age = $kind === 2 ? mt_rand(0, 100 * 86400) : mt_rand(0, 8 * 86400);
    $members = $kind === 1 || $kind === 4 ? '' : random_bytes(8 * ($kind === 6 ? mt_rand(1, 16) : mt_rand(1, 3)));
    $user = ($kind === 7 || $kind === 5) ? 0 : mt_rand(1, IP_USERS * 2);
    return [$user, random_bytes(8), $kind, mt_rand(1, 3), $members, NOW - $age - 3600, NOW - $age];
});
out(sprintf('counter: %d rows in %.1f s', ROWS, microtime(true) - $t));

$t = microtime(true);
bulk($pdo, 'xf_nsx_tg_user_state', ['user_id', 'score', 'score_date', 'fingerprints', 'link_items', 'last_seen'], ROWS, function ($i) {
    $seen = NOW - mt_rand(0, 100 * 86400);
    return [$i + 1, mt_rand(0, 300) / 10, $seen, random_bytes(12 * mt_rand(1, 20)), mt_rand(1, 500), $seen];
});
out(sprintf('user_state: %d rows in %.1f s', ROWS, microtime(true) - $t));

$t = microtime(true);
$signalJson = '{"unlisted_domain":[4,"1 unlisted domain"],"new_domain":[3,"1 domain new to this member"],"risky_host":[10,"Shortener"]}';
bulk($pdo, 'xf_nsx_tg_event', ['user_id', 'content_type', 'content_id', 'event_date', 'item_score', 'user_score', 'tier', 'actions', 'preset', 'signals'], ROWS, function ($i) use ($signalJson) {
    $tier = mt_rand(1, 100) <= 80 ? 0 : mt_rand(1, 4);
    return [mt_rand(1, IP_USERS * 2), 'post', mt_rand(1, 22000000), NOW - mt_rand(0, 100 * 86400), mt_rand(10, 90), mt_rand(5, 60), $tier, $tier ? 'moderate' : '', 'normal', $signalJson];
});
out(sprintf('event: %d rows in %.1f s', ROWS, microtime(true) - $t));

$t = microtime(true);
bulk($pdo, 'xf_ip', ['user_id', 'content_type', 'content_id', 'action', 'ip', 'log_date'], IP_USERS * IP_PER_USER, function ($i) {
    $user = intdiv($i, IP_PER_USER) + 1;
    return [$user, 'post', mt_rand(1, 22000000), 'insert', inet_pton('203.0.' . ($user % 250) . '.' . mt_rand(1, 250)), NOW - mt_rand(0, 730 * 86400)];
});
out(sprintf('xf_ip: %d rows in %.1f s', IP_USERS * IP_PER_USER, microtime(true) - $t));

$t = microtime(true);
$fields = ['email', 'password', 'custom_title', 'username', 'location', 'signature'];
bulk($pdo, 'xf_change_log', ['content_type', 'content_id', 'edit_user_id', 'edit_date', 'field', 'old_value', 'new_value'], 200000, function ($i) use ($fields) {
    $user = mt_rand(1, IP_USERS);
    return ['user', $user, $user, NOW - mt_rand(0, 730 * 86400), $fields[mt_rand(0, 5)], 'old', 'new'];
});
out(sprintf('xf_change_log: 200000 rows in %.1f s', microtime(true) - $t));

foreach (['xf_nsx_tg_counter', 'xf_nsx_tg_user_state', 'xf_nsx_tg_event', 'xf_ip', 'xf_change_log'] as $table) {
    $pdo->query("ANALYZE TABLE $table")->fetchAll();
}

// Existing counter rows to hit, per user and for user 0.
$sample = $pdo->query('SELECT user_id, counter_hash FROM xf_nsx_tg_counter WHERE user_id BETWEEN 1 AND ' . IP_USERS . ' LIMIT 50000')->fetchAll(PDO::FETCH_NUM);
$sampleGlobal = $pdo->query('SELECT counter_hash FROM xf_nsx_tg_counter WHERE user_id = 0 LIMIT 50000')->fetchAll(PDO::FETCH_COLUMN);

// ---------------------------------------------------------------- Per-check queries

$q = [
    'state_get' => 'SELECT * FROM xf_nsx_tg_user_state WHERE user_id = ?',
    'change_log' => "SELECT field, MAX(edit_date) FROM xf_change_log
        WHERE content_type = 'user' AND content_id = ? AND field IN ('email', 'password') AND edit_date >= ?
        GROUP BY field",
    'ip_history' => 'SELECT ip FROM xf_ip WHERE user_id = ? AND log_date BETWEEN ? AND ? ORDER BY log_date DESC LIMIT 200',
    'counters_fetch' => 'SELECT user_id, counter_hash, kind, hits, members, first_seen, last_seen FROM xf_nsx_tg_counter
        WHERE (user_id = ? AND counter_hash IN (?,?,?,?)) OR (user_id = ? AND counter_hash IN (?,?,?))',
    'counters_upsert' => 'INSERT INTO xf_nsx_tg_counter (user_id, counter_hash, kind, hits, members, first_seen, last_seen) VALUES '
        . implode(',', array_fill(0, 7, '(?,?,?,?,?,?,?)'))
        . ' ON DUPLICATE KEY UPDATE hits = IF(first_seen = VALUES(first_seen), GREATEST(hits + 1, VALUES(hits)), VALUES(hits)), '
        . 'kind = VALUES(kind), members = VALUES(members), first_seen = VALUES(first_seen), last_seen = VALUES(last_seen)',
    // UserStateStore::applyDelta(): three statements inside the commit transaction
    'state_insert_ignore' => 'INSERT IGNORE INTO xf_nsx_tg_user_state (user_id) VALUES (?)',
    'state_lock' => 'SELECT * FROM xf_nsx_tg_user_state WHERE user_id = ? FOR UPDATE',
    'state_update' => 'UPDATE xf_nsx_tg_user_state SET score = ?, score_date = ?, hold_links_until = ?, last_alert_date = ?,
        dampen_until = ?, contained_at = ?, rate_limit_until = ?, last_link_at = ?, last_report_at = ?,
        fingerprints = ?, countries = ?, link_items = ?, last_seen = ? WHERE user_id = ?',
    // Stats::bump()
    'stat_bump' => 'INSERT INTO xf_nsx_tg_stat (stat_hour, bucket, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1',
    'event_insert' => 'INSERT INTO xf_nsx_tg_event (user_id, content_type, content_id, event_date, item_score, user_score, tier, actions, applied, enforced, preset, signals, review_state, reviewed_by, reviewed_date)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
];
$stmts = [];
foreach ($q as $name => $sql) {
    $stmts[$name] = $pdo->prepare($sql);
}

/** Names of the statements that run inside Checker::commit()'s transaction, in order. */
const WRITE_STEPS = ['counters_upsert', 'state_insert_ignore', 'state_lock', 'state_update', 'stat_bump', 'event_insert'];

/** Parameters for one link post by $user (2 links, one on an unlisted domain: 7 counter keys, 2 already stored). */
function paramsFor($user, $existingHash, $globalHash, $signalJson)
{
    $now = NOW + mt_rand(0, 3600);
    $userHashes = [$existingHash, random_bytes(8), random_bytes(8), random_bytes(8)];
    $globalHashes = [$globalHash, random_bytes(8), random_bytes(8)];
    $rows = [];
    $kinds = [1, 3, 2, 1];
    foreach ($userHashes as $i => $h) {
        array_push($rows, $user, $h, $kinds[$i], 1, $i === 1 ? random_bytes(8) : '', $now, $now);
    }
    foreach ($globalHashes as $h) {
        array_push($rows, 0, $h, 7, 1, random_bytes(8), $now, $now);
    }
    return [
        'state_get' => [$user],
        'change_log' => [$user, $now - 30 * 86400],
        'ip_history' => [$user, $now - 92 * 86400, $now - 2 * 86400],
        'counters_fetch' => array_merge([$user], $userHashes, [0], $globalHashes),
        'counters_upsert' => $rows,
        'state_insert_ignore' => [$user],
        'state_lock' => [$user],
        'state_update' => [12.5, $now, 0, 0, 0, 0, 0, $now, 0, random_bytes(36), '', 41, $now, $user],
        'stat_bump' => [$now - $now % 3600, 'tier0'],
        'event_insert' => [$user, 'post', mt_rand(1, 22000000), $now, 14, 9, 0, '', '', 0, 'normal', $signalJson, 0, 0, 0],
    ];
}

function runQuery(PDOStatement $stmt, array $params)
{
    $stmt->execute($params);
    if ($stmt->columnCount()) {
        $stmt->fetchAll();
    }
    $stmt->closeCursor();
}

/**
 * One check: reads in autocommit, then the writes in one transaction.
 *
 * @return array [read ns, write ns (BEGIN to COMMIT), per-statement ns, COMMIT ns]
 */
function runCheck(PDO $pdo, array $stmts, array $params, $withEvent = true)
{
    $each = [];
    $reads = 0;
    foreach ($params as $name => $p) {
        if (in_array($name, WRITE_STEPS, true)) {
            continue;
        }
        $t0 = hrtime(true);
        runQuery($stmts[$name], $p);
        $each[$name] = hrtime(true) - $t0;
        $reads += $each[$name];
    }
    $tw = hrtime(true);
    $pdo->beginTransaction();
    foreach (WRITE_STEPS as $name) {
        if ($name === 'event_insert' && !$withEvent) {
            continue;
        }
        $t0 = hrtime(true);
        runQuery($stmts[$name], $params[$name]);
        $each[$name] = hrtime(true) - $t0;
    }
    $tc = hrtime(true);
    $pdo->commit();
    $end = hrtime(true);
    return [$reads, $end - $tw, $each, $end - $tc];
}

// Warm-up
for ($i = 0; $i < 500; $i++) {
    $s = $sample[mt_rand(0, count($sample) - 1)];
    runCheck($pdo, $stmts, paramsFor((int) $s[0], $s[1], $sampleGlobal[mt_rand(0, count($sampleGlobal) - 1)], $signalJson));
}

$lat = array_fill_keys(array_keys($q), []);
$lat['check_reads'] = [];
$lat['commit_writes'] = [];
$lat['commit_writes_no_event'] = [];
$lat['txn_commit'] = [];
$t = microtime(true);
for ($i = 0; $i < $iterations; $i++) {
    $s = $sample[mt_rand(0, count($sample) - 1)];
    $params = paramsFor((int) $s[0], $s[1], $sampleGlobal[mt_rand(0, count($sampleGlobal) - 1)], $signalJson);
    // Every other check is not logged (no event row), as for most link posts.
    $withEvent = $i % 2 === 0;
    list($reads, $writes, $each, $commit) = runCheck($pdo, $stmts, $params, $withEvent);
    foreach ($each as $name => $ns) {
        $lat[$name][] = $ns;
    }
    $lat['check_reads'][] = $reads;
    $lat[$withEvent ? 'commit_writes' : 'commit_writes_no_event'][] = $writes;
    $lat['txn_commit'][] = $commit;
}
out(sprintf('%d checks in %.1f s', $iterations, microtime(true) - $t));

// Link-free conversation below the fan-out count: one counter read, one upsert (autocommit).
$dmFetch = $pdo->prepare('SELECT user_id, counter_hash, kind, hits, members, first_seen, last_seen FROM xf_nsx_tg_counter
    WHERE (user_id = ? AND counter_hash IN (?))');
$dmUpsert = $pdo->prepare('INSERT INTO xf_nsx_tg_counter (user_id, counter_hash, kind, hits, members, first_seen, last_seen) VALUES (?,?,?,?,?,?,?)'
    . ' ON DUPLICATE KEY UPDATE hits = IF(first_seen = VALUES(first_seen), GREATEST(hits + 1, VALUES(hits)), VALUES(hits)), '
    . 'kind = VALUES(kind), members = VALUES(members), first_seen = VALUES(first_seen), last_seen = VALUES(last_seen)');
$lat['dm_fast_fetch'] = [];
$lat['dm_fast_upsert'] = [];
for ($i = 0; $i < min(5000, $iterations); $i++) {
    $user = mt_rand(1, IP_USERS);
    $hash = hash_hmac('sha256', 'dm' . $user, 'k', true);
    $hash = substr($hash, 0, 8);
    $now = NOW + mt_rand(0, 3600);
    $t0 = hrtime(true);
    runQuery($dmFetch, [$user, $hash]);
    $t1 = hrtime(true);
    runQuery($dmUpsert, [$user, $hash, 6, 1, random_bytes(8), $now, $now]);
    $t2 = hrtime(true);
    $lat['dm_fast_fetch'][] = $t1 - $t0;
    $lat['dm_fast_upsert'][] = $t2 - $t1;
}

function stats(array $ns)
{
    sort($ns);
    $n = count($ns);
    $p = function ($pc) use ($ns, $n) {
        return round($ns[max(0, (int) ceil($pc / 100 * $n) - 1)] / 1000, 1);
    };
    return ['median_us' => $p(50), 'p95_us' => $p(95), 'p99_us' => $p(99), 'max_us' => round(end($ns) / 1000, 1), 'mean_us' => round(array_sum($ns) / $n / 1000, 1)];
}

$result = ['iterations' => $iterations, 'queries' => []];
$result['server'] = $pdo->query('SELECT VERSION()')->fetchColumn();
foreach (['innodb_buffer_pool_size', 'innodb_flush_log_at_trx_commit', 'innodb_doublewrite', 'sync_binlog', 'log_bin'] as $var) {
    $row = $pdo->query("SHOW VARIABLES LIKE '$var'")->fetch(PDO::FETCH_NUM);
    $result['server_vars'][$var] = $row ? $row[1] : null;
}

// Rows touched and EXPLAIN, averaged over 200 fresh parameter sets.
$s = $sample[0];
foreach ($q as $name => $sql) {
    $handlers = [];
    for ($i = 0; $i < 200; $i++) {
        $s = $sample[mt_rand(0, count($sample) - 1)];
        $params = paramsFor((int) $s[0], $s[1], $sampleGlobal[mt_rand(0, count($sampleGlobal) - 1)], $signalJson);
        $pdo->exec('FLUSH STATUS');
        $pdo->beginTransaction();
        runQuery($stmts[$name], $params[$name]);
        $pdo->commit();
        foreach ($pdo->query("SHOW SESSION STATUS WHERE Variable_name LIKE 'Handler_%' OR Variable_name = 'Innodb_rows_read'")->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
            if ((int) $v && $k !== 'Handler_commit' && $k !== 'Handler_prepare' && $k !== 'Handler_external_lock') {
                $handlers[$k] = (isset($handlers[$k]) ? $handlers[$k] : 0) + (int) $v / 200;
            }
        }
    }
    $explain = [];
    if (stripos($sql, 'SELECT') === 0) {
        $stmt = $pdo->prepare('EXPLAIN ' . $sql);
        $stmt->execute($params[$name]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $explain[] = array_intersect_key($row, array_flip(['table', 'type', 'possible_keys', 'key', 'key_len', 'rows', 'Extra']));
        }
    }
    $result['queries'][$name] = stats($lat[$name]) + [
        'handler_per_call' => array_map(function ($v) {
            return round($v, 1);
        }, $handlers),
        'explain' => $explain,
    ];
}
$result['check_reads'] = stats($lat['check_reads']);
$result['commit_writes'] = stats($lat['commit_writes']);
$result['commit_writes_no_event'] = stats($lat['commit_writes_no_event']);
$result['txn_commit'] = stats($lat['txn_commit']);
$result['dm_fast_path'] = [
    'fetch' => stats($lat['dm_fast_fetch']),
    'upsert' => stats($lat['dm_fast_upsert']),
];
$total = [];
foreach ($lat['check_reads'] as $i => $r) {
    if (isset($lat['commit_writes'][intdiv($i, 2)]) && $i % 2 === 0) {
        $total[] = $r + $lat['commit_writes'][intdiv($i, 2)];
    }
}
$result['check_total'] = stats($total);

// Link-heavy item: 50 links = 150 counter keys (URL, SPREAD per user; URL_ALL for user 0).
$fetch150 = $pdo->prepare('SELECT user_id, counter_hash, kind, hits, members, first_seen, last_seen FROM xf_nsx_tg_counter
    WHERE (user_id = ? AND counter_hash IN (' . implode(',', array_fill(0, 100, '?')) . ')) OR (user_id = ? AND counter_hash IN (' . implode(',', array_fill(0, 50, '?')) . '))');
$upsert150 = $pdo->prepare('INSERT INTO xf_nsx_tg_counter (user_id, counter_hash, kind, hits, members, first_seen, last_seen) VALUES '
    . implode(',', array_fill(0, 150, '(?,?,?,?,?,?,?)'))
    . ' ON DUPLICATE KEY UPDATE hits = IF(first_seen = VALUES(first_seen), GREATEST(hits + 1, VALUES(hits)), VALUES(hits)), '
    . 'kind = VALUES(kind), members = VALUES(members), first_seen = VALUES(first_seen), last_seen = VALUES(last_seen)');
$lf = [];
$lu = [];
for ($i = 0; $i < 1100; $i++) {
    $s = $sample[mt_rand(0, count($sample) - 1)];
    $user = (int) $s[0];
    $now = NOW + mt_rand(0, 3600);
    $uh = [$s[1]];
    for ($k = 1; $k < 100; $k++) {
        $uh[] = random_bytes(8);
    }
    $gh = [];
    for ($k = 0; $k < 50; $k++) {
        $gh[] = $k < 5 ? $sampleGlobal[mt_rand(0, count($sampleGlobal) - 1)] : random_bytes(8);
    }
    $rows = [];
    foreach ($uh as $k => $h) {
        array_push($rows, $user, $h, $k % 2 ? 3 : 1, 1, $k % 2 ? random_bytes(8) : '', $now, $now);
    }
    foreach ($gh as $h) {
        array_push($rows, 0, $h, 7, 1, random_bytes(8), $now, $now);
    }
    $t0 = hrtime(true);
    runQuery($fetch150, array_merge([$user], $uh, [0], $gh));
    $t1 = hrtime(true);
    runQuery($upsert150, $rows);
    $t2 = hrtime(true);
    if ($i >= 100) {
        $lf[] = $t1 - $t0;
        $lu[] = $t2 - $t1;
    }
}
$result['queries']['counters_fetch_150_keys'] = stats($lf);
$result['queries']['counters_upsert_150_rows'] = stats($lu);

// ---------------------------------------------------------------- Sizes

$sizes = [];
foreach ($pdo->query("SELECT table_name, table_rows, data_length, index_length FROM information_schema.TABLES WHERE table_schema = 'nsx_bench'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $exact = (int) $pdo->query('SELECT COUNT(*) FROM ' . $row['table_name'])->fetchColumn();
    $bytes = (int) $row['data_length'] + (int) $row['index_length'];
    $sizes[$row['table_name']] = [
        'rows' => $exact,
        'data_mb' => round($row['data_length'] / 1048576, 1),
        'index_mb' => round($row['index_length'] / 1048576, 1),
        'bytes_per_row' => (int) round($bytes / max(1, $exact)),
    ];
}
$result['sizes'] = $sizes;

// ---------------------------------------------------------------- Prune

// Cron\Prune jobs, each run as DELETE ... LIMIT 5000 until fewer than 5000 rows go.
$historyCutoff = NOW - 90 * 86400;
// Order and conditions as in Prune::jobs(). The previous "kind <> 2" form runs
// first on half the short rows (7.5 days and older) for comparison.
$jobs = [
    'user_state_idle_90d' => ['xf_nsx_tg_user_state', 'last_seen < ? AND hold_links_until < ' . NOW . ' AND rate_limit_until < ' . NOW . ' AND dampen_until < ' . NOW, $historyCutoff],
    'previous_short_counters_kind_not_2' => ['xf_nsx_tg_counter', 'kind <> 2 AND last_seen < ?', NOW - 7 * 86400 - 43200],
    'short_counters_kind_in_list' => ['xf_nsx_tg_counter', 'kind IN (1,3,4,5,6,7) AND last_seen < ?', NOW - 7 * 86400],
    'domain_counters_unused_90d' => ['xf_nsx_tg_counter', 'kind = 2 AND last_seen < ?', $historyCutoff],
    'event_older_than_90d' => ['xf_nsx_tg_event', 'event_date < ?', NOW - 90 * 86400],
];
foreach ($jobs as $name => $job) {
    list($table, $where, $cutoff) = $job;
    $stmt = $pdo->prepare("EXPLAIN DELETE FROM $table WHERE $where LIMIT 5000");
    $stmt->execute([$cutoff]);
    $explain = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $batches = [];
    $rows = 0;
    $del = $pdo->prepare("DELETE FROM $table WHERE $where LIMIT 5000");
    do {
        $t0 = hrtime(true);
        $del->execute([$cutoff]);
        $batches[] = hrtime(true) - $t0;
        $n = $del->rowCount();
        $rows += $n;
    } while ($n >= 5000);
    $full = array_slice($batches, 0, max(1, count($batches) - 1));
    $result['prune'][$name] = [
        'rows_deleted' => $rows,
        'batches' => count($batches),
        'total_ms' => round(array_sum($batches) / 1e6, 1),
        'ms_per_5000_batch_median' => round(stats($full)['median_us'] / 1000, 1),
        'us_per_row' => round(array_sum($batches) / 1000 / max(1, $rows), 2),
        'empty_run_ms' => null,
        'explain' => array_map(function ($row) {
            return array_intersect_key($row, array_flip(['table', 'type', 'key', 'rows', 'Extra']));
        }, $explain),
    ];
    $t0 = hrtime(true);
    $del->execute([$cutoff]);
    $result['prune'][$name]['empty_run_ms'] = round((hrtime(true) - $t0) / 1e6, 2);
}
// Both short-counter variants once more on an already-pruned table (the usual hourly case).
foreach (['previous_kind_not_2' => 'kind <> 2', 'shipped_kind_in_list' => 'kind IN (1,3,4,5,6,7)'] as $name => $cond) {
    $del = $pdo->prepare("DELETE FROM xf_nsx_tg_counter WHERE $cond AND last_seen < ? LIMIT 5000");
    $runs = [];
    for ($i = 0; $i < 5; $i++) {
        $t0 = hrtime(true);
        $del->execute([NOW - 7 * 86400]);
        $runs[] = hrtime(true) - $t0;
    }
    $result['prune']['empty_short_counter_run_ms'][$name] = round(stats($runs)['median_us'] / 1000, 2);
}

$pdo->exec('DROP DATABASE nsx_bench');
file_put_contents($outFile, json_encode($result, JSON_PRETTY_PRINT));
out("Wrote $outFile");
echo json_encode(['check_total' => $result['check_total'], 'reads' => $result['check_reads'], 'writes' => $result['commit_writes']], JSON_PRETTY_PRINT), "\n";
