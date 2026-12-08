<?php
/**
 * Removes everything TrustGuard holds about one user.
 *
 * Called by Listener when a user is deleted, and by Cron\Prune for
 * deletions that failed earlier (their IDs wait in the data registry under
 * PENDING_KEY until a run succeeds).
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\Hasher;

class UserEraser
{
    const PENDING_KEY = 'nsxTgPendingErase';
    const MAX_PENDING = 1000;

    /**
     * @return bool False when the cleanup failed and was queued for retry.
     */
    public function erase($userId)
    {
        $userId = (int) $userId;
        try {
            (new UserStateStore())->deleteUser($userId);
            $counters = new CounterStore();
            $counters->deleteUser($userId);
            $counters->removeGlobalMember((new Hasher(Secret::get()))->memberHash('user', $userId));
            (new EventLog())->deleteUser($userId);
            return true;
        } catch (\Throwable $e) {
            \XF::logException($e, false, "TrustGuard cleanup for user $userId failed, will retry: ");
            $this->queue($userId);
            return false;
        }
    }

    /**
     * Retry queued deletions; called hourly.
     */
    public function retryPending()
    {
        $pending = $this->pending();
        if (!$pending) {
            return;
        }
        \XF::registry()->set(self::PENDING_KEY, []);
        foreach ($pending as $userId) {
            $this->erase($userId);
        }
    }

    private function queue($userId)
    {
        try {
            $pending = $this->pending();
            $pending[] = $userId;
            \XF::registry()->set(self::PENDING_KEY, array_slice(array_values(array_unique($pending)), -self::MAX_PENDING));
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard could not queue a user cleanup: ');
        }
    }

    private function pending()
    {
        $pending = \XF::registry()->get(self::PENDING_KEY);
        return is_array($pending) ? array_map('intval', $pending) : [];
    }
}
