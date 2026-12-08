<?php
/**
 * Signal: posting from a network (and optionally a country) the user has
 * not used before.
 *
 * The network check compares the current IPv4 /24 or IPv6 /48 against the
 * user's history in XenForo's own IP log. The country check only runs when
 * an admin names a country header set by their proxy (for example
 * Cloudflare's CF-IPCountry); there is no GeoIP lookup. Either fact may be
 * unknown (null), in which case it adds nothing. Like all account signals it
 * only counts on items with a link or a DM fan-out.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class NewNetwork implements SignalInterface
{
    public function id()
    {
        return 'new_network';
    }

    public function label()
    {
        return 'New network or country';
    }

    public function group()
    {
        return self::GROUP_ACCOUNT;
    }

    public function evaluate(Context $context)
    {
        if (!$context->hasRiskyReach()) {
            return null;
        }
        $s = $context->settings;
        $points = 0.0;
        $reasons = [];

        if ($context->isNewNetwork === true) {
            $points += $s->float('newNetworkPoints');
            $reasons[] = 'network not seen before';
        }
        if ($context->isNewCountry === true) {
            $points += $s->float('newCountryPoints');
            $reasons[] = 'country not seen before';
        }

        return $points > 0 ? new Hit($points, ucfirst(implode(', ', $reasons))) : null;
    }
}
