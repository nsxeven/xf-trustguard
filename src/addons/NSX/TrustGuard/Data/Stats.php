<?php
/**
 * Hourly counters for the review page (xf_nsx_tg_stat).
 *
 * One row per clock hour and bucket:
 *   tier0 .. tier4  scored items by tier (posts without links are not scored)
 *   reported        reports filed
 *   budget          reports skipped because the hourly budget was used up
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

    public static function hourStart($time)
    {
        return (int) $time - ((int) $time % 3600);
    }

    public function bump($bucket, $now)
    {
        \XF::db()->query(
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
        $statement = \XF::db()->query(
            'INSERT IGNORE INTO ' . self::TABLE . ' (stat_hour, bucket, hits) VALUES (?, ?, 1)',
            [self::hourStart($now), (string) $bucket]
        );
        return $statement->rowsAffected() > 0;
    }

    public function countThisHour($bucket, $now)
    {
        return (int) \XF::db()->fetchOne(
            'SELECT hits FROM ' . self::TABLE . ' WHERE stat_hour = ? AND bucket = ?',
            [self::hourStart($now), (string) $bucket]
        );
    }

    /**
     * Bucket => hits since $since.
     */
    public function totals($since)
    {
        return array_map('intval', \XF::db()->fetchPairs(
            'SELECT bucket, SUM(hits) FROM ' . self::TABLE . ' WHERE stat_hour >= ? GROUP BY bucket',
            self::hourStart($since)
        ));
    }
}
