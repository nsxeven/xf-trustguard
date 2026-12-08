<?php
/**
 * The list of active signals.
 *
 * To add a signal: create one class in this folder implementing
 * Core\SignalInterface, add one line below, and add its options in
 * Core\Settings::DEFAULTS and tools/options_spec.py. To remove one, delete the
 * line (or set its points option to 0 in the ACP).
 */

namespace NSX\TrustGuard\Signal;

use NSX\TrustGuard\Core\SignalInterface;

class Registry
{
    /**
     * @return SignalInterface[]
     */
    public static function all()
    {
        return [
            // Links themselves
            new DenyListDomain(),
            new UnlistedDomain(),
            new RiskyHost(),
            new RiskyFile(),
            new ObfuscatedLink(),
            new LookalikeDomain(),
            new LinkDensity(),

            // Posting behaviour
            new RepeatedUrl(),
            new DomainSpread(),
            new NearDuplicate(),
            new StructureRepeat(),
            new NewDomain(),
            new EditAddsLink(),
            new DmFanout(),

            // Account state
            new AccountAge(),
            new DormantBurst(),
            new CredentialChange(),
            new NewNetwork(),
        ];
    }

    /**
     * Signal id => label, for the review page.
     */
    public static function labels()
    {
        $labels = [];
        foreach (self::all() as $signal) {
            $labels[$signal->id()] = $signal->label();
        }
        return $labels;
    }
}
