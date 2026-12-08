<?php
/**
 * Automatic end of the Heightened preset.
 *
 * Cron\Prune calls step() every hour with the current preset and the time
 * Heightened was first seen switched on. When "heightenedExpiryHours" have
 * passed, the cron switches the preset back to Normal. 0 hours keeps
 * Heightened on until an admin changes it.
 */

namespace NSX\TrustGuard\Core;

class PresetClock
{
    /**
     * @param int $since When Heightened was first seen on (0 = not tracked yet).
     * @return array ['since' => int, 'expire' => bool]
     */
    public static function step($preset, $since, $now, $expiryHours)
    {
        if ($preset !== Settings::PRESET_HEIGHTENED) {
            return ['since' => 0, 'expire' => false];
        }
        if ($since <= 0) {
            return ['since' => (int) $now, 'expire' => false];
        }
        $expire = $expiryHours > 0 && $now - $since >= $expiryHours * 3600;
        return ['since' => $expire ? 0 : (int) $since, 'expire' => $expire];
    }
}
