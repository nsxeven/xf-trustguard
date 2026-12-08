<?php
/**
 * Signal: the same post layout repeated.
 *
 * The layout hash (line types plus linked domains, see Fingerprint::layout)
 * survives synonym swaps. Only layouts with some structure are tracked (see
 * HistoryPlanner::layoutIsDistinctive), so one-line "look at this" posts
 * never match. Fires when this user reused the layout
 * "structureUserMinCount" times in the window, or when
 * "structureGlobalMinUsers" different accounts used it. The second case
 * counts as cross-account points unless this user also reused it.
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
        $points = $s->float('structurePoints');
        if ($points <= 0 || $context->layoutRepeats === 0) {
            return null;
        }

        if ($context->layoutRepeats >= $s->int('structureUserMinCount')) {
            return new Hit($points, sprintf('Layout reused %d times', $context->layoutRepeats));
        }
        if ($context->layoutUsers >= $s->int('structureGlobalMinUsers')) {
            $crossAccount = $context->layoutRepeats >= 2 ? 0.0 : $points;
            return new Hit($points, sprintf('Layout used by %d accounts', $context->layoutUsers), false, $crossAccount);
        }
        return null;
    }
}
