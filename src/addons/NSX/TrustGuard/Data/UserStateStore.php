<?php
/**
 * Storage for per-user state (xf_nsx_tg_user_state): decaying score, link
 * hold, alert and report cooldowns, staff dampener and the small
 * fingerprint/country rings. One primary-key read per check; after save, one
 * short transaction that locks the row and merges the item's changes.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\StateMerge;

class UserStateStore
{
    const TABLE = 'xf_nsx_tg_user_state';

    /**
     * @return array State in Engine::STATE_DEFAULTS shape (defaults if no row).
     */
    public function get($userId)
    {
        $row = \XF::db()->fetchRow('SELECT * FROM ' . self::TABLE . ' WHERE user_id = ?', (int) $userId);
        return self::normalise($row ?: []);
    }

    /**
     * A database row in Engine::STATE_DEFAULTS shape with numeric types.
     */
    public static function normalise(array $row)
    {
        $state = array_merge(Engine::STATE_DEFAULTS, array_intersect_key($row, Engine::STATE_DEFAULTS));
        foreach (Engine::STATE_DEFAULTS as $key => $default) {
            if (is_int($default)) {
                $state[$key] = (int) $state[$key];
            } elseif (is_float($default)) {
                $state[$key] = (float) $state[$key];
            }
        }
        return $state;
    }

    /**
     * Apply one item's changes to the user's row under a row lock, so
     * concurrent posts cannot overwrite each other (see Core\StateMerge).
     */
    public function applyDelta($userId, array $delta)
    {
        $db = \XF::db();
        $db->beginTransaction();
        try {
            $db->query('INSERT IGNORE INTO ' . self::TABLE . ' (user_id) VALUES (?)', (int) $userId);
            $row = $db->fetchRow('SELECT * FROM ' . self::TABLE . ' WHERE user_id = ? FOR UPDATE', (int) $userId);
            $merged = StateMerge::apply(self::normalise($row ?: []), $delta);
            $db->update(self::TABLE, array_intersect_key($merged, Engine::STATE_DEFAULTS), 'user_id = ?', (int) $userId);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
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
        $this->raise($userId, 'last_alert_date', $time);
    }

    /**
     * Remember when TrustGuard moved the password date, so the credential
     * signal does not mistake it for a password change by the user.
     */
    public function markContained($userId, $time)
    {
        $this->raise($userId, 'contained_at', $time);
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

    /**
     * Remember when TrustGuard last filed or extended a report for this user.
     */
    public function markReported($userId, $time)
    {
        $this->raise($userId, 'last_report_at', $time);
    }

    /**
     * Move a time column forward only, in one statement.
     */
    private function raise($userId, $column, $time)
    {
        \XF::db()->query(
            'UPDATE ' . self::TABLE . " SET $column = GREATEST($column, ?) WHERE user_id = ?",
            [(int) $time, (int) $userId]
        );
    }

    public function deleteUser($userId)
    {
        \XF::db()->delete(self::TABLE, 'user_id = ?', (int) $userId);
    }
}
