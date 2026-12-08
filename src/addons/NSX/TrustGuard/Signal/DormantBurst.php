<?php
/**
 * Signal: a long-dormant account comes back and starts posting links.
 *
 * Uses the user's last activity from before the current visit. Every link
 * item during the return visit picks this up, so a burst after a long
 * silence scores on each post. Text-only posts are never scored, so a
 * returning member saying hello is not affected.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class DormantBurst implements SignalInterface
{
    public function id()
    {
        return 'dormant_burst';
    }

    public function label()
    {
        return 'Dormant account posting links';
    }

    public function group()
    {
        return self::GROUP_ACCOUNT;
    }

    public function evaluate(Context $context)
    {
        if ($context->previousActivity <= 0 || !$context->hasRiskyReach()) {
            return null;
        }
        $s = $context->settings;
        $idleDays = (int) floor(($context->now - $context->previousActivity) / 86400);

        if ($idleDays >= $s->int('longDormantDays')) {
            $points = $s->float('longDormantPoints');
        } elseif ($idleDays >= $s->int('dormantDays')) {
            $points = $s->float('dormantPoints');
        } else {
            return null;
        }
        return $points > 0 ? new Hit($points, sprintf('Inactive for %d days before this visit', $idleDays)) : null;
    }
}
