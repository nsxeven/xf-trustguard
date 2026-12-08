<?php
/**
 * Signal: young account or few messages.
 *
 * Only the largest matching age step and the largest message-count step are
 * added. Old accounts get nothing here; they get no bonus either, because a
 * taken-over aged account is exactly what TrustGuard is watching for.
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class AccountAge implements SignalInterface
{
    public function id()
    {
        return 'account_age';
    }

    public function label()
    {
        return 'New account or few messages';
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
        $age = $context->accountAgeDays();
        $points = 0.0;
        $reasons = [];

        if ($age < 7) {
            $points += $s->float('newAccount7dPoints');
        } elseif ($age < 30) {
            $points += $s->float('newAccount30dPoints');
        } elseif ($age < 90) {
            $points += $s->float('newAccount90dPoints');
        }
        if ($age < 90) {
            $reasons[] = sprintf('account %d days old', $age);
        }

        if ($context->messageCount < 5) {
            $points += $s->float('lowMessage5Points');
            $reasons[] = sprintf('%d messages', $context->messageCount);
        } elseif ($context->messageCount < 20) {
            $points += $s->float('lowMessage20Points');
            $reasons[] = sprintf('%d messages', $context->messageCount);
        }

        return $points > 0 ? new Hit($points, ucfirst(implode(', ', $reasons))) : null;
    }
}
