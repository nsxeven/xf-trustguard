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

    /** @var bool A hit demands review regardless of score (deny list). */
    public $forcesReview = false;

    /** @var string[] Signals that threw; logged by the checker. */
    public $errors = [];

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
