<?php
/**
 * Removes everything TrustGuard holds about deleted users.
 *
 * Deleting a user only adds their ID to a small queue table (one INSERT,
 * see Listener). The hourly cron then works through the queue within a
 * time budget: the user's own rows are deleted by index, and their hashed
 * ID is taken out of the shared counter rows in primary-key chunks. A user
 * stays queued until every step is done, so a cleanup cut short by the
 * budget simply continues on the next run.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\Hasher;

class UserEraser
{
    const TABLE = 'xf_nsx_tg_erase';
    const BATCH_USERS = 50;

    /**
     * Queue a deleted user for cleanup.
     */
    public function queue($userId)
    {
        \XF::db()->query(
            'INSERT IGNORE INTO ' . self::TABLE . ' (user_id, queued_at) VALUES (?, ?)',
            [(int) $userId, \XF::$time]
        );
    }

    /**
     * Work through the queue until it is empty or $deadline (microtime) passes.
     *
     * @return int Users fully cleaned up in this run.
     */
    public function processQueue($deadline)
    {
        $db = \XF::db();
        $userIds = $db->fetchAllColumn(
            'SELECT user_id FROM ' . self::TABLE . ' ORDER BY queued_at LIMIT ' . self::BATCH_USERS
        );
        if (!$userIds) {
            return 0;
        }
        $hasher = new Hasher(Secret::get());
        $counters = new CounterStore();
        $done = 0;

        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            (new UserStateStore())->deleteUser($userId);
            $counters->deleteUser($userId);
            (new EventLog())->deleteUser($userId);
            if (!$counters->removeGlobalMember($hasher->memberHash('user', $userId), $deadline)) {
                break;
            }
            $db->delete(self::TABLE, 'user_id = ?', $userId);
            $done++;
            if (microtime(true) >= $deadline) {
                break;
            }
        }
        return $done;
    }
}
