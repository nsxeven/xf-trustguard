<?php
/**
 * Automatic end of the High threat level.
 *
 * Cron\Prune calls step() every hour with the current threat level and the
 * time High was first seen switched on. When "highExpiryHours" have passed,
 * the cron sets the threat level back to Normal. 0 hours keeps High on
 * until an admin changes it.
 */

namespace NSX\TrustGuard\Core;

class PresetClock
{
    /**
     * @param string $preset Threat level (Settings::THREAT_*).
     * @param int    $since  When High was first seen on (0 = not tracked yet).
     * @return array ['since' => int, 'expire' => bool]
     */
    public static function step($preset, $since, $now, $expiryHours)
    {
        if ($preset !== Settings::THREAT_HIGH) {
            return ['since' => 0, 'expire' => false];
        }
        if ($since <= 0) {
            return ['since' => (int) $now, 'expire' => false];
        }
        $expire = $expiryHours > 0 && $now - $since >= $expiryHours * 3600;
        return ['since' => $expire ? 0 : (int) $since, 'expire' => $expire];
    }
}
