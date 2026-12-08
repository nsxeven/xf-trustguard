<?php
/**
 * Admin domain lists: allow, deny, shorteners, suspicious TLDs, file types,
 * protected brands.
 *
 * Built once per check from Settings and shared by the link signals.
 * Host lists match the exact host; a leading "www." is ignored on both
 * sides. An entry written as "*.example.com" also covers every subdomain
 * of example.com. Registrable domains are not guessed here, so an entry
 * never reaches further than the admin wrote it.
 *
 * The allow list only gives a small score credit (Signal\UnlistedDomain)
 * and a reduced repeat weight. It never turns off the file, disguise,
 * suspicious-TLD or look-alike checks.
 */

namespace NSX\TrustGuard\Core;

class DomainLists
{
    const WILDCARD = '*.';

    private $allow;
    private $deny;
    private $shorteners;
    private $tlds;
    private $executables;
    private $archives;
    private $brands;

    public function __construct(Settings $settings)
    {
        $this->allow = $settings->lineSet('allowDomains');
        $this->deny = $settings->lineSet('denyDomains');
        $this->shorteners = $settings->lineSet('shortenerDomains');
        $this->tlds = $settings->lineSet('suspiciousTlds');
        $this->executables = $settings->lineSet('executableExtensions');
        $this->archives = $settings->lineSet('archiveExtensions');
        $this->brands = $settings->lineSet('protectedBrands');
    }

    public function isAllowed(Link $link)
    {
        return self::matches($this->allow, $link->host);
    }

    public function isDenied(Link $link)
    {
        return self::matches($this->deny, $link->host);
    }

    public function isShortener(Link $link)
    {
        return self::matches($this->shorteners, $link->host);
    }

    public function hasSuspiciousTld(Link $link)
    {
        return !$link->isRawIp && isset($this->tlds[HostInspector::tld($link->host)]);
    }

    public function isExecutable(Link $link)
    {
        return $link->extension !== '' && isset($this->executables[$link->extension]);
    }

    public function isArchive(Link $link)
    {
        return $link->extension !== '' && isset($this->archives[$link->extension]);
    }

    /**
     * @return string[]
     */
    public function brands()
    {
        return array_keys($this->brands);
    }

    /**
     * Exact host (ignoring "www."), or a "*.parent" entry for the host or
     * one of its parent domains.
     *
     * @param array  $set  Entry => true, from Settings::lineSet().
     * @param string $host ASCII host.
     */
    public static function matches(array $set, $host)
    {
        if (!$set || $host === '') {
            return false;
        }
        $host = self::stripWww($host);
        if (isset($set[$host])) {
            return true;
        }
        $labels = explode('.', $host);
        while (count($labels) >= 2) {
            if (isset($set[self::WILDCARD . implode('.', $labels)])) {
                return true;
            }
            array_shift($labels);
        }
        return false;
    }

    public static function stripWww($host)
    {
        return strpos($host, 'www.') === 0 ? substr($host, 4) : $host;
    }
}
