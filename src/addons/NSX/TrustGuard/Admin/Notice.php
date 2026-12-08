<?php
/**
 * Warning box on TrustGuard's own option pages.
 *
 * Called from the template modification "nsx_tg_option_warnings" on the
 * admin "option_list" template through <xf:callback>. Shows the same
 * 24-hour warnings as the review page (checks skipped because of errors,
 * report limit reached) on option groups whose ID starts with "nsxTg".
 */

namespace NSX\TrustGuard\Admin;

use NSX\TrustGuard\Admin\Controller\Review;
use NSX\TrustGuard\Data\SettingsLoader;
use NSX\TrustGuard\Data\Stats;

class Notice
{
    /**
     * @param string                  $contents  Unused (tag body).
     * @param array                   $params    [option group ID]
     * @param \XF\Template\Templater $templater
     * @return string HTML, or '' when there is nothing to say.
     */
    public static function getOptionWarnings($contents, array $params, $templater)
    {
        $groupId = isset($params[0]) ? (string) $params[0] : '';
        if (strpos($groupId, SettingsLoader::OPTION_PREFIX) !== 0) {
            return '';
        }
        try {
            $settings = SettingsLoader::load();
            $rates = Dashboard::rates((new Stats())->totals(\XF::$time - 86400), $settings->int('reportFromTier'));
            $warnings = Dashboard::warnings($rates, $settings->int('reportsPerHour'), Review::configProblem($settings));
        } catch (\Throwable $e) {
            return '';
        }

        $html = '';
        foreach ($warnings as $warning) {
            $html .= '<div class="blockMessage blockMessage--warning blockMessage--iconic">'
                . htmlspecialchars($warning, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        return $html;
    }
}
