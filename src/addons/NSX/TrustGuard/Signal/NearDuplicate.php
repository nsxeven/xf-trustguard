<?php
/**
 * Signal: text nearly identical to the user's recent posts.
 *
 * Compares this item's SimHash with the user's recent fingerprints. Each one
 * within "nearDuplicateDistance" bits counts as a match. Very short texts
 * get no fingerprint (see HistoryPlanner) and never fire.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Fingerprint;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class NearDuplicate implements SignalInterface
{
    public function id()
    {
        return 'near_duplicate';
    }

    public function label()
    {
        return 'Near-duplicate text';
    }

    public function group()
    {
        return self::GROUP_BEHAVIOUR;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        if ($context->simhash === '' || $s->float('nearDuplicatePoints') <= 0) {
            return null;
        }

        $maxDistance = $s->int('nearDuplicateDistance');
        $matches = 0;
        foreach ($context->recentFingerprints as $previous) {
            if (Fingerprint::distance($context->simhash, $previous) <= $maxDistance) {
                $matches++;
            }
        }
        if ($matches === 0) {
            return null;
        }

        $points = $s->float('nearDuplicatePoints') + ($matches - 1) * $s->float('nearDuplicateExtraPoints');
        return new Hit(
            min($points, $s->float('nearDuplicateCap')),
            sprintf('Text matches %d recent posts', $matches)
        );
    }
}
