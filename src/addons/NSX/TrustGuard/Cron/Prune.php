<?php
/**
 * Hourly cron (entry "nsxTgPrune" in _data/cron.xml).
 *
 *   1. Switch Heightened back to Normal once its expiry time has passed.
 *   2. Clean up after deleted users (queue in xf_nsx_tg_erase), for up to
 *      one second; the rest continues next hour.
 *   3. Delete expired rows in batches of 5,000, stopping after about two
 *      seconds so a large backlog is spread over several runs:
 *        review log       older than "logRetentionDays"
 *        domain history   unused for "historyRetentionDays"
 *        other counters   older than 7 days (their windows are hours long)
 *        user state       idle for "historyRetentionDays"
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
    const TIME_LIMIT = 2.0;
    const ERASE_TIME_LIMIT = 1.0;
    const SHORT_COUNTER_DAYS = 7;
    const HEIGHTENED_SINCE_KEY = 'nsxTgHeightenedSince';

    public static function run()
    {
        $settings = SettingsLoader::load();
        $now = \XF::$time;

        self::expireHeightened($settings, $now);
        (new UserEraser())->processQueue(microtime(true) + self::ERASE_TIME_LIMIT);

        $deadline = microtime(true) + self::TIME_LIMIT;
        $historyCutoff = $now - $settings->int('historyRetentionDays') * 86400;
        $jobs = [
            [EventLog::TABLE, 'event_date < ?', $now - $settings->int('logRetentionDays') * 86400],
            [CounterStore::TABLE, 'kind = ' . HistoryPlanner::KIND_DOMAIN . ' AND last_seen < ?', $historyCutoff],
            [CounterStore::TABLE, 'kind <> ' . HistoryPlanner::KIND_DOMAIN . ' AND last_seen < ?', $now - self::SHORT_COUNTER_DAYS * 86400],
            [UserStateStore::TABLE, 'last_seen < ? AND hold_links_until < ' . $now . ' AND dampen_until < ' . $now, $historyCutoff],
            [Stats::TABLE, 'stat_hour < ?', $now - Stats::PRUNE_DAYS * 86400],
        ];
        foreach ($jobs as $job) {
            if (!self::deleteInBatches($job[0], $job[1], $job[2], $deadline)) {
                return;
            }
        }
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
