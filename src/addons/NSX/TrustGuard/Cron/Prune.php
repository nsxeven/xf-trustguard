<?php
/**
 * Hourly cron (entry "nsxTgPrune" in _data/cron.xml).
 *
 *   1. Switch Heightened back to Normal once its expiry time has passed.
 *   2. Clean up after deleted users (queue in xf_nsx_tg_erase), for up to
 *      one second; the rest continues next hour.
 *   3. Delete expired rows in batches of 5,000. Each job has its own time
 *      budget (half a second), so a large backlog in one table cannot stop
 *      the others from being pruned; the rest continues next hour:
 *        user state       idle for "historyRetentionDays"
 *        short counters   older than 7 days (their windows are hours long)
 *        domain history   unused for "historyRetentionDays"
 *        review log       older than "logRetentionDays"
 *        hourly stats     older than 8 days
 */

namespace NSX\TrustGuard\Cron;

use NSX\TrustGuard\Core\HistoryPlanner;
use NSX\TrustGuard\Core\PresetClock;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Data\CounterStore;
use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Data\SettingsLoader;
use NSX\TrustGuard\Data\Stats;
use NSX\TrustGuard\Data\UserEraser;
use NSX\TrustGuard\Data\UserStateStore;

class Prune
{
    const BATCH = 5000;
    const JOB_TIME_LIMIT = 0.5;
    const ERASE_TIME_LIMIT = 1.0;
    const SHORT_COUNTER_DAYS = 7;
    const HEIGHTENED_SINCE_KEY = 'nsxTgHeightenedSince';

    public static function run()
    {
        $settings = SettingsLoader::load();
        $now = \XF::$time;

        self::expireHeightened($settings, $now);
        (new UserEraser())->processQueue(microtime(true) + self::ERASE_TIME_LIMIT);

        foreach (self::jobs($settings, $now) as $job) {
            self::deleteInBatches($job[0], $job[1], $job[2], microtime(true) + self::JOB_TIME_LIMIT);
        }
    }

    /**
     * Delete jobs as [table, condition, cutoff]. Every condition can use an
     * index: counters by (kind, last_seen) with listed kinds, never "kind <>",
     * which would scan and lock most of the counter index.
     *
     * @return array[]
     */
    public static function jobs(Settings $settings, $now)
    {
        $historyCutoff = $now - $settings->int('historyRetentionDays') * 86400;
        $shortKinds = implode(',', HistoryPlanner::SHORT_KINDS);
        return [
            [UserStateStore::TABLE, 'last_seen < ? AND hold_links_until < ' . (int) $now
                . ' AND rate_limit_until < ' . (int) $now . ' AND dampen_until < ' . (int) $now, $historyCutoff],
            [CounterStore::TABLE, 'kind IN (' . $shortKinds . ') AND last_seen < ?', $now - self::SHORT_COUNTER_DAYS * 86400],
            [CounterStore::TABLE, 'kind = ' . HistoryPlanner::KIND_DOMAIN . ' AND last_seen < ?', $historyCutoff],
            [EventLog::TABLE, 'event_date < ?', $now - $settings->int('logRetentionDays') * 86400],
            [Stats::TABLE, 'stat_hour < ?', $now - Stats::PRUNE_DAYS * 86400],
        ];
    }

    private static function expireHeightened(Settings $settings, $now)
    {
        $registry = \XF::registry();
        $preset = $settings->isHeightened() ? Settings::PRESET_HEIGHTENED : Settings::PRESET_NORMAL;
        $step = PresetClock::step($preset, (int) $registry->get(self::HEIGHTENED_SINCE_KEY), $now, $settings->int('heightenedExpiryHours'));

        if ($step['expire']) {
            \XF::repository('XF:Option')->updateOption(SettingsLoader::optionId('preset'), Settings::PRESET_NORMAL);
            \XF::logError('TrustGuard switched the Heightened preset back to Normal after its expiry time.');
        }
        $registry->set(self::HEIGHTENED_SINCE_KEY, $step['since']);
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
