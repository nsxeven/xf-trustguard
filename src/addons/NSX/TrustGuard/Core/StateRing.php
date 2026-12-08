<?php
/**
 * Compact rings stored in the user state row.
 *
 * fingerprints: up to 20 entries of [4-byte timestamp][8-byte SimHash].
 * countries:    up to 10 entries of an 8-byte hashed country code.
 *
 * Pure logic, used by Core\HistoryPlanner and Core\Engine.
 */

namespace NSX\TrustGuard\Core;

class StateRing
{
    const FINGERPRINTS = 20;
    const COUNTRIES = 10;

    /**
     * SimHashes from the ring that are no older than $windowSeconds.
     *
     * @return string[]
     */
    public static function recentFingerprints($ring, $now, $windowSeconds)
    {
        $out = [];
        for ($i = 0, $len = strlen((string) $ring); $i + 12 <= $len; $i += 12) {
            $time = unpack('N', substr($ring, $i, 4))[1];
            if ($now - $time <= $windowSeconds) {
                $out[] = substr($ring, $i + 4, 8);
            }
        }
        return $out;
    }

    public static function addFingerprint($ring, $now, $simhash)
    {
        $ring = (string) $ring . pack('N', $now) . $simhash;
        return substr($ring, -self::FINGERPRINTS * 12);
    }

    public static function hasMember($ring, $member)
    {
        return CounterWindow::hasMember((string) $ring, $member);
    }

    public static function addMember($ring, $member)
    {
        if (self::hasMember($ring, $member)) {
            return (string) $ring;
        }
        return substr((string) $ring . $member, -self::COUNTRIES * CounterWindow::MEMBER_BYTES);
    }
}
