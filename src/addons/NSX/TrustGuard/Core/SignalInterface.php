<?php
/**
 * Contract for one risk signal.
 *
 * Each signal is one small class in Signal/ and is listed in
 * Signal\Registry. The scorer calls evaluate() for every submitted item that
 * carries external links (and for every new conversation).
 */

namespace NSX\TrustGuard\Core;

interface SignalInterface
{
    /** Points from links themselves. Allow-list credit can cancel these. */
    const GROUP_CONTENT = 'content';

    /** Points from posting patterns. Reduced for trusted groups and own threads. */
    const GROUP_BEHAVIOUR = 'behaviour';

    /** Points from the account's state. Never reduced by trusted-group status. */
    const GROUP_ACCOUNT = 'account';

    /**
     * Short stable code stored in the log, e.g. "repeated_url".
     */
    public function id();

    /**
     * Plain label for the review page.
     */
    public function label();

    /**
     * One of the GROUP_* constants.
     */
    public function group();

    /**
     * @return Hit|null Null when the signal does not fire.
     */
    public function evaluate(Context $context);
}
