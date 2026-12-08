<?php
/**
 * Signal: a link to a domain on the admin deny list.
 *
 * Adds "denyDomainPoints" and forces at least tier 1 (moderation queue)
 * whatever the final score, including for trusted groups. Staff remain
 * exempt. Domains only reach the deny list by an admin adding them.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class DenyListDomain implements SignalInterface
{
    public function id()
    {
        return 'deny_list';
    }

    public function label()
    {
        return 'Deny-listed domain';
    }

    public function group()
    {
        return self::GROUP_CONTENT;
    }

    public function evaluate(Context $context)
    {
        foreach ($context->links as $link) {
            if ($context->lists->isDenied($link)) {
                return new Hit($context->settings->float('denyDomainPoints'), 'Domain is on the deny list', true);
            }
        }
        return null;
    }
}
