<?php
/**
 * Looks up the reporter account (option "Reporter account") and says
 * whether it can file reports: it must exist, be valid, not be banned and
 * have permission to report (Core\OptionRules::reporterAccount()).
 *
 * Used by Option\Validator when the option is saved, by the review page
 * and option pages for their warning, and by Service\ReportFiler before
 * each report, so an account that is banned or loses the permission later
 * turns reports into log-only items with a warning instead of errors.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\OptionRules;

class ReporterAccount
{
    /**
     * @param string $username
     * @return array [\XF\Entity\User|null, string|null problem]
     */
    public static function find($username)
    {
        $username = trim((string) $username);
        if ($username === '') {
            return [null, null];
        }
        $user = \XF::em()->findOne('XF:User', ['username' => $username]);
        $problem = OptionRules::reporterAccount($username, $user ? self::facts($user) : null);
        return [$problem === null ? $user : null, $problem];
    }

    /**
     * What OptionRules::reporterAccount() needs to know about a member.
     *
     * @param \XF\Entity\User $user
     */
    public static function facts($user)
    {
        $canReport = null;
        if (method_exists($user, 'canReport')) {
            $canReport = (bool) $user->canReport();
        } elseif (method_exists($user, 'hasPermission')) {
            $canReport = (bool) $user->hasPermission('general', 'report');
        }
        return [
            'user_state' => (string) $user->user_state,
            'is_banned' => (bool) $user->is_banned,
            'can_report' => $canReport,
        ];
    }
}
