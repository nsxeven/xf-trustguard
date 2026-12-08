<?php
/**
 * Signal: domains this user has never linked before.
 *
 * Points per new non-allow-listed domain (capped), plus extra points when
 * TrustGuard has never seen any external link from this user. History only
 * starts when the add-on is installed, which is one reason to run in shadow
 * mode for the first one or two weeks.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class NewDomain implements SignalInterface
{
    public function id()
    {
        return 'new_domain';
    }

    public function label()
    {
        return 'Domain new to this user';
    }

    public function group()
    {
        return self::GROUP_BEHAVIOUR;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        $new = [];
        foreach ($context->unlistedLinks() as $link) {
            if (empty($context->knownDomains[$link->domain])) {
                $new[$link->domain] = true;
            }
        }
        if (!$new) {
            return null;
        }

        $points = min(count($new) * $s->float('newDomainPoints'), $s->float('newDomainCap'));
        $reason = sprintf('%d domain(s) new to this user', count($new));
        if (!$context->hasLinkHistory) {
            $points += $s->float('firstLinkPoints');
            $reason .= ', first external link seen';
        }
        return $points > 0 ? new Hit($points, $reason) : null;
    }
}
