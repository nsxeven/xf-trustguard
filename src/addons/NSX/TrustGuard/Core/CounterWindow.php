<?php
/**
 * Small windowed counter used for every TrustGuard history row.
 *
 * A row holds a hit count, the time the current window started, and up to 16
 * four-byte member hashes (thread IDs, user IDs or recipients, all hashed).
 * When a window has expired the row starts over. This is an approximation of
 * a sliding window, accurate enough for "3 times in 24 hours" checks while
 * keeping each row a fixed small size.
 *
 * Pure logic; Data\CounterStore reads and writes the rows.
 */

namespace NSX\TrustGuard\Core;

class CounterWindow
{
    const MAX_MEMBERS = 16;
    const MEMBER_BYTES = 4;

    /**
     * Whether a stored row is still inside its window.
     */
    public static function isLive($row, $now, $windowSeconds)
    {
        return is_array($row) && ($now - (int) $row['first_seen']) <= $windowSeconds;
    }

    /**
     * Add one event to a row (or start a new row) and return the updated row.
     *
     * @param array|null $row     Existing row with hits, members, first_seen, last_seen.
     * @param string[]   $members 4-byte member hashes to add (thread, user or recipient).
     */
    public static function record($row, $now, $windowSeconds, array $members = [])
    {
        if (!self::isLive($row, $now, $windowSeconds)) {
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
        for ($i = 0, $len = strlen($members); $i < $len; $i += self::MEMBER_BYTES) {
            if (substr($members, $i, self::MEMBER_BYTES) === $member) {
                return true;
            }
        }
        return false;
    }
}
