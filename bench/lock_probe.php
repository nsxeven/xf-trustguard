<?php
/**
 * Lock probe for the hourly counter prune.
 *
 *   php bench/lock_probe.php <port> [unused] [out.json]
 *
 * Builds xf_nsx_tg_counter (Setup.php DDL) with 1,000,000 rows, 10% of them
 * older than 7 days, then for each WHERE form of the short-counter prune:
 * session A runs the DELETE ... LIMIT 5000 inside an open transaction and
 * session B (lock wait timeout 1 s) tries the per-post upsert on a live row
 * and on a new row. If B times out, a post saved while the hourly DELETE
 * runs waits for it. Reports the isolation level used.
 */

$port = isset($argv[1]) ? (int) $argv[1] : 33961;
$outFile = isset($argv[3]) ? $argv[3] : __DIR__ . '/raw/lock-probe.json';
const NOW = 1796688000;

$opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
$a = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', '', $opts);
$a->exec('DROP DATABASE IF EXISTS nsx_lock');
$a->exec('CREATE DATABASE nsx_lock');
$a->exec('USE nsx_lock');
$a->exec("CREATE TABLE xf_nsx_tg_counter (
    user_id INT UNSIGNED NOT NULL, counter_hash BINARY(8) NOT NULL, kind TINYINT UNSIGNED NOT NULL,
    hits SMALLINT UNSIGNED NOT NULL DEFAULT 0, members VARBINARY(64) NOT NULL DEFAULT '',
    first_seen INT UNSIGNED NOT NULL, last_seen INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, counter_hash), KEY kind_last_seen (kind, last_seen)
) ENGINE=InnoDB");

mt_srand(5);
$kinds = [1, 1, 1, 7, 7, 7, 3, 3, 3, 2];
for ($b = 0; $b < 200; $b++) {
    $params = [];
    for ($i = 0; $i < 5000; $i++) {
        $kind = $kinds[mt_rand(0, 9)];
        $age = mt_rand(1, 100) <= 10 ? mt_rand(7 * 86400 + 60, 8 * 86400) : mt_rand(0, 6 * 86400);
        array_push($params, $kind === 7 ? 0 : mt_rand(1, 300000), random_bytes(8), $kind, 1, '', NOW - $age - 60, NOW - $age);
    }
    $a->prepare('INSERT INTO xf_nsx_tg_counter VALUES ' . implode(',', array_fill(0, 5000, '(?,?,?,?,?,?,?)')))->execute($params);
}
$live = $a->query('SELECT user_id, counter_hash, kind FROM xf_nsx_tg_counter WHERE last_seen > ' . (NOW - 86400) . ' AND kind = 1 LIMIT 1')->fetch(PDO::FETCH_NUM);

$result = [
    'isolation' => $a->query('SELECT @@tx_isolation')->fetchColumn(),
    'rows' => (int) $a->query('SELECT COUNT(*) FROM xf_nsx_tg_counter')->fetchColumn(),
    'variants' => [],
];

$b = new PDO("mysql:host=127.0.0.1;port=$port;dbname=nsx_lock;charset=utf8mb4", 'root', '', $opts);
$b->exec('SET SESSION innodb_lock_wait_timeout = 1');
$upsert = $b->prepare('INSERT INTO xf_nsx_tg_counter VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen)');

function attempt(PDOStatement $stmt, array $params)
{
    $t0 = hrtime(true);
    try {
        $stmt->execute($params);
        return ['blocked' => false, 'ms' => round((hrtime(true) - $t0) / 1e6, 1)];
    } catch (PDOException $e) {
        return ['blocked' => true, 'ms' => round((hrtime(true) - $t0) / 1e6, 1), 'error' => $e->errorInfo[1]];
    }
}

$variants = ['shipped: kind <> 2' => 'kind <> 2', 'alternative: kind IN (1,3,4,5,6,7)' => 'kind IN (1,3,4,5,6,7)'];

function probe(PDO $a, PDOStatement $upsert, $cond, array $live)
{
    $a->beginTransaction();
    $t0 = hrtime(true);
    $stmt = $a->prepare("DELETE FROM xf_nsx_tg_counter WHERE $cond AND last_seen < ? LIMIT 5000");
    $stmt->execute([NOW - 7 * 86400]);
    $deleteMs = round((hrtime(true) - $t0) / 1e6, 1);
    $deleted = $stmt->rowCount();
    $locks = (int) $a->query('SELECT trx_rows_locked FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = CONNECTION_ID()')->fetchColumn();
    $out = [
        'delete_ms' => $deleteMs,
        'rows_deleted' => $deleted,
        'rows_locked' => $locks,
        'upsert_live_row' => attempt($upsert, [$live[0], $live[1], $live[2], 1, '', NOW, NOW]),
        'upsert_new_row_kind_1' => attempt($upsert, [mt_rand(1, 300000), random_bytes(8), 1, 1, '', NOW, NOW]),
    ];
    $a->rollBack();
    return $out;
}

// 1. Expired rows present (the first batch after a quiet period).
foreach ($variants as $label => $cond) {
    $result['with_expired_rows'][$label] = probe($a, $upsert, $cond, $live);
}
// 2. Nothing left to delete (the usual hourly run once the backlog is gone).
do {
    $n = $a->exec('DELETE FROM xf_nsx_tg_counter WHERE kind IN (1,3,4,5,6,7) AND last_seen < ' . (NOW - 7 * 86400) . ' LIMIT 5000');
} while ($n >= 5000);
foreach ($variants as $label => $cond) {
    $result['nothing_to_delete'][$label] = probe($a, $upsert, $cond, $live);
}
unset($result['variants']);

$a->exec('DROP DATABASE nsx_lock');
file_put_contents($outFile, json_encode($result, JSON_PRETTY_PRINT));
echo json_encode($result, JSON_PRETTY_PRINT), "\n";
