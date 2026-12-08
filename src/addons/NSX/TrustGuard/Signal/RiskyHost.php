<?php
/**
 * Signal: hosts that hide the real destination or are rarely legitimate.
 *
 * Per link: URL shorteners and link lockers, raw IP addresses (including
 * decimal and hex forms), punycode or non-ASCII hosts, and suspicious TLDs.
 * Each kind counts once per item; the total is capped by "riskyHostCap".
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class RiskyHost implements SignalInterface
{
    public function id()
    {
        return 'risky_host';
    }

    public function label()
    {
        return 'Shortener, raw IP, punycode or suspicious TLD';
    }

    public function group()
    {
        return self::GROUP_CONTENT;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        $lists = $context->lists;
        $found = [];

        foreach ($context->links as $link) {
            if ($lists->isShortener($link)) {
                $found['shortener'] = $s->float('shortenerPoints');
            }
            if ($link->isRawIp) {
                $found['raw IP'] = $s->float('rawIpPoints');
            }
            if ($link->isPunycode) {
                $found['punycode host'] = $s->float('punycodePoints');
            }
            if ($lists->hasSuspiciousTld($link) && !$lists->isAllowed($link)) {
                $found['suspicious TLD'] = $s->float('suspiciousTldPoints');
            }
        }

        $points = min(array_sum($found), $s->float('riskyHostCap'));
        return $points > 0 ? new Hit($points, ucfirst(implode(', ', array_keys($found)))) : null;
    }
}
