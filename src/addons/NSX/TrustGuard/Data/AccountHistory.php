<?php
/**
 * Builds a Core\Account from XenForo's own records.
 *
 *   previous activity   session 'previousActivity', else xf_user.last_activity
 *   credential changes  xf_change_log (email), xf_user_profile.password_date
 *   network history     xf_ip, compared by /24 or /48 prefix in memory
 *   country             optional proxy header named in the options
 *
 * Two indexed queries per check. Called by Service\Checker.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\Account;
use NSX\TrustGuard\Core\IpPrefix;
use NSX\TrustGuard\Core\Settings;
use XF\Entity\User;

class AccountHistory
{
    const IP_HISTORY_ROWS = 200;
    const CHANGE_LOOKBACK_DAYS = 30;

    public function isExempt(User $user, Settings $settings)
    {
        if ($user->is_staff) {
            return true;
        }
        $groups = $settings->idList('exemptGroupIds');
        return $groups && $user->isMemberOf($groups);
    }

    public function describe(User $user, Settings $settings, $now)
    {
        $account = new Account();
        $account->userId = (int) $user->user_id;
        $account->registerDate = (int) $user->register_date;
        $account->messageCount = (int) $user->message_count;
        $account->previousActivity = $this->previousActivity($user);
        $account->isExempt = $this->isExempt($user, $settings);

        $trusted = $settings->idList('trustedGroupIds');
        $account->isTrusted = $trusted && $user->isMemberOf($trusted);

        list($account->passwordChangedAt, $account->emailChangedAt) = $this->credentialChanges($user, $now);

        $historyStart = $now - $settings->int('newNetworkHistoryDays') * 86400;
        $historyEnd = $account->previousActivity ?: $now - 3600;
        $account->isNewNetwork = $this->isNewNetwork($account->userId, $historyStart, $historyEnd);
        $account->countryCode = $this->countryCode($settings);

        return $account;
    }

    private function previousActivity(User $user)
    {
        try {
            $session = \XF::app()->session();
            $previous = $session ? (int) $session->get('previousActivity') : 0;
        } catch (\Exception $e) {
            $previous = 0;
        }
        return $previous ?: (int) $user->last_activity;
    }

    /**
     * @return int[] [password changed at, email changed at]
     */
    private function credentialChanges(User $user, $now)
    {
        $changes = \XF::db()->fetchPairs(
            "SELECT field, MAX(edit_date) FROM xf_change_log
             WHERE content_type = 'user' AND content_id = ? AND field IN ('email', 'password') AND edit_date >= ?
             GROUP BY field",
            [(int) $user->user_id, $now - self::CHANGE_LOOKBACK_DAYS * 86400]
        );
        $email = isset($changes['email']) ? (int) $changes['email'] : 0;
        $password = isset($changes['password']) ? (int) $changes['password'] : 0;

        $profile = $user->Profile;
        if ($profile && $profile->isValidColumn('password_date')) {
            $passwordDate = (int) $profile->password_date;
            // The password date of a brand-new account is its registration, not a change.
            if ($passwordDate > (int) $user->register_date + 3600) {
                $password = max($password, $passwordDate);
            }
        }
        return [$password, $email];
    }

    private function isNewNetwork($userId, $from, $to)
    {
        $current = \XF\Util\Ip::convertIpStringToBinary(\XF::app()->request()->getIp());
        if (!$current) {
            return null;
        }
        $history = \XF::db()->fetchAllColumn(
            'SELECT ip FROM xf_ip WHERE user_id = ? AND log_date BETWEEN ? AND ? ORDER BY log_date DESC LIMIT '
            . self::IP_HISTORY_ROWS,
            [(int) $userId, (int) $from, (int) $to]
        );
        return IpPrefix::isNew($current, $history);
    }

    private function countryCode(Settings $settings)
    {
        $header = $settings->string('countryHeader');
        if ($header === '' || !preg_match('/^[A-Za-z0-9-]{1,40}$/', $header)) {
            return null;
        }
        $value = \XF::app()->request()->getServer('HTTP_' . strtoupper(str_replace('-', '_', $header)));
        return is_string($value) ? strtoupper(trim($value)) : null;
    }
}
