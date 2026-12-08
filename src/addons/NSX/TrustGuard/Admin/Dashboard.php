<?php
/**
 * Numbers and warnings for the top of the review page.
 *
 * Pure logic: turns hourly stats totals (Data\Stats::totals()) into the
 * share of scored posts at each level (OK, Watch, Report, Very high), a
 * short tuning hint, and plain
 * warnings (checks skipped because of errors, reports that could not be
 * filed, report limit reached). Used
 * by Admin\Controller\Review, Admin\Notice and the tests.
 */

namespace NSX\TrustGuard\Admin;

class Dashboard
{
    /** Above this share of scored posts reaching Report, suggest a lower threat level. */
    const HIGH_REPORT_RATE = 2.0;

    /** Below this many scored posts the hint says to wait for more data. */
    const MIN_SAMPLE = 200;

    /**
     * @param int[] $totals    Bucket => hits for the period.
     * @param int   $reportTier First level that files a report (0 = reports off).
     * @return array scored, rows (tier, name, count, percent), reported, budget, failed, failed_signal,
     *               report_failed, report_percent
     */
    public static function rates(array $totals, $reportTier)
    {
        $counts = [];
        for ($tier = 0; $tier <= \NSX\TrustGuard\Core\Scale::VERY_HIGH; $tier++) {
            $counts[$tier] = isset($totals['tier' . $tier]) ? (int) $totals['tier' . $tier] : 0;
        }
        $scored = array_sum($counts);

        $rows = [];
        $atReportTier = 0;
        foreach ($counts as $tier => $count) {
            $rows[] = [
                'tier' => $tier,
                'name' => \NSX\TrustGuard\Core\Scale::name($tier),
                'count' => $count,
                'percent' => self::percent($count, $scored),
            ];
            if ($reportTier > 0 && $tier >= $reportTier) {
                $atReportTier += $count;
            }
        }

        return [
            'scored' => $scored,
            'rows' => $rows,
            'report_tier_count' => $atReportTier,
            'report_percent' => self::percent($atReportTier, $scored),
            'reported' => self::get($totals, 'reported'),
            'budget' => self::get($totals, 'budget'),
            'failed' => self::get($totals, 'failed'),
            'failed_signal' => self::get($totals, 'failed_signal'),
            'report_failed' => self::get($totals, 'report_failed'),
        ];
    }

    /**
     * Day and week rates side by side, one row per level, for the template.
     */
    public static function table(array $day, array $week)
    {
        $rows = [];
        foreach ($day['rows'] as $i => $row) {
            $rows[] = [
                'tier' => $row['tier'],
                'name' => $row['name'],
                'day_count' => $row['count'],
                'day_percent' => $row['percent'],
                'week_count' => $week['rows'][$i]['count'],
                'week_percent' => $week['rows'][$i]['percent'],
            ];
        }
        return $rows;
    }

    /**
     * One sentence on whether thresholds look about right.
     */
    public static function hint(array $rates, $reportTier)
    {
        if ($reportTier < 1) {
            return 'Reports are off, so TrustGuard only logs. Turn them on under Advanced when the log looks right.';
        }
        if ($rates['scored'] < self::MIN_SAMPLE) {
            return 'Not enough scored posts yet to judge the settings. Check again after a few days.';
        }
        if ($rates['report_percent'] > self::HIGH_REPORT_RATE) {
            return sprintf(
                '%s%% of scored posts reach Report. If moderators close most of these reports without action, '
                . 'set the threat level to Low or turn down the checks that fire most.',
                $rates['report_percent']
            );
        }
        if ($rates['report_tier_count'] === 0) {
            return 'Nothing reached Report. If spam still gets through, turn up the checks it shows on the '
                . 'Watch list, or set the threat level to High during a wave.';
        }
        return 'Aim for reports that moderators nearly always act on. If they do, the settings are about right.';
    }

    /**
     * Warnings for the last 24 hours, most serious first, after a settings
     * problem such as a missing reporter account (OptionRules::reporter()).
     *
     * @return string[]
     */
    public static function warnings(array $rates, $reportsPerHour, $configProblem = null)
    {
        $out = $configProblem ? [(string) $configProblem] : [];
        if ($rates['failed'] > 0) {
            $out[] = sprintf(
                'TrustGuard skipped %d checks in the last 24 hours because of errors. Those posts went through '
                . 'unchecked. See Logs > Server error log (one entry per hour).',
                $rates['failed']
            );
        }
        if ($rates['failed_signal'] > 0) {
            $out[] = sprintf(
                'A single check failed and was skipped %d times in the last 24 hours. Scores were lower than '
                . 'normal. See Logs > Server error log.',
                $rates['failed_signal']
            );
        }
        if ($rates['report_failed'] > 0) {
            $out[] = sprintf(
                '%d automatic reports could not be filed in the last 24 hours, so those items were only logged. '
                . 'Check that the reporter account under Reports exists, is not banned and may report content, '
                . 'and see Logs > Server error log.',
                $rates['report_failed']
            );
        }
        if ($rates['budget'] > 0) {
            $out[] = sprintf(
                'The limit of %d automatic reports per hour was reached in the last 24 hours; %d items were only '
                . 'logged. Check the list below, and raise the limit or the thresholds if needed.',
                $reportsPerHour,
                $rates['budget']
            );
        }
        return $out;
    }

    private static function percent($part, $whole)
    {
        return $whole > 0 ? round($part * 100 / $whole, 2) : 0.0;
    }

    private static function get(array $totals, $key)
    {
        return isset($totals[$key]) ? (int) $totals[$key] : 0;
    }
}
