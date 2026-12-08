<?php
/**
 * Admin domain lists: allow, deny, shorteners, suspicious TLDs, file types,
 * protected brands.
 *
 * Built once per check from Settings and shared by the link signals. A list
 * entry matches the exact host or the registrable domain, so "mega.nz" on the
 * allow list also covers "www.mega.nz".
 */

namespace NSX\TrustGuard\Core;

class DomainLists
{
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
        return isset($this->allow[$link->host]) || isset($this->allow[$link->domain]);
    }

    public function isDenied(Link $link)
    {
        return isset($this->deny[$link->host]) || isset($this->deny[$link->domain]);
    }

    public function isShortener(Link $link)
    {
        return isset($this->shorteners[$link->host]) || isset($this->shorteners[$link->domain]);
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
}
