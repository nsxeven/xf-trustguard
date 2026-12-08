<?php
/**
 * The 0-100 score staff see, and the lines that turn it into a level.
 *
 * Signals add up points (Core\Scorer). The shown score is those points
 * x 1.6, rounded and capped at 100:
 *
 *   points  0    10   25   30   43.75  50   56.25  62.5+
 *   score   0    16   40   48   70     80   90     100
 *
 * Levels, with the Normal threat level:
 *
 *   OK         0-39   nothing happens
 *   Watch      40-69  logged on the review page
 *   Report     70-89  one report into XenForo's report queue
 *   Very high  90+    the report says "high confidence"; optional actions
 *                     can be set to start here
 *
 * The threat level moves the lines: Low raises them (50 / 85 / 95), High
 * lowers them (30 / 55 / 80). The Normal lines are Advanced options.
 * Used by Core\ActionLadder, Core\ReportMessage and the admin pages.
 */

namespace NSX\TrustGuard\Core;

class Scale
{
    const FACTOR = 1.6;
    const MAX = 100;

    const OK = 0;
    const WATCH = 1;
    const REPORT = 2;
    const VERY_HIGH = 3;

    const NAMES = [self::OK => 'OK', self::WATCH => 'Watch', self::REPORT => 'Report', self::VERY_HIGH => 'Very high'];

    /** Threat level => change to the Watch, Report and Very high lines. */
    const SHIFTS = [
        Settings::THREAT_LOW => [10, 15, 5],
        Settings::THREAT_NORMAL => [0, 0, 0],
        Settings::THREAT_HIGH => [-10, -15, -10],
    ];

    /**
     * Points to the 0-100 score.
     */
    public static function of($points)
    {
        return (int) min(self::MAX, max(0, round((float) $points * self::FACTOR)));
    }

    /**
     * The three lines for a threat level, each between 1 and 100 and each
     * above the one before.
     *
     * @param int[] $normal Watch, Report and Very high lines at Normal.
     * @return int[] [watch, report, very high]
     */
    public static function lines(array $normal, $threatLevel)
    {
        $shift = isset(self::SHIFTS[$threatLevel]) ? self::SHIFTS[$threatLevel] : self::SHIFTS[Settings::THREAT_NORMAL];
        $lines = [];
        $previous = 0;
        foreach (array_values($normal) as $i => $line) {
            $line = max($previous + 1, min(self::MAX - 2 + $i, (int) $line + $shift[$i]));
            $lines[] = $previous = $line;
        }
        return $lines;
    }

    /**
     * Level for a 0-100 score.
     *
     * @param int[] $lines From lines().
     */
    public static function level($score, array $lines)
    {
        $level = self::OK;
        foreach ($lines as $i => $line) {
            if ($score >= $line) {
                $level = $i + 1;
            }
        }
        return $level;
    }

    public static function name($level)
    {
        return isset(self::NAMES[$level]) ? self::NAMES[$level] : 'Level ' . (int) $level;
    }
}
