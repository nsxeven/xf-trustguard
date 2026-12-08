<?php
/**
 * The per-install HMAC secret used by Core\Hasher.
 *
 * Created by Setup at install and kept in XenForo's data registry rather
 * than in an option, so it never leaves the site in an options export.
 * Deleting it (or uninstalling) makes all stored hashes meaningless, which
 * in effect resets TrustGuard's history.
 */

namespace NSX\TrustGuard\Data;

class Secret
{
    const REGISTRY_KEY = 'nsxTgSecret';

    /**
     * Current secret; creates one if it is missing.
     */
    public static function get()
    {
        $secret = \XF::registry()->get(self::REGISTRY_KEY);
        if (!is_string($secret) || strlen($secret) < 32) {
            $secret = self::create();
        }
        return $secret;
    }

    public static function create()
    {
        $secret = bin2hex(random_bytes(32));
        \XF::registry()->set(self::REGISTRY_KEY, $secret);
        return $secret;
    }

    public static function delete()
    {
        \XF::registry()->delete(self::REGISTRY_KEY);
    }
}
