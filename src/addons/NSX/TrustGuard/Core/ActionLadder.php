<?php
/**
 * Maps a decision score to a level and the level to actions.
 *
 * TrustGuard is a flag system first. Levels come from the 0-100 score
 * (Core\Scale). With the defaults:
 *
 *   Watch      logged on the TrustGuard review page
 *   Report     one report filed into XenForo's report queue
 *   Very high  the report is marked "high confidence"
 *
 * Levels are stored as tier numbers 1 to 3. Everything else is opt-in.
 * Each action has a "from level" option where 0 means off: staff alert
 * email, approval queue, link hold, rate limit,
 * refusing conversations, and logout plus quarantine group (containment,
 * which also needs a quarantine group). There is no ban step. In shadow
 * mode actions are worked out and logged but never applied, and no reports
 * are filed. Used by Core\Engine.
 */

namespace NSX\TrustGuard\Core;

class ActionLadder
{
    const REPORT = 'report';
    const ALERT = 'alert';
    const MODERATE = 'moderate';
    const HOLD_LINKS = 'hold_links';
    const RATE_LIMIT = 'rate_limit';
    const REFUSE_DM = 'refuse_dm';
    const CONTAIN = 'contain';

    /** Action => setting holding the first tier that takes it (0 = off). */
    const FROM_TIER = [
        self::CONTAIN => 'containFromTier',
        self::REPORT => 'reportFromTier',
        self::ALERT => 'alertFromTier',
        self::MODERATE => 'moderateFromTier',
        self::HOLD_LINKS => 'holdLinksFromTier',
        self::RATE_LIMIT => 'rateLimitFromTier',
        self::REFUSE_DM => 'refuseDmFromTier',
    ];

    /** Actions that change what a member can do. All are off by default. */
    const INTRUSIVE = [self::MODERATE, self::HOLD_LINKS, self::RATE_LIMIT, self::REFUSE_DM, self::CONTAIN];

    /** Plain names for the review page and report text. */
    const NAMES = [
        self::REPORT => 'reported',
        self::ALERT => 'staff alerted',
        self::MODERATE => 'sent to the approval queue',
        self::HOLD_LINKS => 'links held',
        self::RATE_LIMIT => 'rate limited',
        self::REFUSE_DM => 'conversation refused',
        self::CONTAIN => 'logged out and quarantined',
    ];

    private $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * @param float $decisionPoints Points before scaling (see Scale::of()).
     * @param int   $minimumTier    Raised for deny-list hits and unscanned links.
     */
    public function tierFor($decisionPoints, $minimumTier = 0)
    {
        $tier = Scale::level(Scale::of($decisionPoints), $this->settings->lines());
        return max($tier, min(Scale::VERY_HIGH, (int) $minimumTier));
    }

    /**
     * Level a deny-list hit is raised to: the report level, or Watch when
     * reports are off.
     */
    public function forcedTier()
    {
        return max(1, $this->settings->int('reportFromTier'));
    }

    /**
     * Actions a tier calls for, before shadow mode is considered.
     *
     * @return string[]
     */
    public function actionsFor($tier)
    {
        $actions = [];
        foreach (self::FROM_TIER as $action => $key) {
            $from = $this->settings->int($key);
            if ($from < 1 || $tier < $from) {
                continue;
            }
            if ($action === self::CONTAIN && !$this->settings->containmentReady()) {
                continue;
            }
            $actions[] = $action;
        }
        return $actions;
    }

    public function isHighConfidence($tier)
    {
        $from = $this->settings->int('highConfidenceTier');
        return $from > 0 && $tier >= $from;
    }

    /**
     * True only in enforce mode. Shadow mode logs what would have happened.
     */
    public function isEnforcing()
    {
        return $this->settings->mode() === Settings::MODE_ENFORCE;
    }
}
