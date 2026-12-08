<?php
/**
 * Hourly counters for the review page (xf_nsx_tg_stat).
 *
 * One row per clock hour and bucket:
 *   tier0 .. tier3  scored items by level: OK, Watch, Report, Very high
 *   reported        reports filed (taken with reserve(), so this is also the
 *                   hourly report budget used so far)
 *   budget          reports skipped because the hourly budget was used up
 *   report_failed   reports not filed because the reporter account could not
 *                   report or XenForo refused the report (item only logged)
 *   failed          checks skipped because of an error (fail-open)
 *   failed_logged   marker so a failure is written to the error log once an hour
 *
 * Written by Service\Checker and Service\ReportFiler, read by
 * Admin\Controller\Review, pruned by Cron\Prune after PRUNE_DAYS.
 */

namespace NSX\TrustGuard\Data;

class Stats
{
    const TABLE = 'xf_nsx_tg_stat';
    const PRUNE_DAYS = 8;
    const REPORT_FAILED = 'report_failed';

    /** @var \XF\Db\AbstractAdapter|null */
    private $db;

    /**
     * @param \XF\Db\AbstractAdapter|null $db Defaults to \XF::db(); tests pass a fake.
     */
    public function __construct($db = null)
    {
        $this->db = $db;
    }

    public static function hourStart($time)
    {
        return (int) $time - ((int) $time % 3600);
    }

    public function bump($bucket, $now)
    {
        $this->db()->query(
            'INSERT INTO ' . self::TABLE . ' (stat_hour, bucket, hits) VALUES (?, ?, 1)'
            . ' ON DUPLICATE KEY UPDATE hits = hits + 1',
            [self::hourStart($now), (string) $bucket]
        );
    }

    /**
     * True for the first caller of this clock hour, false afterwards.
     */
    public function firstThisHour($bucket, $now)
    {
        $statement = $this->db()->query(
            'INSERT IGNORE INTO ' . self::TABLE . ' (stat_hour, bucket, hits) VALUES (?, ?, 1)',
            [self::hourStart($now), (string) $bucket]
        );
        return $statement->rowsAffected() > 0;
    }

    /**
     * Take one of $limit slots in this clock hour's $bucket. True if a slot
     * was free. The cap check and the increment are one UPDATE, so parallel
     * requests cannot take more than $limit slots between them.
     */
    public function reserve($bucket, $now, $limit)
    {
        if ((int) $limit <= 0) {
            return false;
        }
        $hour = self::hourStart($now);
        $this->db()->query(
            'INSERT IGNORE INTO ' . self::TABLE . ' (stat_hour, bucket, hits) VALUES (?, ?, 0)',
            [$hour, (string) $bucket]
        );
        $statement = $this->db()->query(
            'UPDATE ' . self::TABLE . ' SET hits = hits + 1 WHERE stat_hour = ? AND bucket = ? AND hits < ?',
            [$hour, (string) $bucket, (int) $limit]
        );
        return $statement->rowsAffected() > 0;
    }

    /**
     * Give back a slot taken with reserve() when the work it was for failed.
     */
    public function release($bucket, $now)
    {
        $this->db()->query(
            'UPDATE ' . self::TABLE . ' SET hits = hits - 1 WHERE stat_hour = ? AND bucket = ? AND hits > 0',
            [self::hourStart($now), (string) $bucket]
        );
    }

    public function countThisHour($bucket, $now)
    {
        return (int) $this->db()->fetchOne(
            'SELECT hits FROM ' . self::TABLE . ' WHERE stat_hour = ? AND bucket = ?',
            [self::hourStart($now), (string) $bucket]
        );
    }

    /**
     * Bucket => hits since $since.
     */
    public function totals($since)
    {
        return array_map('intval', $this->db()->fetchPairs(
            'SELECT bucket, SUM(hits) FROM ' . self::TABLE . ' WHERE stat_hour >= ? GROUP BY bucket',
            self::hourStart($since)
        ));
    }

    private function db()
    {
        return $this->db ?: \XF::db();
    }
}
