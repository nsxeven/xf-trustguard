<?php
/**
 * Applies the side effects of an enforced verdict after the content is saved.
 *
 *   contain  (opt-in) clear "remember me" logins, move the password date
 *            forward to end other sessions (see VERIFY.md), add the
 *            quarantine group
 *   report   file one report into XenForo's report queue (Service\ReportFiler)
 *   alert    (opt-in) email the staff address, at most once per member per
 *            cooldown period
 *
 * Containment runs first and each step has its own error handling, so a
 * failed report or mail can never skip containment. What actually happened
 * is written to the event's "applied" column. Approval queue, link hold,
 * rate limit and conversation refusal are applied by the service extensions
 * and the user state. Called from Service\Checker::commit(), only in
 * enforce mode.
 */

namespace NSX\TrustGuard\Service;

use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\Verdict;
use NSX\TrustGuard\Data\EventLog;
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

    /**
     * @return string[] Applied steps, e.g. ['contain:ok', 'report:filed'].
     */
    public function run(Verdict $verdict, User $user, $eventId, $contentType, $contentId)
    {
        $applied = [];
        if ($verdict->wants(ActionLadder::CONTAIN)) {
            $applied[] = $this->attempt('contain', function () use ($user) {
                return $this->contain($user);
            });
        }
        if ($verdict->wants(ActionLadder::REPORT)) {
            $otherDone = $this->otherDone($verdict);
            $applied[] = $this->attempt('report', function () use ($verdict, $user, $contentType, $contentId, $otherDone) {
                return (new ReportFiler($this->settings))->file($verdict, $user, $contentType, $contentId, $otherDone);
            });
        }
        if ($verdict->wants(ActionLadder::ALERT)) {
            $applied[] = $this->attempt('alert', function () use ($verdict, $user, $eventId) {
                return $this->alertStaff($verdict, $user, $eventId);
            });
        }

        if ($applied && $eventId) {
            try {
                (new EventLog())->setApplied($eventId, $applied);
            } catch (\Throwable $e) {
                \XF::logException($e, false, 'TrustGuard could not record applied actions: ');
            }
        }
        return $applied;
    }

    private function attempt($name, callable $step)
    {
        try {
            return $name . ':' . $step();
        } catch (\Throwable $e) {
            \XF::logException($e, false, "TrustGuard action '$name' failed: ");
            return $name . ':failed';
        }
    }

    /**
     * Opt-in actions applied to this item, in plain words, for the report text.
     *
     * @return string[]
     */
    private function otherDone(Verdict $verdict)
    {
        $done = [];
        foreach (ActionLadder::INTRUSIVE as $action) {
            if ($verdict->wants($action)) {
                $done[] = ActionLadder::NAMES[$action];
            }
        }
        if (($verdict->linkHeld || $verdict->rateLimited) && !$verdict->wants(ActionLadder::MODERATE)) {
            $done[] = $verdict->linkHeld ? 'held under an earlier link hold' : 'held by the rate limit';
        }
        return $done;
    }

    /**
     * @return string 'ok', or 'partial' when sessions could not be ended.
     */
    private function contain(User $user)
    {
        $status = 'ok';
        \XF::repository('XF:UserRemember')->clearUserRememberRecords($user->user_id);

        $profile = $user->Profile;
        if ($profile && $profile->isValidColumn('password_date')) {
            $profile->fastUpdate('password_date', \XF::$time);
            (new UserStateStore())->markContained($user->user_id, \XF::$time);
        } else {
            \XF::logError('TrustGuard containment could not end sessions: xf_user_profile.password_date is missing.');
            $status = 'partial';
        }

        \XF::service('XF:User\UserGroupChange')->addUserGroupChange(
            $user->user_id,
            self::QUARANTINE_CHANGE_KEY,
            [$this->settings->int('quarantineGroupId')]
        );
        return $status;
    }

    /**
     * @return string 'sent', 'skipped' (no address) or 'cooldown'.
     */
    private function alertStaff(Verdict $verdict, User $user, $eventId)
    {
        $email = $this->settings->string('alertEmail');
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'skipped';
        }
        if (!(new UserStateStore())->claimAlert($user->user_id, \XF::$time, $this->settings->int('alertCooldownHours') * 3600)) {
            return 'cooldown';
        }

        \XF::app()->mailer()->newMail()
            ->setTo($email)
            ->setTemplate('nsx_tg_staff_alert', [
                'username' => $user->username,
                'userId' => $user->user_id,
                'tier' => \NSX\TrustGuard\Core\Scale::name($verdict->tier),
                'score' => \NSX\TrustGuard\Core\Scale::of(max($verdict->itemScore, $verdict->userScore)),
                'eventId' => $eventId,
                'reviewUrl' => \XF::app()->router('admin')->buildLink('canonical:trustguard'),
            ])
            ->queue();
        return 'sent';
    }
}
