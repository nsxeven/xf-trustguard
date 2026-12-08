<?php
/**
 * The result of one signal firing: points and a short staff-facing reason.
 *
 * Returned by SignalInterface::evaluate(). Reasons are shown on the ACP
 * review page only, never to the posting user.
 */

namespace NSX\TrustGuard\Core;

class Hit
{
    /** @var float Can be negative (allow-list credit). */
    public $points;

    /** @var string */
    public $reason;

    /** @var bool Forces at least tier 1 whatever the score (deny-list hits). */
    public $forcesReview;

    public function __construct($points, $reason, $forcesReview = false)
    {
        $this->points = round((float) $points, 1);
        $this->reason = (string) $reason;
        $this->forcesReview = (bool) $forcesReview;
    }
}
