<?php
/**
 * Signal: one domain spread across many threads or conversations.
 *
 * Fires when a non-allow-listed domain from this item has appeared in at
 * least "domainSpreadMinThreads" different threads/conversations from this
 * user inside the window. Catches "one reply per hot thread" campaigns even
 * when each URL is made unique with junk parameters. For allow-listed hosts
 * the same full URL is counted instead, at "allowRepeatFactor" of the points.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class DomainSpread implements SignalInterface
{
    public function id()
    {
        return 'domain_spread';
    }

    public function label()
    {
        return 'Same domain across threads';
    }

    public function group()
    {
        return self::GROUP_BEHAVIOUR;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        $points = 0.0;
        $widest = 0;
        foreach ($context->links as $link) {
            $key = $context->spreadKey($link);
            $threads = isset($context->spreadThreads[$key]) ? $context->spreadThreads[$key] : 0;
            if ($threads < $s->int('domainSpreadMinThreads')) {
                continue;
            }
            $factor = $context->lists->isAllowed($link) ? $s->float('allowRepeatFactor') : 1.0;
            if ($s->float('domainSpreadPoints') * $factor > $points) {
                $points = $s->float('domainSpreadPoints') * $factor;
            }
            $widest = max($widest, $threads);
        }
        if ($points <= 0) {
            return null;
        }
        return new Hit($points, sprintf('Domain used in %d threads within %dh', $widest, $s->int('domainSpreadWindowHours')));
    }
}
