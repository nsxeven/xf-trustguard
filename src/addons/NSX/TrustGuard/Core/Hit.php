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

    /** @var bool Raises the item to the report tier whatever the score (links past the scan limit). */
    public $forcesReview;

    /**
     * @var float Part of $points that comes only from other accounts' history
     *            (shared URL or layout). Scorer caps it unless this account
     *            shows its own risk, so others cannot push a member's score.
     */
    public $crossAccountPoints = 0.0;

    public function __construct($points, $reason, $forcesReview = false, $crossAccountPoints = 0.0)
    {
        $this->points = round((float) $points, 1);
        $this->reason = (string) $reason;
        $this->forcesReview = (bool) $forcesReview;
        $this->crossAccountPoints = round(min((float) $crossAccountPoints, $this->points), 1);
    }
}
