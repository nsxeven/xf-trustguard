<?php
/**
 * The review log (xf_nsx_tg_event): one row per scored item that reached
 * Watch, scored at least "logMinScore" (0-100), or hit a signal error. Stores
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

    /** The review page counts matching rows up to this number only. */
    const COUNT_CAP = 10000;

    /**
     * @return int New event ID.
     */
    public function insert(Verdict $verdict, $userId, $contentType, $contentId, $threatLevel)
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
            'preset' => (string) $threatLevel,
            'signals' => self::encodeSignals($signals),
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
     * One page of events, newest first, paged by event ID instead of OFFSET
     * so deep pages cost the same as the first one.
     *
     * @param int $since    Only events at or after this time (0 = any).
     * @param int $beforeId Show events older than this ID (0 = newest).
     * @param int $afterId  Show events newer than this ID (going back a page).
     * @return array rows, older_id (for the next page, or 0), newer_id (or 0)
     */
    public function listing($minTier, $openOnly, $since, $beforeId, $afterId, $perPage)
    {
        list($where, $params) = self::filterClause($minTier, $openOnly, $since);
        list($cursor, $order, $cursorParams) = self::keyset($beforeId, $afterId);
        $rows = \XF::db()->fetchAll(
            'SELECT * FROM ' . self::TABLE . " WHERE $where$cursor ORDER BY event_id $order LIMIT " . ((int) $perPage + 1),
            array_merge($params, $cursorParams)
        );
        return self::page($rows, $beforeId, $afterId, $perPage);
    }

    /**
     * Number of matching events, counted up to COUNT_CAP.
     */
    public function countCapped($minTier, $openOnly, $since)
    {
        list($where, $params) = self::filterClause($minTier, $openOnly, $since);
        return (int) \XF::db()->fetchOne(
            'SELECT COUNT(*) FROM (SELECT 1 FROM ' . self::TABLE . " WHERE $where LIMIT " . self::COUNT_CAP . ') AS capped',
            $params
        );
    }

    /**
     * @return array [SQL condition, parameters]
     */
    public static function filterClause($minTier, $openOnly, $since)
    {
        $where = 'tier >= ? AND event_date >= ?';
        $params = [(int) $minTier, (int) $since];
        if ($openOnly) {
            $where .= ' AND review_state = ?';
            $params[] = self::REVIEW_OPEN;
        }
        return [$where, $params];
    }

    /**
     * @return array [extra SQL condition, ORDER BY direction, parameters]
     */
    public static function keyset($beforeId, $afterId)
    {
        if ($afterId > 0) {
            return [' AND event_id > ?', 'ASC', [(int) $afterId]];
        }
        if ($beforeId > 0) {
            return [' AND event_id < ?', 'DESC', [(int) $beforeId]];
        }
        return ['', 'DESC', []];
    }

    /**
     * Trim the extra row fetched to detect another page, put rows newest
     * first, and work out the IDs for the older and newer links.
     */
    public static function page(array $rows, $beforeId, $afterId, $perPage)
    {
        $hasMore = count($rows) > $perPage;
        $rows = array_slice($rows, 0, $perPage);
        if ($afterId > 0) {
            $rows = array_reverse($rows);
        }
        if (!$rows) {
            return ['rows' => [], 'older_id' => 0, 'newer_id' => 0];
        }
        $first = (int) $rows[0]['event_id'];
        $last = (int) $rows[count($rows) - 1]['event_id'];
        $goingBack = $afterId > 0;
        return [
            'rows' => $rows,
            'older_id' => ($goingBack || $hasMore) ? $last : 0,
            'newer_id' => ($goingBack ? $hasMore : ($beforeId > 0)) ? $first : 0,
        ];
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
