<?php
/**
 * Small windowed counter used for every TrustGuard history row.
 *
 * A row holds a hit count, the time the current window started, the time of
 * the last hit, and up to 16 eight-byte member hashes (thread IDs, user IDs or
 * recipients, all hashed).
 *
 * Fixed windows (repeat counts) start over once first_seen is older than the
 * window; this approximates a sliding window while keeping each row small.
 * Sliding rows ("has linked this domain before") stay alive as long as the
 * last hit is inside the window, so a domain used every week never expires.
 *
 * Pure logic; Data\CounterStore reads and writes the rows.
 */

namespace NSX\TrustGuard\Core;

class CounterWindow
{
    const MAX_MEMBERS = 16;
    const MEMBER_BYTES = 8;

    /**
     * Whether a stored row is still inside its window.
     */
    public static function isLive($row, $now, $windowSeconds, $sliding = false)
    {
        if (!is_array($row)) {
            return false;
        }
        $start = $sliding ? (int) $row['last_seen'] : (int) $row['first_seen'];
        return ($now - $start) <= $windowSeconds;
    }

    /**
     * Add one event to a row (or start a new row) and return the updated row.
     *
     * @param array|null $row     Existing row with hits, members, first_seen, last_seen.
     * @param string[]   $members 8-byte member hashes to add (thread, user or recipient).
     */
    public static function record($row, $now, $windowSeconds, array $members = [], $sliding = false)
    {
        if (!self::isLive($row, $now, $windowSeconds, $sliding)) {
            $row = ['hits' => 0, 'members' => '', 'first_seen' => $now, 'last_seen' => $now];
        }
        $row['hits'] = min(65535, (int) $row['hits'] + 1);
        $row['last_seen'] = $now;

        foreach ($members as $member) {
            if (!self::hasMember($row['members'], $member)) {
                $row['members'] = substr($row['members'] . $member, -self::MAX_MEMBERS * self::MEMBER_BYTES);
            }
        }
        return $row;
    }

    public static function memberCount($members)
    {
        return intdiv(strlen((string) $members), self::MEMBER_BYTES);
    }

    public static function hasMember($members, $member)
    {
        return self::memberOffset($members, $member) !== null;
    }

    /**
     * Remove one member hash, keeping the 8-byte alignment.
     */
    public static function removeMember($members, $member)
    {
        $offset = self::memberOffset($members, $member);
        if ($offset === null) {
            return $members;
        }
        return substr($members, 0, $offset) . substr($members, $offset + self::MEMBER_BYTES);
    }

    private static function memberOffset($members, $member)
    {
        for ($i = 0, $len = strlen((string) $members); $i < $len; $i += self::MEMBER_BYTES) {
            if (substr($members, $i, self::MEMBER_BYTES) === $member) {
                return $i;
            }
        }
        return null;
    }
}
