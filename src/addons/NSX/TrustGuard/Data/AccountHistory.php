<?php
/**
 * Reads XenForo's own records about the poster for Core\AccountFacts.
 *
 *   previous activity   session 'previousActivity', else xf_user.last_activity
 *   credential changes  xf_change_log (email, password), xf_user_profile.password_date
 *   network history     xf_ip inside AccountFacts::ipWindow()
 *   country             optional proxy header named in the options
 *
 * Two indexed queries per check. Called by Service\Checker.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\AccountFacts;
use NSX\TrustGuard\Core\Settings;
use XF\Entity\User;

class AccountHistory
{
    const IP_HISTORY_ROWS = 200;
    const CHANGE_LOOKBACK_DAYS = 30;

    /**
     * The user fields AccountFacts needs, as a plain array.
     */
    public static function userRow(User $user)
    {
        return [
            'user_id' => (int) $user->user_id,
            'register_date' => (int) $user->register_date,
            'message_count' => (int) $user->message_count,
            'last_activity' => (int) $user->last_activity,
            'is_staff' => (bool) $user->is_staff,
            'user_group_id' => (int) $user->user_group_id,
            'secondary_group_ids' => array_map('intval', (array) $user->secondary_group_ids),
        ];
    }

    /**
     * @param array $state User state row (for the last containment time).
     */
    public function describe(User $user, Settings $settings, array $state, $now)
    {
        $userRow = self::userRow($user);
        $sessionPrevious = $this->sessionPreviousActivity();
        $previous = AccountFacts::previousActivity($sessionPrevious, $userRow['last_activity']);
        list($from, $to) = AccountFacts::ipWindow($now, $previous, $settings->int('newNetworkHistoryDays'));

        $raw = [
            'user' => $userRow,
            'session_previous' => $sessionPrevious,
            'password_date' => $this->passwordDate($user),
            'change_log' => $this->changeLog($userRow['user_id'], $now),
            'ip_history' => $this->ipHistory($userRow['user_id'], $from, $to),
            'current_ip' => \XF\Util\Ip::convertIpStringToBinary(\XF::app()->request()->getIp()) ?: null,
            'country' => $this->countryCode($settings),
            'contained_at' => isset($state['contained_at']) ? (int) $state['contained_at'] : 0,
        ];
        return AccountFacts::build($raw, $settings, $now);
    }

    private function sessionPreviousActivity()
    {
        try {
            $session = \XF::app()->session();
            return $session ? (int) $session->get('previousActivity') : 0;
        } catch (\Exception $e) {
            return 0;
        }
    }

    private function passwordDate(User $user)
    {
        $profile = $user->Profile;
        return ($profile && $profile->isValidColumn('password_date')) ? (int) $profile->password_date : 0;
    }

    private function changeLog($userId, $now)
    {
        return \XF::db()->fetchPairs(
            "SELECT field, MAX(edit_date) FROM xf_change_log
             WHERE content_type = 'user' AND content_id = ? AND field IN ('email', 'password') AND edit_date >= ?
             GROUP BY field",
            [(int) $userId, $now - self::CHANGE_LOOKBACK_DAYS * 86400]
        );
    }

    private function ipHistory($userId, $from, $to)
    {
        return \XF::db()->fetchAllColumn(
            'SELECT ip FROM xf_ip WHERE user_id = ? AND log_date BETWEEN ? AND ? ORDER BY log_date DESC LIMIT '
            . self::IP_HISTORY_ROWS,
            [(int) $userId, (int) $from, (int) $to]
        );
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
