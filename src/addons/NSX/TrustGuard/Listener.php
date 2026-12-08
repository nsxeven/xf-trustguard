<?php
/**
 * Code event listeners (registered in _data/code_event_listeners.xml).
 *
 * userPostDelete: when a user account is deleted, remove everything
 * TrustGuard holds about it (state, history counters, review log rows).
 */

namespace NSX\TrustGuard;

use NSX\TrustGuard\Data\CounterStore;
use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Data\UserStateStore;

class Listener
{
    /**
     * entity_post_delete, hint XF\Entity\User.
     */
    public static function userPostDelete(\XF\Mvc\Entity\Entity $entity)
    {
        $userId = (int) $entity->getEntityId();
        if (!$userId) {
            return;
        }
        try {
            (new UserStateStore())->deleteUser($userId);
            (new CounterStore())->deleteUser($userId);
            (new EventLog())->deleteUser($userId);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'TrustGuard user cleanup failed: ');
        }
    }
}
