<?php
/**
 * The per-install HMAC secret used by Core\Hasher.
 *
 * Created by Setup at install and kept in XenForo's data registry rather
 * than in an option, so it never leaves the site in an options export.
 * If it goes missing (registry cleared, mismatched backup restore), a new
 * one is created, the old hashed history is deleted because it can no
 * longer be matched, and an error is logged so staff know history restarted.
 */

namespace NSX\TrustGuard\Data;

class Secret
{
    const REGISTRY_KEY = 'nsxTgSecret';

    /**
     * Current secret; replaces a missing one (see the file header).
     */
    public static function get()
    {
        $secret = \XF::registry()->get(self::REGISTRY_KEY);
        if (is_string($secret) && strlen($secret) >= 32) {
            return $secret;
        }
        $secret = self::create();
        self::resetHashedHistory();
        \XF::logError('TrustGuard secret was missing; created a new one and cleared hashed history.');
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

    private static function resetHashedHistory()
    {
        (new CounterStore())->deleteAll();
        \XF::db()->update(UserStateStore::TABLE, ['fingerprints' => '', 'countries' => ''], '1 = 1');
    }
}
