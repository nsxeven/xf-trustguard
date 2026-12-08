<?php
/**
 * Storage for per-user state (xf_nsx_tg_user_state): decaying score, link
 * hold, rate limit, alert and report cooldowns, staff dampener and the small
 * fingerprint/country rings. One primary-key read per check; after save, one
 * short locked merge of the item's changes (applyDelta), inside the
 * transaction owned by Service\Checker (Data\WriteTransaction).
 *
 * Cooldowns are claimed with a single conditional UPDATE, so two requests
 * at the same moment cannot both send an alert or file a report.
 */

namespace NSX\TrustGuard\Data;

use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\StateMerge;

class UserStateStore
{
    const TABLE = 'xf_nsx_tg_user_state';

    /** @var \XF\Db\AbstractAdapter|null */
    private $db;

    /**
     * @param \XF\Db\AbstractAdapter|null $db Defaults to \XF::db(); tests pass a fake.
     */
    public function __construct($db = null)
    {
        $this->db = $db;
    }

    /**
     * @return array State in Engine::STATE_DEFAULTS shape (defaults if no row).
     */
    public function get($userId)
    {
        $row = $this->db()->fetchRow('SELECT * FROM ' . self::TABLE . ' WHERE user_id = ?', (int) $userId);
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
     * Must run inside Data\WriteTransaction::run(), which holds the lock
     * until the check's single commit; this method never commits.
     */
    public function applyDelta($userId, array $delta)
    {
        WriteTransaction::assertOpen('UserStateStore::applyDelta()');
        $db = $this->db();
        $db->query('INSERT IGNORE INTO ' . self::TABLE . ' (user_id) VALUES (?)', (int) $userId);
        $row = $db->fetchRow('SELECT * FROM ' . self::TABLE . ' WHERE user_id = ? FOR UPDATE', (int) $userId);
        $merged = StateMerge::apply(self::normalise($row ?: []), $delta);
        $db->update(self::TABLE, array_intersect_key($merged, Engine::STATE_DEFAULTS), 'user_id = ?', (int) $userId);
    }

    /**
     * Staff cleared this user: reset the score, hold and rate limit, and
     * damp future scores.
     */
    public function release($userId, $dampenUntil)
    {
        $this->db()->update(self::TABLE, [
            'score' => 0,
            'hold_links_until' => 0,
            'rate_limit_until' => 0,
            'dampen_until' => (int) $dampenUntil,
        ], 'user_id = ?', (int) $userId);
    }

    /**
     * True if this request may send a staff alert: no alert in the last
     * $cooldownSeconds. Records the alert time in the same statement.
     */
    public function claimAlert($userId, $now, $cooldownSeconds)
    {
        return $this->claim($userId, 'last_alert_date', $now, $cooldownSeconds);
    }

    /**
     * True if this request may file a report: none filed in the last
     * $cooldownSeconds. Records the report time in the same statement.
     */
    public function claimReport($userId, $now, $cooldownSeconds)
    {
        return $this->claim($userId, 'last_report_at', $now, $cooldownSeconds);
    }

    /**
     * Give back a report claim when filing failed, so the next item can try.
     */
    public function unclaimReport($userId, $claimedAt)
    {
        $this->db()->query(
            'UPDATE ' . self::TABLE . ' SET last_report_at = 0 WHERE user_id = ? AND last_report_at = ?',
            [(int) $userId, (int) $claimedAt]
        );
    }

    /**
     * Remember when TrustGuard moved the password date, so the credential
     * signal does not mistake it for a password change by the user.
     */
    public function markContained($userId, $time)
    {
        $this->db()->query(
            'UPDATE ' . self::TABLE . ' SET contained_at = GREATEST(contained_at, ?) WHERE user_id = ?',
            [(int) $time, (int) $userId]
        );
    }

    public function deleteUser($userId)
    {
        $this->db()->delete(self::TABLE, 'user_id = ?', (int) $userId);
    }

    private function claim($userId, $column, $now, $cooldownSeconds)
    {
        $statement = $this->db()->query(
            'UPDATE ' . self::TABLE . " SET $column = ? WHERE user_id = ? AND $column <= ?",
            [(int) $now, (int) $userId, (int) $now - (int) $cooldownSeconds]
        );
        return $statement->rowsAffected() > 0;
    }

    private function db()
    {
        return $this->db ?: \XF::db();
    }
}
