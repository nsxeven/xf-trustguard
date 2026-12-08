<?php
/**
 * Signal: the same link posted again and again.
 *
 * Fires when one normalised, non-allow-listed URL appears in at least
 * "repeatUrlMinCount" of this user's items inside the window, or when
 * "sharedUrlMinUsers" different accounts posted it (one campaign run through
 * several hijacked accounts). Allow-listed hosts are skipped, so uploaders
 * reposting their own mirrors and popular links like GitHub are not hit.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class RepeatedUrl implements SignalInterface
{
    public function id()
    {
        return 'repeated_url';
    }

    public function label()
    {
        return 'Same link repeated';
    }

    public function group()
    {
        return self::GROUP_BEHAVIOUR;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        $mostRepeats = 0;
        $mostUsers = 0;
        foreach ($context->unlistedLinks() as $link) {
            $mostRepeats = max($mostRepeats, isset($context->urlRepeats[$link->url]) ? $context->urlRepeats[$link->url] : 1);
            $mostUsers = max($mostUsers, isset($context->urlUsers[$link->url]) ? $context->urlUsers[$link->url] : 1);
        }

        $points = 0.0;
        $reasons = [];
        $minCount = $s->int('repeatUrlMinCount');
        if ($mostRepeats >= $minCount) {
            $own = $s->float('repeatUrlPoints') + ($mostRepeats - $minCount) * $s->float('repeatUrlExtraPoints');
            $points += min($own, $s->float('repeatUrlCap'));
            $reasons[] = sprintf('one link posted %d times within %dh', $mostRepeats, $s->int('repeatUrlWindowHours'));
        }
        if ($mostUsers >= $s->int('sharedUrlMinUsers')) {
            $points += $s->float('sharedUrlPoints');
            $reasons[] = sprintf('same link from %d accounts', $mostUsers);
        }

        return $points > 0 ? new Hit($points, ucfirst(implode(', ', $reasons))) : null;
    }
}
