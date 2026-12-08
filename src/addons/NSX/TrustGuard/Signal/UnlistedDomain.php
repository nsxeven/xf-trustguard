<?php
/**
 * Signal: domains outside the allow list, with a credit for listed ones.
 *
 * Adds points per distinct domain that is not allow-listed (capped) and
 * subtracts a credit per allow-listed domain (capped). The credit can bring
 * the content subtotal down to zero but never below, and never offsets
 * behaviour or account points (see Scorer).
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class UnlistedDomain implements SignalInterface
{
    public function id()
    {
        return 'unlisted_domain';
    }

    public function label()
    {
        return 'Domain not on the allow list';
    }

    public function group()
    {
        return self::GROUP_CONTENT;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        $listed = [];
        $unlisted = [];
        foreach ($context->links as $link) {
            if ($context->lists->isAllowed($link)) {
                $listed[$link->domain] = true;
            } else {
                $unlisted[$link->domain] = true;
            }
        }

        $penalty = min(count($unlisted) * $s->float('unlistedDomainPoints'), $s->float('unlistedDomainCap'));
        $credit = min(count($listed) * $s->float('allowCreditPoints'), $s->float('allowCreditCap'));
        $points = $penalty - $credit;
        if ($points == 0) {
            return null;
        }
        return new Hit($points, sprintf('%d unlisted, %d allow-listed domain(s)', count($unlisted), count($listed)));
    }
}
