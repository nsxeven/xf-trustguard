<?php
/**
 * Network prefix of a binary IP address: /24 for IPv4, /48 for IPv6.
 *
 * Used by Data\AccountHistory to compare the current address with the
 * user's IP history. Prefixes are compared in memory and never stored.
 */

namespace NSX\TrustGuard\Core;

class IpPrefix
{
    /**
     * @param string $binaryIp 4 or 16 bytes, as produced by inet_pton().
     * @return string|null
     */
    public static function of($binaryIp)
    {
        $length = strlen((string) $binaryIp);
        if ($length === 4) {
            return substr($binaryIp, 0, 3);
        }
        if ($length === 16) {
            return substr($binaryIp, 0, 6);
        }
        return null;
    }

    /**
     * Whether $current's prefix is missing from $history.
     *
     * @param string   $current Binary IP.
     * @param string[] $history Binary IPs.
     * @return bool|null Null when there is no usable history.
     */
    public static function isNew($current, array $history)
    {
        $prefix = self::of($current);
        if ($prefix === null) {
            return null;
        }
        $usable = 0;
        foreach ($history as $ip) {
            $known = self::of($ip);
            if ($known === null) {
                continue;
            }
            if ($known === $prefix) {
                return false;
            }
            $usable++;
        }
        return $usable > 0 ? true : null;
    }
}
