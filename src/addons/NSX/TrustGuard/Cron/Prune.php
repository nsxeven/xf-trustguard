<?php
/**
 * Hourly cron (entry "nsxTgPrune" in _data/cron.xml).
 *
 * Deletes expired rows in batches of 5,000, stopping after about two
 * seconds so a large backlog is spread over several runs:
 *   review log          older than "logRetentionDays"
 *   domain history      older than "historyRetentionDays"
 *   other counters      older than 7 days (their windows are hours long)
 *   user state          idle for "historyRetentionDays"
 */

namespace NSX\TrustGuard\Cron;

use NSX\TrustGuard\Core\HistoryPlanner;
use NSX\TrustGuard\Data\CounterStore;
use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Data\SettingsLoader;
use NSX\TrustGuard\Data\UserStateStore;

class Prune
{
    const BATCH = 5000;
    const TIME_LIMIT = 2.0;
    const SHORT_COUNTER_DAYS = 7;

    public static function run()
    {
        $settings = SettingsLoader::load();
        $now = \XF::$time;
        $deadline = microtime(true) + self::TIME_LIMIT;
        $historyCutoff = $now - $settings->int('historyRetentionDays') * 86400;

        $jobs = [
            [EventLog::TABLE, 'event_date < ?', $now - $settings->int('logRetentionDays') * 86400],
            [CounterStore::TABLE, 'kind = ' . HistoryPlanner::KIND_DOMAIN . ' AND last_seen < ?', $historyCutoff],
            [CounterStore::TABLE, 'kind <> ' . HistoryPlanner::KIND_DOMAIN . ' AND last_seen < ?', $now - self::SHORT_COUNTER_DAYS * 86400],
            [UserStateStore::TABLE, 'last_seen < ? AND hold_links_until < ' . $now . ' AND dampen_until < ' . $now, $historyCutoff],
        ];
        foreach ($jobs as $job) {
            if (!self::deleteInBatches($job[0], $job[1], $job[2], $deadline)) {
                return;
            }
        }
    }

    /**
     * @return bool False when the time budget ran out.
     */
    private static function deleteInBatches($table, $where, $cutoff, $deadline)
    {
        $db = \XF::db();
        do {
            $deleted = $db->query("DELETE FROM $table WHERE $where LIMIT " . self::BATCH, $cutoff)->rowsAffected();
            if (microtime(true) >= $deadline) {
                return false;
            }
        } while ($deleted >= self::BATCH);
        return true;
    }
}
