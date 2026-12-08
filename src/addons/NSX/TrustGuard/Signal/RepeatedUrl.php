<?php
/**
 * Signal: the same link posted again and again.
 *
 * Fires when one normalised URL appears in at least "repeatUrlMinCount" of
 * this user's items inside the window, or when "sharedUrlMinUsers"
 * different accounts posted it (one campaign run through several hijacked
 * accounts). Links on allow-listed hosts still count, at "allowRepeatFactor"
 * of the points, because file hosts can carry malware too.
 *
 * The shared-URL part depends on other accounts' posts, so unless this user
 * repeated the link themselves it is marked as cross-account points, which
 * the Scorer caps for accounts that show no risk of their own.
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
        $own = 0.0;
        $shared = 0.0;
        $mostRepeats = 0;
        $mostUsers = 0;
        $sharedIsOwn = false;

        foreach ($context->links as $link) {
            $factor = $context->lists->isAllowed($link) ? $s->float('allowRepeatFactor') : 1.0;
            $repeats = isset($context->urlRepeats[$link->url]) ? $context->urlRepeats[$link->url] : 1;
            $users = isset($context->urlUsers[$link->url]) ? $context->urlUsers[$link->url] : 1;

            if ($repeats >= $s->int('repeatUrlMinCount')) {
                $points = $s->float('repeatUrlPoints') + ($repeats - $s->int('repeatUrlMinCount')) * $s->float('repeatUrlExtraPoints');
                $own = max($own, min($points, $s->float('repeatUrlCap')) * $factor);
                $mostRepeats = max($mostRepeats, $repeats);
            }
            if ($users >= $s->int('sharedUrlMinUsers') && $s->float('sharedUrlPoints') * $factor > $shared) {
                $shared = $s->float('sharedUrlPoints') * $factor;
                $mostUsers = $users;
                $sharedIsOwn = $repeats >= 2;
            }
        }

        $reasons = [];
        if ($own > 0) {
            $reasons[] = sprintf('one link posted %d times within %dh', $mostRepeats, $s->int('repeatUrlWindowHours'));
        }
        if ($shared > 0) {
            $reasons[] = sprintf('same link from %d accounts', $mostUsers);
        }
        if (!$reasons) {
            return null;
        }
        return new Hit($own + $shared, ucfirst(implode(', ', $reasons)), false, $sharedIsOwn ? 0.0 : $shared);
    }
}
