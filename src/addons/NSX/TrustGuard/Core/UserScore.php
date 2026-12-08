<?php
/**
 * Per-user running score with exponential decay.
 *
 * Stored as (score, updated_at) in xf_nsx_tg_user_state and decayed lazily
 * when read, so no cron is needed. Low-and-slow spam accumulates because the
 * half-life is measured in hours or days rather than minutes.
 */

namespace NSX\TrustGuard\Core;

class UserScore
{
    /**
     * Score left after $elapsed seconds with the given half-life.
     */
    public static function decay($score, $elapsed, $halfLifeHours)
    {
        if ($score <= 0) {
            return 0.0;
        }
        if ($halfLifeHours <= 0) {
            return 0.0;
        }
        $elapsed = max(0, $elapsed);
        return $score * pow(0.5, $elapsed / ($halfLifeHours * 3600));
    }

    /**
     * New running score after an item: decayed old score plus a share of the item.
     */
    public static function add($previous, $previousAt, $now, $itemScore, Settings $settings)
    {
        $decayed = self::decay($previous, $now - $previousAt, $settings->float('halfLifeHours'));
        $updated = $decayed + $itemScore * $settings->float('userScoreShare');
        return round(min(Scorer::MAX_ITEM_SCORE, $updated), 1);
    }

    /**
     * The score the action ladder uses: whichever is higher.
     */
    public static function decisionScore($itemScore, $userScore)
    {
        return max($itemScore, $userScore);
    }
}
