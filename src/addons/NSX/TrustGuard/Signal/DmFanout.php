<?php
/**
 * Signal: new conversations started with many different people.
 *
 * Counts distinct recipients of conversations this user started inside the
 * window (the current one included). Only the sender is ever scored;
 * receiving messages never changes anyone's score.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class DmFanout implements SignalInterface
{
    public function id()
    {
        return 'dm_fanout';
    }

    public function label()
    {
        return 'Messages to many recipients';
    }

    public function group()
    {
        return self::GROUP_BEHAVIOUR;
    }

    public function evaluate(Context $context)
    {
        $s = $context->settings;
        $minimum = $s->int('dmFanoutMinRecipients');
        if (!$context->isConversation || $context->dmRecipients < $minimum) {
            return null;
        }

        $points = $s->float('dmFanoutPoints') + ($context->dmRecipients - $minimum) * $s->float('dmFanoutExtraPoints');
        $points = min($points, $s->float('dmFanoutCap'));
        if ($points <= 0) {
            return null;
        }
        return new Hit($points, sprintf(
            'Conversations with %d people within %dh',
            $context->dmRecipients,
            $s->int('dmFanoutWindowHours')
        ));
    }
}
