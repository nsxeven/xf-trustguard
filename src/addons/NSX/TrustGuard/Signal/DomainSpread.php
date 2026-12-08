<?php
/**
 * Signal: one domain spread across many threads or conversations.
 *
 * Fires when a non-allow-listed domain from this item has appeared in at
 * least "domainSpreadMinThreads" different threads/conversations from this
 * user inside the window. Catches "one reply per hot thread" campaigns even
 * when each URL is made unique with junk parameters.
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
        $widest = 0;
        foreach ($context->unlistedLinks() as $link) {
            if (isset($context->domainThreads[$link->domain])) {
                $widest = max($widest, $context->domainThreads[$link->domain]);
            }
        }
        if ($widest < $s->int('domainSpreadMinThreads') || $s->float('domainSpreadPoints') <= 0) {
            return null;
        }
        return new Hit(
            $s->float('domainSpreadPoints'),
            sprintf('Domain used in %d threads within %dh', $widest, $s->int('domainSpreadWindowHours'))
        );
    }
}
