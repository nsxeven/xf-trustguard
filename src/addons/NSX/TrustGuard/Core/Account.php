<?php
/**
 * Facts about the posting account, gathered before scoring.
 *
 * Filled by Service\Checker from the XenForo user, session and logs; tests
 * fill it by hand. Plain data, no XenForo types.
 */

namespace NSX\TrustGuard\Core;

class Account
{
    public $userId = 0;
    public $registerDate = 0;
    public $messageCount = 0;

    /** @var int Last activity before the current visit; 0 = unknown. */
    public $previousActivity = 0;

    public $passwordChangedAt = 0;
    public $emailChangedAt = 0;

    /** @var bool|null See Context::$isNewNetwork. */
    public $isNewNetwork;

    /** @var string|null Two-letter country from a trusted proxy header, if configured. */
    public $countryCode;

    /** @var bool Member of a trusted group (uploaders, developers, translators). */
    public $isTrusted = false;

    /** @var bool Staff or an exempt group: scored for the log at most, never actioned. */
    public $isExempt = false;
}
