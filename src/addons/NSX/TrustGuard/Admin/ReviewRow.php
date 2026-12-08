<?php
/**
 * Turns one review-log row into what the review page shows.
 *
 * Pure logic used by Admin\Controller\Review and by the tests: tier name,
 * the strongest signals as chips, a plain description of what was done,
 * and the period filter.
 */

namespace NSX\TrustGuard\Admin;

use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Data\EventLog;

class ReviewRow
{
    const TOP_SIGNALS = 3;

    /** Period filter => seconds back (0 = everything kept). */
    const PERIODS = ['day' => 86400, 'week' => 604800, 'month' => 2592000, 'all' => 0];

    const TIER_NAMES = [0 => 'Logged', 1 => 'Queue', 2 => 'Hold links', 3 => 'Alert', 4 => 'Contain'];

    const CONTENT_NAMES = [
        'post' => 'Post',
        'thread' => 'Thread',
        'conversation' => 'Conversation',
        'conversation_message' => 'Conversation reply',
    ];

    public static function periodStart($period, $now)
    {
        $seconds = isset(self::PERIODS[$period]) ? self::PERIODS[$period] : self::PERIODS['week'];
        return $seconds ? (int) $now - $seconds : 0;
    }

    /**
     * @param array    $row    Row from xf_nsx_tg_event.
     * @param string[] $labels Signal id => label (Signal\Registry::labels()).
     */
    public static function describe(array $row, array $labels)
    {
        $tier = (int) $row['tier'];
        $signals = self::chips(EventLog::signals($row), $labels);

        return [
            'event_id' => (int) $row['event_id'],
            'user_id' => (int) $row['user_id'],
            'event_date' => (int) $row['event_date'],
            'content_type' => (string) $row['content_type'],
            'content_id' => (int) $row['content_id'],
            'where' => self::where($row['content_type'], $row['content_id']),
            'item_score' => round((float) $row['item_score'], 1),
            'user_score' => round((float) $row['user_score'], 1),
            'score' => round(max((float) $row['item_score'], (float) $row['user_score'])),
            'tier' => $tier,
            'tier_name' => isset(self::TIER_NAMES[$tier]) ? self::TIER_NAMES[$tier] : 'Tier ' . $tier,
            'chips' => array_slice($signals, 0, self::TOP_SIGNALS),
            'more_signals' => array_slice($signals, self::TOP_SIGNALS),
            'more_count' => max(0, count($signals) - self::TOP_SIGNALS),
            'more_text' => implode(', ', array_column(array_slice($signals, self::TOP_SIGNALS), 'label')),
            'action' => self::actionText($row),
            'cleared' => (int) $row['review_state'] === EventLog::REVIEW_CLEARED,
        ];
    }

    /**
     * Signals sorted by points, strongest first.
     */
    public static function chips(array $signals, array $labels)
    {
        $chips = [];
        foreach ($signals as $id => $hit) {
            $points = isset($hit[0]) ? (float) $hit[0] : 0.0;
            $chips[] = [
                'id' => (string) $id,
                'label' => isset($labels[$id]) ? $labels[$id] : ucfirst(str_replace('_', ' ', (string) $id)),
                'points' => round($points, 1),
                'reason' => isset($hit[1]) ? (string) $hit[1] : '',
                'tone' => $points >= 15 ? 'high' : ($points > 0 ? 'medium' : 'low'),
            ];
        }
        usort($chips, function ($a, $b) {
            return $b['points'] <=> $a['points'];
        });
        return $chips;
    }

    public static function actionText(array $row)
    {
        $actions = array_filter(explode(',', (string) $row['actions']));
        if (!$actions) {
            return 'Logged';
        }
        if (empty($row['enforced'])) {
            return 'Logged only (shadow mode)';
        }
        $names = [
            ActionLadder::MODERATE => 'queued',
            ActionLadder::HOLD_LINKS => 'links held',
            ActionLadder::ALERT => 'staff alerted',
            ActionLadder::CONTAIN => 'contained',
        ];
        $parts = [];
        foreach ($actions as $action) {
            $parts[] = isset($names[$action]) ? $names[$action] : $action;
        }
        $text = ucfirst(implode(', ', $parts));
        $applied = (string) (isset($row['applied']) ? $row['applied'] : '');
        if (strpos($applied, 'failed') !== false || strpos($applied, 'partial') !== false) {
            $text .= ' (' . str_replace(',', ', ', $applied) . ')';
        }
        return $text;
    }

    private static function where($contentType, $contentId)
    {
        $name = isset(self::CONTENT_NAMES[$contentType]) ? self::CONTENT_NAMES[$contentType] : (string) $contentType;
        return $contentId ? $name . ' #' . (int) $contentId : $name . ' (not sent)';
    }
}
