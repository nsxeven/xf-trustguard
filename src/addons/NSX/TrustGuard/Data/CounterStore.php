<?php
/**
 * Storage for history counters (xf_nsx_tg_counter).
 *
 * One query reads every row an item needs and one multi-row upsert writes
 * them back. Row layout and window logic live in Core\HistoryPlanner and
 * Core\CounterWindow. Pruned hourly by Cron\Prune.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\HistoryPlanner;

class CounterStore
{
    const TABLE = 'xf_nsx_tg_counter';
    const COLUMNS = ['user_id', 'counter_hash', 'kind', 'hits', 'members', 'first_seen', 'last_seen'];

    /**
     * @param array $keys List of [user_id, counter_hash].
     * @return array Rows keyed by HistoryPlanner::key().
     */
    public function fetch(array $keys)
    {
        $byUser = [];
        foreach ($keys as $key) {
            $byUser[(int) $key[0]][] = $key[1];
        }
        if (!$byUser) {
            return [];
        }

        $clauses = [];
        $params = [];
        foreach ($byUser as $userId => $hashes) {
            $clauses[] = '(user_id = ? AND counter_hash IN (' . implode(',', array_fill(0, count($hashes), '?')) . '))';
            $params[] = $userId;
            foreach ($hashes as $hash) {
                $params[] = $hash;
            }
        }

        $rows = \XF::db()->fetchAll(
            'SELECT ' . implode(', ', self::COLUMNS) . ' FROM ' . self::TABLE . ' WHERE ' . implode(' OR ', $clauses),
            $params
        );

        $out = [];
        foreach ($rows as $row) {
            $out[HistoryPlanner::key($row['user_id'], $row['counter_hash'])] = $row;
        }
        return $out;
    }

    /**
     * Insert or update rows prepared by HistoryPlanner::pendingRows().
     */
    public function save(array $rows)
    {
        if (!$rows) {
            return;
        }
        $ordered = [];
        foreach ($rows as $row) {
            $clean = [];
            foreach (self::COLUMNS as $column) {
                $clean[$column] = $row[$column];
            }
            $ordered[] = $clean;
        }
        \XF::db()->insertBulk(
            self::TABLE,
            $ordered,
            false,
            'kind = VALUES(kind), hits = VALUES(hits), members = VALUES(members), '
            . 'first_seen = VALUES(first_seen), last_seen = VALUES(last_seen)'
        );
    }

    public function deleteUser($userId)
    {
        \XF::db()->delete(self::TABLE, 'user_id = ?', (int) $userId);
    }
}
