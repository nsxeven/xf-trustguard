<?php
/**
 * Maps a decision score to a tier and the tier to actions.
 *
 *   Tier 0  log only
 *   Tier 1  send this item to the moderation queue
 *   Tier 2  also hold this user's link posts for review for a while
 *   Tier 3  also email a staff alert
 *   Tier 4  also log the user out everywhere and add the quarantine group
 *           (only when containment is on and a quarantine group is set)
 *
 * There is no ban step. In shadow mode actions are worked out and logged but
 * never applied. Used by Service\Checker.
 */

namespace NSX\TrustGuard\Core;

class ActionLadder
{
    const MODERATE = 'moderate';
    const HOLD_LINKS = 'hold_links';
    const ALERT = 'alert';
    const CONTAIN = 'contain';

    private $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * @param float $decisionScore
     * @param bool  $forceReview   Deny-list hit or an active link hold.
     */
    public function tierFor($decisionScore, $forceReview = false)
    {
        $tier = 0;
        for ($i = 1; $i <= 4; $i++) {
            if ($decisionScore >= $this->settings->int('tier' . $i)) {
                $tier = $i;
            }
        }
        return ($forceReview && $tier < 1) ? 1 : $tier;
    }

    /**
     * Actions a tier calls for, before shadow mode is considered.
     *
     * @return string[]
     */
    public function actionsFor($tier)
    {
        $actions = [];
        if ($tier >= 1) {
            $actions[] = self::MODERATE;
        }
        if ($tier >= 2) {
            $actions[] = self::HOLD_LINKS;
        }
        if ($tier >= 3) {
            $actions[] = self::ALERT;
        }
        if ($tier >= 4 && $this->settings->containmentReady()) {
            $actions[] = self::CONTAIN;
        }
        return $actions;
    }

    /**
     * True only in enforce mode. Shadow mode logs what would have happened.
     */
    public function isEnforcing()
    {
        return $this->settings->mode() === Settings::MODE_ENFORCE;
    }
}
