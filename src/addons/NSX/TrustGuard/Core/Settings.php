<?php
/**
 * TrustGuard settings.
 *
 * Every weight, threshold, window and list the scorer reads lives here, with
 * the Normal preset values as defaults. The Heightened preset is applied on
 * top of whatever the admin saved (see applyHeightened()).
 *
 * Built from XenForo options by Data\SettingsLoader; tests build it straight
 * from an array. Option IDs in XenForo are 'nsxTg' + ucfirst(key).
 */

namespace NSX\TrustGuard\Core;

class Settings
{
    const MODE_OFF = 'off';
    const MODE_SHADOW = 'shadow';
    const MODE_ENFORCE = 'enforce';

    const PRESET_NORMAL = 'normal';
    const PRESET_HEIGHTENED = 'heightened';

    const DEFAULTS = [
        // General
        'mode' => 'shadow',
        'preset' => 'normal',
        'heightenedExpiryHours' => 72,
        'logStaff' => 0,
        'exemptGroupIds' => [],
        'trustedGroupIds' => [],
        'trustedMultiplier' => 0.3,
        'heightenedTrustedMultiplier' => 0.5,
        'ownThreadMultiplier' => 0.2,
        'nodeMultipliers' => '',

        // Thresholds and score memory
        'tier1' => 25,
        'tier2' => 45,
        'tier3' => 65,
        'tier4' => 85,
        'heightenedTier1' => 18,
        'heightenedTier2' => 35,
        'heightenedTier3' => 50,
        'heightenedTier4' => 70,
        'heightenedWeightFactor' => 1.5,
        'halfLifeHours' => 24,
        'heightenedHalfLifeHours' => 72,
        'userScoreShare' => 0.5,
        'crossAccountCap' => 8,

        // Flags and actions: "from tier" options, 0 = off
        'reportFromTier' => 2,
        'reporterUsername' => '',
        'reportsPerHour' => 20,
        'reportCooldownHours' => 24,
        'highConfidenceTier' => 3,
        'alertFromTier' => 0,
        'alertEmail' => '',
        'alertCooldownHours' => 6,
        'moderateFromTier' => 0,
        'holdLinksFromTier' => 0,
        'holdLinksHours' => 24,
        'rateLimitFromTier' => 0,
        'rateLimitHours' => 24,
        'rateLimitMinutes' => 10,
        'refuseDmFromTier' => 0,
        'containFromTier' => 0,
        'quarantineGroupId' => 0,
        'dampenerDays' => 7,
        'dampenerMultiplier' => 0.5,

        // Retention
        'logRetentionDays' => 90,
        'historyRetentionDays' => 90,
        'logMinScore' => 10,

        // Lists (one entry per line)
        'allowDomains' => "mega.nz\nmega.io\npixeldrain.com\ngofile.io\nmediafire.com\nworkupload.com\n*.itch.io\n*.patreon.com\nsubscribestar.adult\nsubscribestar.com\n*.steampowered.com\n*.steamcommunity.com\ngithub.com\ndiscord.com\ndiscord.gg\ndiscordapp.com\n*.youtube.com\nyoutu.be",
        'denyDomains' => '',
        'shortenerDomains' => "bit.ly\nt.ly\ncutt.ly\nis.gd\ntinyurl.com\nshorturl.at\nrb.gy\ngoo.gl\now.ly\nt.co\nrebrand.ly\nadf.ly\nouo.io\nshrinkme.io\nlinkvertise.com",
        'suspiciousTlds' => "zip\nmov\ntop\nxyz\nclick\ncfd\nsbs\nrest\nlol\nicu",
        'executableExtensions' => "exe\nscr\nmsi\nbat\ncmd\nps1\nvbs\njs\njar\nlnk\napk\ndll\niso\nimg",
        'archiveExtensions' => "zip\nrar\n7z",
        'protectedBrands' => "f95zone\npatreon\nsubscribestar\ndiscord\nsteam\nmega\npixeldrain\ngofile",

        // Signal: same link repeated by one user
        'repeatUrlPoints' => 8,
        'repeatUrlExtraPoints' => 4,
        'repeatUrlCap' => 24,
        'repeatUrlMinCount' => 3,
        'repeatUrlWindowHours' => 24,
        'sharedUrlPoints' => 12,
        'sharedUrlMinUsers' => 3,
        'allowRepeatFactor' => 0.5,

        // Signal: one domain spread across threads
        'domainSpreadPoints' => 10,
        'domainSpreadMinThreads' => 3,
        'domainSpreadWindowHours' => 24,

        // Signal: near-duplicate text
        'nearDuplicatePoints' => 8,
        'nearDuplicateExtraPoints' => 4,
        'nearDuplicateCap' => 20,
        'nearDuplicateDistance' => 3,
        'nearDuplicateWindowHours' => 24,

        // Signal: same post layout repeated
        'structurePoints' => 12,
        'structureUserMinCount' => 3,
        'structureGlobalMinUsers' => 3,
        'structureWindowHours' => 24,

        // Signal: link count and link-only posts
        'linkCountPoints' => 3,
        'linkCountMaxDomains' => 4,
        'linkCountCap' => 12,
        'linkOnlyPoints' => 5,

        // Signal: domains new to this user
        'newDomainPoints' => 3,
        'newDomainCap' => 9,
        'firstLinkPoints' => 8,

        // Signal: risky host
        'shortenerPoints' => 10,
        'rawIpPoints' => 15,
        'punycodePoints' => 12,
        'suspiciousTldPoints' => 5,
        'riskyHostCap' => 30,

        // Signal: risky file type
        'executablePoints' => 12,
        'archivePoints' => 6,
        'riskyFileCap' => 18,

        // Signal: obfuscated links
        'obfuscatedPoints' => 12,
        'invisibleCharPoints' => 5,
        'anchorMismatchPoints' => 15,
        'obfuscationCap' => 20,

        // Signal: lookalike of a protected brand
        'lookalikePoints' => 25,

        // Signal: deny list and allow list
        'denyDomainPoints' => 40,
        'unlistedDomainPoints' => 4,
        'unlistedDomainCap' => 12,
        'allowCreditPoints' => 5,
        'allowCreditCap' => 10,

        // Signal: account age and message count
        'newAccount7dPoints' => 15,
        'newAccount30dPoints' => 8,
        'newAccount90dPoints' => 3,
        'lowMessage5Points' => 10,
        'lowMessage20Points' => 4,

        // Signal: dormant account returns and posts links
        'dormantDays' => 180,
        'dormantPoints' => 12,
        'longDormantDays' => 365,
        'longDormantPoints' => 18,

        // Signal: recent password or email change
        'passwordChangePoints' => 10,
        'passwordChangeHours' => 72,
        'emailChangePoints' => 12,
        'emailChangeDays' => 7,

        // Signal: new network or country
        'newNetworkPoints' => 6,
        'newNetworkHistoryDays' => 90,
        'newCountryPoints' => 10,
        'countryHeader' => '',

        // Signal: direct message fan-out
        'dmFanoutPoints' => 10,
        'dmFanoutExtraPoints' => 2,
        'dmFanoutCap' => 30,
        'dmFanoutMinRecipients' => 5,
        'dmFanoutWindowHours' => 1,

        // Signal: edit adds a link
        'editLinkPoints' => 8,
        'editLinkOldPostDays' => 30,
        'editLinkCap' => 16,
    ];

    /** Point and cap keys the heightened factor leaves alone. */
    const FIXED_POINT_KEYS = ['allowCreditPoints', 'allowCreditCap', 'denyDomainPoints', 'crossAccountCap'];

    /** List options read as host names (converted to ASCII, invalid lines skipped). */
    const DOMAIN_LISTS = ['allowDomains', 'denyDomains', 'shortenerDomains'];

    /** Upper limit on entries read from one list option. */
    const MAX_LIST_ENTRIES = 2000;

    /** Retention options are kept within 1 .. this many days, however they were saved. */
    const MAX_RETENTION_DAYS = 365;

    /** Repeat counts lowered by one in heightened mode (never below 2). */
    const COUNT_KEYS = [
        'repeatUrlMinCount',
        'sharedUrlMinUsers',
        'domainSpreadMinThreads',
        'structureUserMinCount',
        'structureGlobalMinUsers',
        'dmFanoutMinRecipients',
        'linkCountMaxDomains',
    ];

    private $values;
    private $listCache = [];

    /**
     * @param array $values Saved values keyed as in DEFAULTS; unknown keys are ignored.
     */
    public function __construct(array $values = [])
    {
        $this->values = array_merge(self::DEFAULTS, array_intersect_key($values, self::DEFAULTS));

        if ($this->values['preset'] === self::PRESET_HEIGHTENED) {
            $this->applyHeightened();
        }
        $this->orderTiers();
        foreach (['logRetentionDays', 'historyRetentionDays'] as $key) {
            $this->values[$key] = max(1, min(self::MAX_RETENTION_DAYS, (int) $this->values[$key]));
        }
    }

    public function isHeightened()
    {
        return $this->values['preset'] === self::PRESET_HEIGHTENED;
    }

    public function mode()
    {
        $mode = (string) $this->values['mode'];
        return in_array($mode, [self::MODE_OFF, self::MODE_SHADOW, self::MODE_ENFORCE], true)
            ? $mode
            : self::MODE_SHADOW;
    }

    public function int($key)
    {
        return (int) $this->raw($key);
    }

    public function float($key)
    {
        return (float) $this->raw($key);
    }

    public function string($key)
    {
        return trim((string) $this->raw($key));
    }

    /**
     * A newline-separated option as a lowercase set (value => true). Domain
     * lists are converted to ASCII so Unicode entries match "xn--" hosts;
     * a leading "www." is dropped and a leading "*." is kept as the
     * subdomain wildcard (see DomainLists::matches()).
     */
    public function lineSet($key)
    {
        if (isset($this->listCache[$key])) {
            return $this->listCache[$key];
        }
        $isDomainList = in_array($key, self::DOMAIN_LISTS, true);
        $set = [];
        foreach (self::splitLines((string) $this->raw($key)) as $line) {
            if ($isDomainList) {
                $line = self::domainEntry($line);
                if ($line === null) {
                    continue;
                }
            }
            $set[$line] = true;
            if (count($set) >= self::MAX_LIST_ENTRIES) {
                break;
            }
        }
        return $this->listCache[$key] = $set;
    }

    /**
     * One domain-list line in matching form, or null when it is not a host
     * name: "*.Bücher.example" gives "*.xn--bcher-kva.example".
     */
    public static function domainEntry($line)
    {
        $wildcard = strpos($line, DomainLists::WILDCARD) === 0;
        $host = HostInspector::toAscii($wildcard ? substr($line, 2) : $line);
        if (!HostInspector::isValidHostName($host)) {
            return null;
        }
        return ($wildcard ? DomainLists::WILDCARD : '') . DomainLists::stripWww($host);
    }

    /**
     * Lowercase, trimmed, non-empty lines of a list option, at most 253 bytes each.
     *
     * @return string[]
     */
    public static function splitLines($text)
    {
        $lines = [];
        foreach (preg_split('/[\r\n]+/', Text::lower($text)) as $line) {
            $line = trim($line, " \t.");
            if ($line !== '' && strlen($line) <= HostInspector::MAX_HOST) {
                $lines[] = $line;
            }
        }
        return $lines;
    }

    /**
     * A user group option (array from the group picker, or a comma-separated
     * string) as a list of positive integers.
     */
    public function idList($key)
    {
        $raw = $this->raw($key);
        $parts = is_array($raw) ? $raw : preg_split('/[\s,]+/', (string) $raw);
        $ids = [];
        foreach ($parts as $part) {
            $part = (string) $part;
            if (ctype_digit($part) && (int) $part > 0) {
                $ids[] = (int) $part;
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Containment only runs with a quarantine group set; without one it
     * could do no more than clear "remember me" logins.
     */
    public function containmentReady()
    {
        return $this->int('containFromTier') > 0 && $this->int('quarantineGroupId') > 0;
    }

    /**
     * Per-forum multiplier from lines like "12=0.7". Defaults to 1.0.
     */
    public function nodeMultiplier($nodeId)
    {
        foreach (preg_split('/[\r\n]+/', (string) $this->raw('nodeMultipliers')) as $line) {
            $parts = explode('=', $line, 2);
            if (count($parts) === 2 && (int) trim($parts[0]) === (int) $nodeId && $nodeId) {
                return max(0.0, min(5.0, (float) trim($parts[1])));
            }
        }
        return 1.0;
    }

    public function trustedMultiplier()
    {
        return $this->isHeightened()
            ? $this->float('heightenedTrustedMultiplier')
            : $this->float('trustedMultiplier');
    }

    // Normalisation

    /**
     * Keep tiers strictly increasing even if an admin saved them out of order.
     */
    private function orderTiers()
    {
        $this->values['tier1'] = max(1, (int) $this->values['tier1']);
        for ($i = 2; $i <= 4; $i++) {
            $this->values['tier' . $i] = max((int) $this->values['tier' . $i], (int) $this->values['tier' . ($i - 1)] + 1);
        }
    }

    // Heightened preset

    private function applyHeightened()
    {
        $v = &$this->values;
        $factor = max(1.0, (float) $v['heightenedWeightFactor']);

        foreach ($v as $key => $value) {
            $isPointKey = substr($key, -6) === 'Points' || substr($key, -3) === 'Cap';
            if ($isPointKey && !in_array($key, self::FIXED_POINT_KEYS, true)) {
                $v[$key] = round($value * $factor, 1);
            }
        }
        foreach (self::COUNT_KEYS as $key) {
            $v[$key] = max(2, (int) $v[$key] - 1);
        }

        for ($i = 1; $i <= 4; $i++) {
            $v['tier' . $i] = $v['heightenedTier' . $i];
        }
        $v['halfLifeHours'] = $v['heightenedHalfLifeHours'];
        $v['nearDuplicateDistance'] = (int) $v['nearDuplicateDistance'] + 1;
        $v['allowCreditPoints'] = max(0, (int) round($v['allowCreditPoints'] * 0.6));
    }

    private function raw($key)
    {
        if (!array_key_exists($key, $this->values)) {
            throw new \InvalidArgumentException("Unknown TrustGuard setting: $key");
        }
        return $this->values[$key];
    }
}
