<?php
/**
 * The review log (xf_nsx_tg_event): one row per scored item that reached
 * tier 1, scored at least "logMinScore", or hit a signal error. Stores
 * scores, tier, actions (planned and applied) and the signal ids with their
 * points and short reasons. No message text, URLs or IPs.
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
    const MAX_REASON_CHARS = 120;

    /**
     * @return int New event ID.
     */
    public function insert(Verdict $verdict, $userId, $contentType, $contentId, $preset)
    {
        $signals = [];
        foreach ($verdict->result->hits as $id => $hit) {
            $signals[$id] = [$hit->points, $hit->reason];
        }
        foreach ($verdict->result->errors as $id => $message) {
            $signals['error:' . $id] = [0, 'Signal failed and was skipped'];
        }
        if ($verdict->result->denied) {
            $signals['deny_list_review'] = [0, 'Deny-listed link, sent to review'];
        }
        return $this->write([
            'user_id' => (int) $userId,
            'content_type' => (string) $contentType,
            'content_id' => (int) $contentId,
            'item_score' => $verdict->itemScore,
            'user_score' => $verdict->userScore,
            'tier' => $verdict->tier,
            'actions' => implode(',', $verdict->actions),
            'enforced' => $verdict->enforced ? 1 : 0,
            'preset' => (string) $preset,
            'signals' => self::encodeSignals($signals),
        ]);
    }

    /**
     * Minimal row for a fail-safe verdict, so staff can see why the item
     * was queued even though the full check failed.
     */
    public function insertFailSafe(Verdict $verdict, $userId, $contentType, $contentId)
    {
        $reason = $verdict->reason === 'deny_list'
            ? 'Deny-listed link (full check failed)'
            : 'Link hold active (full check failed)';
        return $this->write([
            'user_id' => (int) $userId,
            'content_type' => (string) $contentType,
            'content_id' => (int) $contentId,
            'tier' => $verdict->tier,
            'actions' => implode(',', $verdict->actions),
            'enforced' => 1,
            'signals' => self::encodeSignals([$verdict->reason => [0, $reason]]),
        ]);
    }

    public function setApplied($eventId, array $applied)
    {
        \XF::db()->update(self::TABLE, ['applied' => substr(implode(',', $applied), 0, 100)], 'event_id = ?', (int) $eventId);
    }

    /**
     * JSON for the signals column, never longer than MAX_SIGNAL_BYTES:
     * reasons are shortened first, then the smallest hits are dropped.
     */
    public static function encodeSignals(array $signals)
    {
        foreach ($signals as $id => $hit) {
            $signals[$id][1] = function_exists('mb_substr')
                ? mb_substr((string) $hit[1], 0, self::MAX_REASON_CHARS, 'UTF-8')
                : substr((string) $hit[1], 0, self::MAX_REASON_CHARS);
        }
        uasort($signals, function ($a, $b) {
            return abs($b[0]) <=> abs($a[0]);
        });
        $json = json_encode($signals, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        while (strlen($json) > self::MAX_SIGNAL_BYTES && $signals) {
            array_pop($signals);
            $json = json_encode($signals, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }
        return $json;
    }

    public function find($eventId)
    {
        $row = \XF::db()->fetchRow('SELECT * FROM ' . self::TABLE . ' WHERE event_id = ?', (int) $eventId);
        return $row ?: null;
    }

    /**
     * Newest events first.
     *
     * @param int $since Only events at or after this time (0 = any).
     * @return array [rows, total]
     */
    public function listing($minTier, $openOnly, $since, $page, $perPage)
    {
        $where = 'tier >= ? AND event_date >= ?';
        $params = [(int) $minTier, (int) $since];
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

    /**
     * Mark every open event of a user as reviewed.
     */
    public function clearUser($userId, $reviewerId)
    {
        \XF::db()->update(self::TABLE, [
            'review_state' => self::REVIEW_CLEARED,
            'reviewed_by' => (int) $reviewerId,
            'reviewed_date' => \XF::$time,
        ], 'user_id = ? AND review_state = ?', [(int) $userId, self::REVIEW_OPEN]);
    }

    public function deleteUser($userId)
    {
        \XF::db()->delete(self::TABLE, 'user_id = ?', (int) $userId);
    }

    private function write(array $row)
    {
        $db = \XF::db();
        $db->insert(self::TABLE, $row + [
            'event_date' => \XF::$time,
            'item_score' => 0,
            'user_score' => 0,
            'preset' => '',
            'applied' => '',
            'review_state' => self::REVIEW_OPEN,
            'reviewed_by' => 0,
            'reviewed_date' => 0,
        ]);
        return (int) $db->lastInsertId();
    }
}
