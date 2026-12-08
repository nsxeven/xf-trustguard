<?php
/**
 * ACP page "TrustGuard review" (admin.php?trustguard/).
 *
 * Lists scored items newest first: time, member, where it was posted, score,
 * tier, the strongest signals, what was done, and buttons. Filters by tier,
 * by period and by review state. Staff can "clear" a user (POST with
 * XenForo's CSRF token). Needs the admin permission "nsxTrustGuard". Row
 * formatting is in Admin\ReviewRow so it can be tested without XenForo.
 */

namespace NSX\TrustGuard\Admin\Controller;

use NSX\TrustGuard\Admin\ReviewRow;
use NSX\TrustGuard\Data\EventLog;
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
        $page = $this->filterPage();
        $input = $this->filter([
            'min_tier' => 'str',
            'period' => 'str',
            'show_cleared' => 'bool',
        ]);
        $minTier = $input['min_tier'] === '' ? self::DEFAULT_MIN_TIER : min(4, max(0, (int) $input['min_tier']));
        $period = isset(ReviewRow::PERIODS[$input['period']]) ? $input['period'] : 'week';
        $since = ReviewRow::periodStart($period, \XF::$time);

        list($rows, $total) = (new EventLog())->listing($minTier, !$input['show_cleared'], $since, $page, self::PER_PAGE);
        $this->assertValidPage($page, self::PER_PAGE, $total, 'trustguard');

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

        return $this->view('NSX\TrustGuard:Review\Listing', 'nsx_tg_review_list', [
            'events' => $events,
            'page' => $page,
            'perPage' => self::PER_PAGE,
            'total' => $total,
            'filters' => ['min_tier' => $minTier, 'period' => $period, 'show_cleared' => $input['show_cleared'] ? 1 : 0],
            'periods' => array_keys(ReviewRow::PERIODS),
            'tiers' => [1, 2, 3, 4],
        ]);
    }

    public function actionClear()
    {
        $this->assertPostOnly();

        $event = (new EventLog())->find($this->filter('event_id', 'uint'));
        if (!$event) {
            return $this->notFound();
        }
        (new ReviewActions())->clear($event, \XF::visitor()->user_id);

        return $this->redirect($this->buildLink('trustguard'), \XF::phrase('nsx_tg_user_cleared'));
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
