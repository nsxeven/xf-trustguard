<?php
/**
 * Output of Scorer::score() for one item.
 */

namespace NSX\TrustGuard\Core;

class ScoreResult
{
    /** @var Hit[] Keyed by signal id. */
    public $hits = [];

    public $contentPoints = 0.0;
    public $behaviourPoints = 0.0;
    public $accountPoints = 0.0;

    /** @var float Final item score after multipliers, 0..150. */
    public $itemScore = 0.0;

    /** @var bool Points from other accounts' history were capped. */
    public $crossAccountCapped = false;

    /** @var bool A hit demands review regardless of score (oversized post). */
    public $forcesReview = false;

    /** @var bool A link is on the deny list; set by Engine, not by a signal. */
    public $denied = false;

    /** @var string[] signal id => error message for signals that threw; logged by the checker. */
    public $errors = [];

    /**
     * Whether any signal added points (allow-list credit alone does not count).
     */
    public function hasPositiveHit()
    {
        foreach ($this->hits as $hit) {
            if ($hit->points > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Compact form for the event log: signal id => points.
     */
    public function summary()
    {
        $out = [];
        foreach ($this->hits as $id => $hit) {
            $out[$id] = $hit->points;
        }
        return $out;
    }
}
