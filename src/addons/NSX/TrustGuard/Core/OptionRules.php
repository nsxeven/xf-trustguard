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
     * The Watch, Report and Very high lines must rise and stay within 1-100.
     *
     * @param int[] $lines [watch, report, very high]
     */
    public static function lineOrder(array $lines)
    {
        $names = ['Watch', 'Report', 'Very high'];
        $previous = 0;
        foreach (array_values($lines) as $i => $line) {
            if ((int) $line < 1 || (int) $line > 100) {
                return sprintf('The %s line must be between 1 and 100.', $names[$i]);
            }
            if ((int) $line <= $previous) {
                return sprintf('The %s line must be higher than the %s line.', $names[$i], $names[$i - 1]);
            }
            $previous = (int) $line;
        }
        return null;
    }

    /**
     * Check strengths: keeps known check IDs with off, low, medium or high.
     *
     * @param mixed    $value   Submitted array of check ID => strength.
     * @param string[] $checkIds Checks shown in this option.
     */
    public static function checkStrengths($value, array $checkIds)
    {
        $clean = [];
        foreach ($checkIds as $id) {
            $strength = is_array($value) && isset($value[$id]) ? (string) $value[$id] : 'medium';
            $clean[$id] = isset(Settings::STRENGTHS[$strength]) ? $strength : 'medium';
        }
        return $clean;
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
            ? 'Reports are on but no reporter account is set, so nothing is reported. Enter one under Reports, or switch the mode to Shadow.'
            : null;
    }

    /**
     * The reporter account must exist, be active, not be banned and be
     * allowed to report content. Checked when the option is saved, on the
     * review page and before each report (Data\ReporterAccount).
     *
     * @param string     $username
     * @param array|null $account  Null when no member has that name, else
     *                             user_state, is_banned and can_report (null
     *                             when XenForo could not tell).
     */
    public static function reporterAccount($username, $account)
    {
        $name = trim((string) $username);
        if ($account === null) {
            return sprintf('No member is called "%s". Reports are only logged until the reporter account is fixed.', $name);
        }
        if (!empty($account['is_banned'])) {
            return sprintf('The reporter account "%s" is banned, so it cannot file reports. Reports are only logged until you lift the ban or choose another account.', $name);
        }
        $state = isset($account['user_state']) ? (string) $account['user_state'] : '';
        if ($state !== 'valid') {
            return sprintf('The reporter account "%s" is not active (state: %s), so it cannot file reports. Reports are only logged until the account is valid again or you choose another one.', $name, $state === '' ? 'unknown' : $state);
        }
        if (isset($account['can_report']) && $account['can_report'] === false) {
            return sprintf('The reporter account "%s" does not have permission to report content. Reports are only logged until you allow it to report or choose another account.', $name);
        }
        return null;
    }

    /**
     * A "from level" value: 0 (off), 1 Watch, 2 Report or 3 Very high.
     */
    public static function fromTier($value)
    {
        return ((int) $value < 0 || (int) $value > 3) ? 'Choose Off, Watch, Report or Very high.' : null;
    }
}
