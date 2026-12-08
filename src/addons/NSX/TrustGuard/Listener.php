<?php
/**
 * Code event listeners (registered in _data/code_event_listeners.xml).
 *
 * userPostDelete: when a user account is deleted, queue the user for
 * cleanup. The hourly cron (Cron\Prune) removes the user's rows and their
 * hashed ID inside shared counters within a time budget, so deleting a
 * user costs one small INSERT here.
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
        if (!$userId) {
            return;
        }
        try {
            (new UserEraser())->queue($userId);
        } catch (\Throwable $e) {
            \XF::logException($e, false, "TrustGuard could not queue the cleanup of user $userId: ");
        }
    }
}
