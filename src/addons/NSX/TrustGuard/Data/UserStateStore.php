<?php
/**
 * Storage for per-user state (xf_nsx_tg_user_state): decaying score, link
 * hold, alert cooldown, staff dampener and the small fingerprint/country
 * rings. One primary-key read per check, one upsert after save.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\Engine;

class UserStateStore
{
    const TABLE = 'xf_nsx_tg_user_state';

    /**
     * @return array State in Engine::STATE_DEFAULTS shape (defaults if no row).
     */
    public function get($userId)
    {
        $row = \XF::db()->fetchRow('SELECT * FROM ' . self::TABLE . ' WHERE user_id = ?', (int) $userId);
        if (!$row) {
            return Engine::STATE_DEFAULTS;
        }
        $state = array_merge(Engine::STATE_DEFAULTS, array_intersect_key($row, Engine::STATE_DEFAULTS));
        $state['score'] = (float) $state['score'];
        foreach (['score_date', 'hold_links_until', 'last_alert_date', 'dampen_until', 'contained_at', 'link_items', 'last_seen'] as $key) {
            $state[$key] = (int) $state[$key];
        }
        return $state;
    }

    public function save($userId, array $state)
    {
        $row = ['user_id' => (int) $userId] + array_intersect_key(
            array_merge(Engine::STATE_DEFAULTS, $state),
            Engine::STATE_DEFAULTS
        );
        $updates = [];
        foreach (array_keys(Engine::STATE_DEFAULTS) as $column) {
            $updates[] = "$column = VALUES($column)";
        }
        \XF::db()->insert(self::TABLE, $row, false, implode(', ', $updates));
    }

    /**
     * Staff cleared this user: reset the score and hold, damp future scores.
     */
    public function release($userId, $dampenUntil)
    {
        \XF::db()->update(self::TABLE, [
            'score' => 0,
            'hold_links_until' => 0,
            'dampen_until' => (int) $dampenUntil,
        ], 'user_id = ?', (int) $userId);
    }

    public function touchAlert($userId, $time)
    {
        \XF::db()->update(self::TABLE, ['last_alert_date' => (int) $time], 'user_id = ?', (int) $userId);
    }

    /**
     * Remember when TrustGuard moved the password date, so the credential
     * signal does not mistake it for a password change by the user.
     */
    public function markContained($userId, $time)
    {
        \XF::db()->update(self::TABLE, ['contained_at' => (int) $time], 'user_id = ?', (int) $userId);
    }

    /**
     * Link hold end time, for the fail-safe path. Returns 0 if unknown.
     */
    public function holdUntil($userId)
    {
        return (int) \XF::db()->fetchOne(
            'SELECT hold_links_until FROM ' . self::TABLE . ' WHERE user_id = ?',
            (int) $userId
        );
    }

    public function deleteUser($userId)
    {
        \XF::db()->delete(self::TABLE, 'user_id = ?', (int) $userId);
    }
}
