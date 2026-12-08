<?php
/**
 * ACP page "TrustGuard review" (admin.php?trustguard/).
 *
 * Lists recent scored items, newest first, with the signals that fired,
 * their points and reasons, and the item/user scores. Staff can "clear" a
 * user from here (POST with XenForo's CSRF token). Needs the admin
 * permission "nsxTrustGuard". Route defined in _data/routes.xml.
 */

namespace NSX\TrustGuard\Admin\Controller;

use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Service\ReviewActions;
use NSX\TrustGuard\Signal\Registry;
use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;

class Review extends AbstractController
{
    const PER_PAGE = 50;

    protected function preDispatchController($action, ParameterBag $params)
    {
        $this->assertAdminPermission('nsxTrustGuard');
    }

    public function actionIndex()
    {
        $page = $this->filterPage();
        $minTier = min(4, $this->filter('min_tier', 'uint'));
        $showCleared = $this->filter('show_cleared', 'bool');

        list($rows, $total) = (new EventLog())->listing($minTier, !$showCleared, $page, self::PER_PAGE);
        $this->assertValidPage($page, self::PER_PAGE, $total, 'trustguard');

        $userIds = array_unique(array_map('intval', array_column($rows, 'user_id')));
        $users = $userIds ? $this->em()->findByIds('XF:User', $userIds) : [];

        $events = [];
        foreach ($rows as $row) {
            $events[] = $this->describeEvent($row, isset($users[$row['user_id']]) ? $users[$row['user_id']] : null);
        }

        return $this->view('NSX\TrustGuard:Review\Listing', 'nsx_tg_review_list', [
            'events' => $events,
            'page' => $page,
            'perPage' => self::PER_PAGE,
            'total' => $total,
            'filters' => ['min_tier' => $minTier, 'show_cleared' => $showCleared ? 1 : 0],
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

    /**
     * Flatten one log row into what the template shows.
     */
    private function describeEvent(array $row, $user)
    {
        $labels = Registry::labels();
        $signals = [];
        foreach (EventLog::signals($row) as $id => $hit) {
            $signals[] = [
                'label' => isset($labels[$id]) ? $labels[$id] : $id,
                'points' => isset($hit[0]) ? $hit[0] : 0,
                'reason' => isset($hit[1]) ? $hit[1] : '',
            ];
        }

        return [
            'event_id' => $row['event_id'],
            'user' => $user,
            'user_id' => $row['user_id'],
            'event_date' => $row['event_date'],
            'content_type' => $row['content_type'],
            'content_id' => $row['content_id'],
            'content_url' => $this->contentUrl($row['content_type'], $row['content_id']),
            'item_score' => round($row['item_score'], 1),
            'user_score' => round($row['user_score'], 1),
            'tier' => $row['tier'],
            'actions' => $row['actions'],
            'enforced' => (bool) $row['enforced'],
            'cleared' => (int) $row['review_state'] === EventLog::REVIEW_CLEARED,
            'signals' => $signals,
        ];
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
