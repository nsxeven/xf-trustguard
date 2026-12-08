<?php
/**
 * Turns raw XenForo records about the poster into a Core\Account.
 *
 * Data\AccountHistory reads the rows (user, session, change log, profile,
 * IP log, country header) and hands them over as plain arrays; this class
 * holds all the decisions, so tests can run the same logic.
 *
 * Raw keys:
 *   user                 user_id, register_date, message_count, last_activity,
 *                        is_staff, user_group_id, secondary_group_ids (int[])
 *   session_previous     'previousActivity' from the session, 0 if absent
 *   password_date        xf_user_profile.password_date, 0 if absent
 *   change_log           field => latest edit_date ('email', 'password')
 *   ip_history           binary IPs logged inside ipWindow()
 *   current_ip           binary IP of this request, or null
 *   country              value of the configured country header, or null
 *   contained_at         when TrustGuard last contained this user (state row)
 */

namespace NSX\TrustGuard\Core;

class AccountFacts
{
    /** A password date this close to TrustGuard's own containment is not a user change. */
    const CONTAINMENT_TOLERANCE = 120;

    /** A password date within this time of registration is the original password. */
    const REGISTRATION_TOLERANCE = 3600;

    /**
     * IP log range to compare against: the "newNetworkHistoryDays" before the
     * user's previous activity, so long-dormant accounts still have history.
     *
     * @return int[] [from, to]
     */
    public static function ipWindow($now, $previousActivity, $historyDays)
    {
        $to = $previousActivity > 0 ? (int) $previousActivity : (int) $now - 3600;
        return [$to - (int) $historyDays * 86400, $to];
    }

    /**
     * Last activity before this visit: the session value when XenForo keeps
     * one, else the stored last activity.
     */
    public static function previousActivity($sessionValue, $lastActivity)
    {
        return (int) $sessionValue > 0 ? (int) $sessionValue : (int) $lastActivity;
    }

    /**
     * @return int[]
     */
    public static function groupIds(array $user)
    {
        $ids = [(int) $user['user_group_id']];
        foreach ((array) $user['secondary_group_ids'] as $id) {
            $ids[] = (int) $id;
        }
        return $ids;
    }

    public static function isExempt(array $user, Settings $settings)
    {
        return !empty($user['is_staff'])
            || (bool) array_intersect(self::groupIds($user), $settings->idList('exemptGroupIds'));
    }

    public static function build(array $raw, Settings $settings, $now)
    {
        $user = $raw['user'];
        $account = new Account();
        $account->userId = (int) $user['user_id'];
        $account->registerDate = (int) $user['register_date'];
        $account->messageCount = (int) $user['message_count'];
        $account->previousActivity = self::previousActivity($raw['session_previous'], $user['last_activity']);
        $account->isExempt = self::isExempt($user, $settings);
        $account->isTrusted = (bool) array_intersect(self::groupIds($user), $settings->idList('trustedGroupIds'));

        $changes = $raw['change_log'];
        $account->emailChangedAt = isset($changes['email']) ? (int) $changes['email'] : 0;
        $account->passwordChangedAt = self::passwordChangedAt(
            isset($changes['password']) ? (int) $changes['password'] : 0,
            (int) $raw['password_date'],
            $account->registerDate,
            (int) $raw['contained_at']
        );

        $account->isNewNetwork = $raw['current_ip'] ? IpPrefix::isNew($raw['current_ip'], $raw['ip_history']) : null;
        $account->countryCode = $raw['country'];
        return $account;
    }

    /**
     * Latest real password change: the change log entry or the profile's
     * password date, ignoring the original password and TrustGuard's own
     * containment step (which moves the password date to end sessions).
     */
    public static function passwordChangedAt($changeLogDate, $passwordDate, $registerDate, $containedAt)
    {
        $fromProfile = 0;
        $isOriginal = $passwordDate <= $registerDate + self::REGISTRATION_TOLERANCE;
        $isContainment = $containedAt > 0 && abs($passwordDate - $containedAt) <= self::CONTAINMENT_TOLERANCE;
        if ($passwordDate > 0 && !$isOriginal && !$isContainment) {
            $fromProfile = $passwordDate;
        }
        return max($changeLogDate, $fromProfile);
    }
}
