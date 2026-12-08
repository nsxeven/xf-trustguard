<?php
/**
 * Applies the side effects of an enforced verdict after the content is saved.
 *
 *   alert    email the configured staff address, at most once per user per
 *            cooldown period
 *   contain  clear "remember me" logins, end sessions by moving the password
 *            date forward, and add the quarantine group (if one is set)
 *
 * Moderation of the item itself is done by the service extension before the
 * save, and the link hold is stored with the user state. Called from
 * Service\Checker::commit(), only in enforce mode.
 */

namespace NSX\TrustGuard\Service;

use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\Verdict;
use NSX\TrustGuard\Data\UserStateStore;
use XF\Entity\User;

class ActionRunner
{
    const QUARANTINE_CHANGE_KEY = 'nsxTgQuarantine';

    private $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    public function run(Verdict $verdict, User $user, $eventId)
    {
        if ($verdict->wants(ActionLadder::ALERT)) {
            $this->alertStaff($verdict, $user, $eventId);
        }
        if ($verdict->wants(ActionLadder::CONTAIN)) {
            $this->contain($user);
        }
    }

    private function alertStaff(Verdict $verdict, User $user, $eventId)
    {
        $email = $this->settings->string('alertEmail');
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $lastAlert = (int) $verdict->pending['state']['last_alert_date'];
        if (\XF::$time - $lastAlert < $this->settings->int('alertCooldownHours') * 3600) {
            return;
        }

        \XF::app()->mailer()->newMail()
            ->setTo($email)
            ->setTemplate('nsx_tg_staff_alert', [
                'username' => $user->username,
                'userId' => $user->user_id,
                'tier' => $verdict->tier,
                'score' => round(max($verdict->itemScore, $verdict->userScore)),
                'eventId' => $eventId,
                'reviewUrl' => rtrim((string) \XF::options()->boardUrl, '/') . '/admin.php?trustguard/',
            ])
            ->queue();

        (new UserStateStore())->touchAlert($user->user_id, \XF::$time);
    }

    private function contain(User $user)
    {
        \XF::repository('XF:UserRemember')->clearUserRememberRecords($user->user_id);

        $profile = $user->Profile;
        if ($profile && $profile->isValidColumn('password_date')) {
            $profile->fastUpdate('password_date', \XF::$time);
        }

        $groupId = $this->settings->int('quarantineGroupId');
        if ($groupId > 0) {
            \XF::service('XF:User\UserGroupChange')
                ->addUserGroupChange($user->user_id, self::QUARANTINE_CHANGE_KEY, [$groupId]);
        }
    }
}
