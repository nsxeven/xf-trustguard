<?php
/**
 * Signal: links disguised to get past filters or fool readers.
 *
 * Defanged links ("hxxp", "[.]", "(dot)"), "user@host" tricks or invisible
 * characters inside a URL, invisible characters inside a URL or more than
 * two anywhere in the text, and [URL] anchor text that shows a different domain from the
 * real target.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class ObfuscatedLink implements SignalInterface
{
    const INVISIBLE_ALLOWANCE = 2;

    public function id()
    {
        return 'obfuscated_link';
    }

    public function label()
    {
        return 'Disguised link';
    }

    public function group()
    {
        return self::GROUP_CONTENT;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        $found = [];

        $disguised = $context->extract->obfuscationMarkers > 0;
        $mismatch = false;
        $hiddenInUrl = false;
        foreach ($context->links as $link) {
            $disguised = $disguised || $link->isObfuscated;
            $hiddenInUrl = $hiddenInUrl || $link->hasInvisible;
            $mismatch = $mismatch || $link->anchorMismatch;
        }

        if ($disguised) {
            $found['defanged or hidden URL'] = $s->float('obfuscatedPoints');
        }
        if ($hiddenInUrl || $context->extract->invisibleCount > self::INVISIBLE_ALLOWANCE) {
            $found['invisible characters'] = $s->float('invisibleCharPoints');
        }
        if ($mismatch) {
            $found['anchor text shows another domain'] = $s->float('anchorMismatchPoints');
        }

        $points = min(array_sum($found), $s->float('obfuscationCap'));
        return $points > 0 ? new Hit($points, ucfirst(implode(', ', array_keys($found)))) : null;
    }
}
