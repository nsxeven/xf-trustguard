<?php
/**
 * Code event listeners (registered in _data/code_event_listeners.xml).
 *
 * userPostDelete: when a user account is deleted, remove everything
 * TrustGuard holds about it, including the hashed user ID inside shared
 * counters. Failed cleanups are retried by the hourly cron.
 */

namespace NSX\TrustGuard;

use NSX\TrustGuard\Data\UserEraser;

class Listener
{
    /**
     * entity_post_delete, hint XF\Entity\User.
     */
    public static function userPostDelete(\XF\Mvc\Entity\Entity $entity)
    {
        $userId = (int) $entity->getEntityId();
        if ($userId) {
            (new UserEraser())->erase($userId);
        }
    }
}
