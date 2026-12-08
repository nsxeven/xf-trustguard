<?php
/**
 * The list of active signals.
 *
 * To add a signal: create one class in this folder implementing
 * Core\SignalInterface, add one line below, and add its options in
 * Core\Settings::DEFAULTS and tools/options_spec.py. To remove one, delete the
 * line (or switch it Off in the ACP check lists).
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

    /** Not in the On/Off lists: the deny list is switched by its own list option. */
    const ALWAYS_ON = ['deny_list'];

    /**
     * Signal id => label for one group, for the check strength options.
     *
     * @param string $group SignalInterface::GROUP_* value.
     */
    public static function checks($group)
    {
        $checks = [];
        foreach (self::all() as $signal) {
            if ($signal->group() === $group && !in_array($signal->id(), self::ALWAYS_ON, true)) {
                $checks[$signal->id()] = $signal->label();
            }
        }
        return $checks;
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
