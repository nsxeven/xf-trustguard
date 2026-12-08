<?php
/**
 * "Clear" from the ACP review page: marks the event reviewed, resets the
 * user's score and link hold, damps their scores for a few days, and takes
 * away the quarantine group if TrustGuard added it.
 *
 * It does not approve or delete content; that stays in XenForo's approval
 * queue. Called by Admin\Controller\Review::actionClear().
 */

namespace NSX\TrustGuard\Service;

use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Data\SettingsLoader;
use NSX\TrustGuard\Data\UserStateStore;

class ReviewActions
{
    public function clear(array $event, $reviewerId)
    {
        $settings = SettingsLoader::load();
        $userId = (int) $event['user_id'];

        (new EventLog())->markCleared($event['event_id'], $reviewerId);
        (new UserStateStore())->release($userId, \XF::$time + $settings->int('dampenerDays') * 86400);

        \XF::service('XF:User\UserGroupChange')
            ->removeUserGroupChange($userId, ActionRunner::QUARANTINE_CHANGE_KEY);
    }
}
