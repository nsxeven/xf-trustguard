<?php
/**
 * Signal: password or email changed shortly before posting links.
 *
 * Attackers who take over an account often change the password or email
 * to keep it. Only counted on items with a link or a DM fan-out, so an
 * owner who just recovered their account can still message staff. Both are
 * read from XenForo's own records (see Core\AccountFacts).
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

class CredentialChange implements SignalInterface
{
    public function id()
    {
        return 'credential_change';
    }

    public function label()
    {
        return 'Recent password or email change';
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

        $passwordWindow = $s->int('passwordChangeHours') * 3600;
        if ($context->passwordChangedAt > 0 && $context->now - $context->passwordChangedAt <= $passwordWindow) {
            $points += $s->float('passwordChangePoints');
            $reasons[] = 'password changed';
        }

        $emailWindow = $s->int('emailChangeDays') * 86400;
        if ($context->emailChangedAt > 0 && $context->now - $context->emailChangedAt <= $emailWindow) {
            $points += $s->float('emailChangePoints');
            $reasons[] = 'email changed';
        }

        return $points > 0 ? new Hit($points, ucfirst(implode(', ', $reasons)) . ' recently') : null;
    }
}
