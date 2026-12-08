<?php
/**
 * Degraded-mode bookkeeping.
 *
 * TrustGuard is fail-open: when a check throws, the post goes through as if
 * TrustGuard were not installed. Each failure is counted in the hourly
 * stats so the review page and TrustGuard's option pages can show a
 * warning, and the first failure of each clock hour is written to
 * XenForo's server error log (later ones are only counted, so a broken
 * install cannot flood the log). Called by Service\Checker.
 */

namespace NSX\TrustGuard\Data;

class Health
{
    const FAILED = 'failed';
    const SIGNAL_FAILED = 'failed_signal';

    /** @var bool[] Fallback when even the stats table cannot be written. */
    private static $loggedThisRequest = [];

    /**
     * A whole check was skipped because of an error.
     */
    public static function checkFailed(\Throwable $e, $stage)
    {
        self::record(self::FAILED, 'failed_logged', function () use ($e, $stage) {
            \XF::logException($e, false, "TrustGuard skipped a check ($stage); the post went through. Further errors this hour are only counted: ");
        });
    }

    /**
     * One signal threw and was skipped; the rest of the check ran.
     *
     * @param string[] $errors Signal id => message.
     */
    public static function signalsFailed(array $errors)
    {
        self::record(self::SIGNAL_FAILED, 'failed_sig_log', function () use ($errors) {
            $parts = [];
            foreach ($errors as $id => $message) {
                $parts[] = "$id: $message";
            }
            \XF::logError('TrustGuard signals failed and were skipped (further errors this hour are only counted): ' . implode('; ', $parts));
        });
    }

    private static function record($bucket, $logMarker, callable $log)
    {
        try {
            $stats = new Stats();
            $stats->bump($bucket, \XF::$time);
            if ($stats->firstThisHour($logMarker, \XF::$time)) {
                $log();
            }
        } catch (\Throwable $statsError) {
            if (empty(self::$loggedThisRequest[$bucket])) {
                self::$loggedThisRequest[$bucket] = true;
                $log();
            }
        }
    }
}
