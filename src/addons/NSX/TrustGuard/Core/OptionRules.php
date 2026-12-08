<?php
/**
 * Save-time checks for TrustGuard options.
 *
 * Pure logic called by Option\Validator (the XenForo validation callbacks).
 * Each method returns an error message, or null when the value is fine, and
 * may tidy the value it is given.
 */

namespace NSX\TrustGuard\Core;

class OptionRules
{
    const MAX_LIST_LINES = 500;

    /**
     * Domain list: one host per line, at most MAX_LIST_LINES lines, each an
     * exact host or "*.host" for the host and its subdomains. Lines are
     * lowercased, trimmed and de-duplicated; invalid hosts are rejected.
     */
    public static function domainList(&$value)
    {
        $lines = array_values(array_unique(Settings::splitLines((string) $value)));
        if (count($lines) > self::MAX_LIST_LINES) {
            return sprintf('At most %d entries are allowed.', self::MAX_LIST_LINES);
        }
        foreach ($lines as $line) {
            if (Settings::domainEntry($line) === null) {
                return sprintf('"%s" is not a valid domain name. Use example.com, or *.example.com to include subdomains.', $line);
            }
        }
        $value = implode("\n", $lines);
        return null;
    }

    /**
     * Word list (TLDs, file extensions, brand names): letters and digits only.
     */
    public static function wordList(&$value)
    {
        $lines = array_values(array_unique(Settings::splitLines((string) $value)));
        if (count($lines) > self::MAX_LIST_LINES) {
            return sprintf('At most %d entries are allowed.', self::MAX_LIST_LINES);
        }
        foreach ($lines as $line) {
            if (!preg_match('/^[\p{L}\p{N}]{1,63}$/u', $line)) {
                return sprintf('"%s" should be a single word without dots or spaces.', $line);
            }
        }
        $value = implode("\n", $lines);
        return null;
    }

    /**
     * Forum multipliers: lines of "node ID=multiplier".
     */
    public static function nodeMultipliers(&$value)
    {
        $lines = Settings::splitLines((string) $value);
        if (count($lines) > self::MAX_LIST_LINES) {
            return sprintf('At most %d entries are allowed.', self::MAX_LIST_LINES);
        }
        foreach ($lines as $line) {
            if (!preg_match('/^\d+\s*=\s*\d+(\.\d+)?$/', $line)) {
                return sprintf('"%s" should look like 12=0.7.', $line);
            }
        }
        $value = implode("\n", $lines);
        return null;
    }

    /**
     * Tier thresholds must rise from tier 1 to tier 4.
     *
     * @param int[] $tiers tier number => points
     */
    public static function tierOrder(array $tiers)
    {
        ksort($tiers);
        $previous = 0;
        foreach ($tiers as $number => $points) {
            if ((int) $points <= $previous) {
                return sprintf('Tier %d must be higher than tier %d.', $number, $number - 1);
            }
            $previous = (int) $points;
        }
        return null;
    }

    /**
     * Containment needs a quarantine group.
     */
    public static function containment($fromTier, $groupId)
    {
        return ((int) $fromTier > 0 && (int) $groupId <= 0)
            ? 'Choose a quarantine user group (under Advanced) before turning on logout and quarantine.'
            : null;
    }

    /**
     * Reports need a reporter account. Not a save-time error (the default
     * has reports on and no account yet); the review page shows it instead.
     */
    public static function reporter($fromTier, $username)
    {
        return ((int) $fromTier > 0 && trim((string) $username) === '')
            ? 'Reports are on but no reporter account is set, so nothing is reported. Enter one under Flags & actions, or set "File a report from" to Off.'
            : null;
    }

    /**
     * A "from tier" value: 0 (off) to 4.
     */
    public static function fromTier($value)
    {
        return ((int) $value < 0 || (int) $value > 4) ? 'Choose Off or a tier from 1 to 4.' : null;
    }
}
