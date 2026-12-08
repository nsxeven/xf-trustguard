<?php
/**
 * ACP page "TrustGuard review" (admin.php?trustguard/).
 *
 * Top: warnings for the last 24 hours (errors, reports that could not be
 * filed, report limit) and for the reporter account, the share of
 * scored link posts at each tier for 24 hours and 7 days, and a tuning
 * hint. Below: scored items newest first, with filters by tier, period and
 * review state, paged by event ID (keyset) so deep pages stay cheap. Staff
 * can "clear" a user (POST with an explicit CSRF token check). Needs the
 * admin permission "nsxTrustGuard". Formatting is in Admin\ReviewRow and
 * Admin\Dashboard so it can be tested without XenForo.
 */

namespace NSX\TrustGuard\Admin\Controller;

use NSX\TrustGuard\Admin\Dashboard;
use NSX\TrustGuard\Admin\ReviewRow;
use NSX\TrustGuard\Core\OptionRules;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Data\ReporterAccount;
use NSX\TrustGuard\Data\SettingsLoader;
use NSX\TrustGuard\Data\Stats;
use NSX\TrustGuard\Service\ReviewActions;
use NSX\TrustGuard\Signal\Registry;
use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;

class Review extends AbstractController
{
    const PER_PAGE = 50;
    const DEFAULT_MIN_TIER = 1;

    protected function preDispatchController($action, ParameterBag $params)
    {
        $this->assertAdminPermission('nsxTrustGuard');
    }

    public function actionIndex()
    {
        $input = $this->filter([
            'min_tier' => 'str',
            'period' => 'str',
            'show_cleared' => 'bool',
            'before' => 'uint',
            'after' => 'uint',
        ]);
        $minTier = $input['min_tier'] === '' ? self::DEFAULT_MIN_TIER : min(3, max(0, (int) $input['min_tier']));
        $period = isset(ReviewRow::PERIODS[$input['period']]) ? $input['period'] : 'week';
        $since = ReviewRow::periodStart($period, \XF::$time);

        $log = new EventLog();
        $page = $log->listing($minTier, !$input['show_cleared'], $since, $input['before'], $input['after'], self::PER_PAGE);
        $total = $log->countCapped($minTier, !$input['show_cleared'], $since);

        $rows = $page['rows'];
        $userIds = array_unique(array_map('intval', array_column($rows, 'user_id')));
        $users = $userIds ? $this->em()->findByIds('XF:User', $userIds) : [];
        $labels = Registry::labels();

        $events = [];
        foreach ($rows as $row) {
            $event = ReviewRow::describe($row, $labels);
            $event['user'] = isset($users[$row['user_id']]) ? $users[$row['user_id']] : null;
            $event['content_url'] = $this->contentUrl($row['content_type'], $row['content_id']);
            $events[] = $event;
        }

        $filters = ['min_tier' => $minTier, 'period' => $period, 'show_cleared' => $input['show_cleared'] ? 1 : 0];
        return $this->view('NSX\TrustGuard:Review\Listing', 'nsx_tg_review_list', [
            'events' => $events,
            'total' => $total,
            'totalCapped' => $total >= EventLog::COUNT_CAP,
            'olderId' => $page['older_id'],
            'newerId' => $page['newer_id'],
            'filters' => $filters,
            'periods' => array_keys(ReviewRow::PERIODS),
            'tiers' => [1, 2, 3],
        ] + $this->dashboard());
    }

    public function actionClear()
    {
        $this->assertPostOnly();
        $this->assertValidCsrfToken($this->filter('_xfToken', 'str'));

        $event = (new EventLog())->find($this->filter('event_id', 'uint'));
        if (!$event) {
            return $this->notFound();
        }
        (new ReviewActions())->clear($event, \XF::visitor()->user_id);

        return $this->redirect($this->buildLink('trustguard'), \XF::phrase('nsx_tg_user_cleared'));
    }

    /**
     * Tier shares for 24 hours and 7 days, warnings and the tuning hint.
     */
    private function dashboard()
    {
        $settings = SettingsLoader::load();
        $reportTier = $settings->int('reportFromTier');
        $stats = new Stats();
        $day = Dashboard::rates($stats->totals(\XF::$time - 86400), $reportTier);
        $week = Dashboard::rates($stats->totals(\XF::$time - 7 * 86400), $reportTier);

        return [
            'rateDay' => $day,
            'rateWeek' => $week,
            'rateRows' => Dashboard::table($day, $week),
            'warnings' => Dashboard::warnings($day, $settings->int('reportsPerHour'), self::configProblem($settings)),
            'hint' => Dashboard::hint($week, $reportTier),
            'mode' => $settings->mode(),
            'reportsPerHour' => $settings->int('reportsPerHour'),
            'reportedToday' => $day['reported'],
        ];
    }

    /**
     * A settings mistake worth a warning, or null: no reporter account, or
     * one that cannot file reports (missing, not valid, banned, no
     * permission to report).
     */
    public static function configProblem(Settings $settings)
    {
        if ($settings->mode() !== Settings::MODE_ENFORCE) {
            return null;
        }
        $problem = OptionRules::reporter($settings->int('reportFromTier'), $settings->string('reporterUsername'));
        if ($problem !== null || $settings->int('reportFromTier') <= 0) {
            return $problem;
        }
        try {
            list(, $problem) = ReporterAccount::find($settings->string('reporterUsername'));
        } catch (\Throwable $e) {
            return null;
        }
        return $problem;
    }

    private function contentUrl($contentType, $contentId)
    {
        if (!$contentId) {
            return null;
        }
        $router = $this->app()->router('public');
        switch ($contentType) {
            case 'post':
                return $router->buildLink('canonical:posts', ['post_id' => $contentId]);
            case 'thread':
                return $router->buildLink('canonical:threads', ['thread_id' => $contentId, 'title' => '']);
            default:
                return null;
        }
    }
}
