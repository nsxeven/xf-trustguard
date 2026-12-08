<?php
/**
 * Storage for history counters (xf_nsx_tg_counter).
 *
 * One query reads every row an item needs and one multi-row upsert writes
 * them back. Row layout and window logic live in Core\HistoryPlanner and
 * Core\CounterWindow. Pruned hourly by Cron\Prune.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\CounterWindow;
use NSX\TrustGuard\Core\HistoryPlanner;

class CounterStore
{
    const TABLE = 'xf_nsx_tg_counter';
    const COLUMNS = ['user_id', 'counter_hash', 'kind', 'hits', 'members', 'first_seen', 'last_seen'];
    const GLOBAL_CHUNK = 1000;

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
     *
     * When the stored window is the same as the one written, the stored hit
     * count is incremented rather than overwritten, so two posts saved at
     * the same moment both count.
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
            'hits = IF(first_seen = VALUES(first_seen), GREATEST(hits + 1, VALUES(hits)), VALUES(hits)), '
            . 'kind = VALUES(kind), members = VALUES(members), '
            . 'first_seen = VALUES(first_seen), last_seen = VALUES(last_seen)'
        );
    }

    public function deleteUser($userId)
    {
        \XF::db()->delete(self::TABLE, 'user_id = ?', (int) $userId);
    }

    /**
     * Remove a deleted user's hashed ID from the shared (user 0) rows,
     * walking them in primary-key chunks of GLOBAL_CHUNK rows.
     *
     * @param float $deadline microtime() at which to stop.
     * @return bool True when every shared row was checked.
     */
    public function removeGlobalMember($member, $deadline)
    {
        $db = \XF::db();
        $after = '';
        do {
            $rows = $db->fetchAll(
                'SELECT counter_hash, kind, members FROM ' . self::TABLE
                . ' WHERE user_id = 0 AND counter_hash > ? ORDER BY counter_hash LIMIT ' . self::GLOBAL_CHUNK,
                $after
            );
            foreach ($rows as $row) {
                $after = $row['counter_hash'];
                if (!in_array((int) $row['kind'], HistoryPlanner::GLOBAL_KINDS, true)) {
                    continue;
                }
                $members = CounterWindow::removeMember($row['members'], $member);
                if ($members !== $row['members']) {
                    $db->update(self::TABLE, ['members' => $members], 'user_id = 0 AND counter_hash = ?', $row['counter_hash']);
                }
            }
            if (count($rows) < self::GLOBAL_CHUNK) {
                return true;
            }
        } while (microtime(true) < $deadline);
        return false;
    }

    /**
     * Delete all hashed history (used when the secret had to be replaced).
     */
    public function deleteAll()
    {
        \XF::db()->emptyTable(self::TABLE);
    }
}
