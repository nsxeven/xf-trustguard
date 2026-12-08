<?php
/**
 * Signal: the same post layout repeated.
 *
 * The layout hash (line types plus linked domains, see Fingerprint::layout)
 * survives synonym swaps. Fires when this user reused the layout
 * "structureUserMinCount" times in the window, or when
 * "structureGlobalMinUsers" different accounts used it (a campaign run
 * through several hijacked accounts).
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class StructureRepeat implements SignalInterface
{
    public function id()
    {
        return 'structure_repeat';
    }

    public function label()
    {
        return 'Same post layout repeated';
    }

    public function group()
    {
        return self::GROUP_BEHAVIOUR;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        if ($s->float('structurePoints') <= 0 || !$context->unlistedLinks()) {
            return null;
        }

        if ($context->layoutUsers >= $s->int('structureGlobalMinUsers')) {
            return new Hit($s->float('structurePoints'), sprintf('Layout used by %d accounts', $context->layoutUsers));
        }
        if ($context->layoutRepeats >= $s->int('structureUserMinCount')) {
            return new Hit($s->float('structurePoints'), sprintf('Layout reused %d times', $context->layoutRepeats));
        }
        return null;
    }
}
