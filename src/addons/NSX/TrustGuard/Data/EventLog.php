<?php
/**
 * The review log (xf_nsx_tg_event): one row per scored item where at least
 * one signal fired. Stores scores, tier, actions and the signal ids with
 * their points and short reasons. No message text, URLs or IPs.
 *
 * Written by Service\Checker, read by Admin\Controller\Review, pruned by
 * Cron\Prune.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\Verdict;

class EventLog
{
    const TABLE = 'xf_nsx_tg_event';
    const REVIEW_OPEN = 0;
    const REVIEW_CLEARED = 1;
    const MAX_SIGNAL_BYTES = 4000;

    /**
     * @return int New event ID.
     */
    public function insert(Verdict $verdict, $userId, $contentType, $contentId, $preset)
    {
        $signals = [];
        foreach ($verdict->result->hits as $id => $hit) {
            $signals[$id] = [$hit->points, $hit->reason];
        }
        $db = \XF::db();
        $db->insert(self::TABLE, [
            'user_id' => (int) $userId,
            'content_type' => (string) $contentType,
            'content_id' => (int) $contentId,
            'event_date' => \XF::$time,
            'item_score' => $verdict->itemScore,
            'user_score' => $verdict->userScore,
            'tier' => $verdict->tier,
            'actions' => implode(',', $verdict->actions),
            'enforced' => $verdict->enforced ? 1 : 0,
            'preset' => (string) $preset,
            'signals' => substr(json_encode($signals), 0, self::MAX_SIGNAL_BYTES),
            'review_state' => self::REVIEW_OPEN,
            'reviewed_by' => 0,
            'reviewed_date' => 0,
        ]);
        return (int) $db->lastInsertId();
    }

    public function find($eventId)
    {
        $row = \XF::db()->fetchRow('SELECT * FROM ' . self::TABLE . ' WHERE event_id = ?', (int) $eventId);
        return $row ?: null;
    }

    /**
     * Newest events first.
     *
     * @return array [rows, total]
     */
    public function listing($minTier, $openOnly, $page, $perPage)
    {
        $where = 'tier >= ?';
        $params = [(int) $minTier];
        if ($openOnly) {
            $where .= ' AND review_state = ?';
            $params[] = self::REVIEW_OPEN;
        }

        $db = \XF::db();
        $total = (int) $db->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . " WHERE $where", $params);
        $offset = max(0, ((int) $page - 1) * (int) $perPage);
        $rows = $db->fetchAll(
            'SELECT * FROM ' . self::TABLE . " WHERE $where ORDER BY event_date DESC, event_id DESC"
            . ' LIMIT ' . (int) $perPage . ' OFFSET ' . $offset,
            $params
        );
        return [$rows, $total];
    }

    /**
     * Signals of one row as id => [points, reason].
     */
    public static function signals(array $row)
    {
        $decoded = json_decode((string) $row['signals'], true);
        return is_array($decoded) ? $decoded : [];
    }

    public function markCleared($eventId, $reviewerId)
    {
        \XF::db()->update(self::TABLE, [
            'review_state' => self::REVIEW_CLEARED,
            'reviewed_by' => (int) $reviewerId,
            'reviewed_date' => \XF::$time,
        ], 'event_id = ?', (int) $eventId);
    }

    public function deleteUser($userId)
    {
        \XF::db()->delete(self::TABLE, 'user_id = ?', (int) $userId);
    }
}
