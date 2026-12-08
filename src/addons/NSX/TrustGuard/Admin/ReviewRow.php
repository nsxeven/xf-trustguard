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
use NSX\TrustGuard\Core\Scale;
use NSX\TrustGuard\Data\EventLog;

class ReviewRow
{
    const TOP_SIGNALS = 3;

    /** Period filter => seconds back (0 = everything kept). */
    const PERIODS = ['day' => 86400, 'week' => 604800, 'month' => 2592000, 'all' => 0];


    /** Report outcomes (ReportFiler::file()) in plain words. */
    const REPORT_OUTCOMES = [
        'filed' => 'Reported',
        'budget' => 'Not reported: hourly report limit reached',
        'open' => 'Not reported: member already has an open report',
        'cooldown' => 'Not reported: member was reported recently',
        'no_reporter' => 'Not reported: no reporter account set',
        'bad_reporter' => 'Not reported: the reporter account cannot file reports',
        'refused' => 'Not reported: the reporter account may not report this item',
        'no_content' => 'Not reported: content was not saved',
        'failed' => 'Report failed (see server error log)',
    ];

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
            'score' => Scale::of(max((float) $row['item_score'], (float) $row['user_score'])),
            'tier' => $tier,
            'tier_name' => Scale::name(min($tier, Scale::VERY_HIGH)),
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

    /**
     * What happened, in plain words: "Reported", "Logged only (shadow mode)",
     * "Not reported: hourly report limit reached; sent to the approval queue".
     */
    public static function actionText(array $row)
    {
        $actions = array_filter(explode(',', (string) $row['actions']));
        if (!$actions) {
            return 'Logged';
        }
        if (empty($row['enforced'])) {
            return 'Logged only (shadow mode)';
        }
        $applied = [];
        foreach (array_filter(explode(',', (string) (isset($row['applied']) ? $row['applied'] : ''))) as $step) {
            $parts = explode(':', $step, 2);
            $applied[$parts[0]] = isset($parts[1]) ? $parts[1] : '';
        }

        $parts = [];
        foreach ($actions as $action) {
            if ($action === ActionLadder::REPORT) {
                $outcome = isset($applied['report']) ? $applied['report'] : '';
                $parts[] = isset(self::REPORT_OUTCOMES[$outcome]) ? self::REPORT_OUTCOMES[$outcome] : 'Report pending';
                continue;
            }
            $name = isset(ActionLadder::NAMES[$action]) ? ActionLadder::NAMES[$action] : $action;
            if (isset($applied[$action]) && in_array($applied[$action], ['failed', 'partial', 'cooldown', 'skipped'], true)) {
                $name .= ' (' . $applied[$action] . ')';
            }
            $parts[] = $name;
        }
        return ucfirst(implode('; ', $parts));
    }

    private static function where($contentType, $contentId)
    {
        $name = isset(self::CONTENT_NAMES[$contentType]) ? self::CONTENT_NAMES[$contentType] : (string) $contentType;
        return $contentId ? $name . ' #' . (int) $contentId : $name . ' (not sent)';
    }
}
