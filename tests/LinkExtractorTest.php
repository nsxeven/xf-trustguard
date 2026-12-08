<?php

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\HostInspector;
use NSX\TrustGuard\Core\LinkExtractor;
use PHPUnit\Framework\TestCase;

class LinkExtractorTest extends TestCase
{
    private function extract($message)
    {
        return (new LinkExtractor(['f95zone.to']))->extract($message);
    }

    private function onlyLink($message)
    {
        $links = array_values($this->extract($message)->links);
        $this->assertCount(1, $links);
        return $links[0];
    }

    public function testNormalisesUrlForRepeatDetection()
    {
        $link = $this->onlyLink('Get it: https://WWW.Example.com/Files/Game/?utm_source=x&id=5&fbclid=abc#top');
        $this->assertSame('example.com/Files/Game?id=5', $link->url);
        $this->assertSame('www.example.com', $link->host);
        $this->assertSame('example.com', $link->domain);
    }

    public function testJunkQueryParametersDoNotMakeUrlsUnique()
    {
        $a = $this->onlyLink('https://evil.top/dl?ref=1&x=abc');
        $b = $this->onlyLink('https://evil.top/dl?ref=2&x=def');
        $this->assertSame($a->url, $b->url);
    }

    public function testMegaKeepsFragment()
    {
        $link = $this->onlyLink('https://mega.nz/file/AbC#KeyPart');
        $this->assertSame('mega.nz/file/AbC#KeyPart', $link->url);
    }

    public function testQuotedLinksAreIgnored()
    {
        $message = "Don't click this:\n[QUOTE=\"spammer, post: 12, member: 9\"]Free patch https://evil.top/x.zip "
            . "[QUOTE]nested https://other.top/y[/QUOTE][/QUOTE]\nReported to staff.";
        $result = $this->extract($message);
        $this->assertSame(0, $result->linkCount);
    }

    public function testOwnDomainIsNotExternal()
    {
        $this->assertSame(0, $this->extract('See https://f95zone.to/threads/123 and https://attachments.f95zone.to/a.png')->linkCount);
    }

    public function testDefangedLinkIsRestoredAndCounted()
    {
        $result = $this->extract("hxxps://ev\u{200B}il[.]to/dl");
        $link = array_values($result->links)[0];
        $this->assertSame('evil.to', $link->host);
        $this->assertTrue($link->hasInvisible);
        $this->assertSame(2, $result->obfuscationMarkers);
        $this->assertSame(1, $result->invisibleCount);
    }

    public function testUserinfoTrickPointsAtRealHost()
    {
        $link = $this->onlyLink('https://mega.nz@evil.top/file');
        $this->assertSame('evil.top', $link->domain);
        $this->assertTrue($link->isObfuscated);
    }

    public function testAnchorMismatchUsesRealTarget()
    {
        $result = $this->extract('[URL=https://evil.tld/get]https://mega.nz/file/abc[/URL]');
        $links = array_values($result->links);
        $this->assertCount(1, $links);
        $this->assertSame('evil.tld', $links[0]->domain);
        $this->assertTrue($links[0]->anchorMismatch);
    }

    public function testPlainAnchorTextIsNotAMismatch()
    {
        $link = $this->onlyLink('[URL="https://evil.top/get"]Download here[/URL]');
        $this->assertFalse($link->anchorMismatch);
    }

    public function testRawIpForms()
    {
        $this->assertTrue($this->onlyLink('http://3232235777/x.exe')->isRawIp);
        $this->assertTrue($this->onlyLink('http://0x7f000001/')->isRawIp);
        $this->assertTrue($this->onlyLink('http://192.168.0.1/a')->isRawIp);
        $this->assertFalse($this->onlyLink('https://example.com/a')->isRawIp);
    }

    public function testExtensionAndPunycode()
    {
        $link = $this->onlyLink('https://xn--f95zne-5ve.to/patch.ZIP');
        $this->assertSame('zip', $link->extension);
        $this->assertTrue($link->isPunycode);
        $this->assertTrue($this->onlyLink("https://f95z\u{043E}ne.to/login")->isPunycode);
    }

    public function testFullWidthHostIsFolded()
    {
        $this->assertSame('evil.top', $this->onlyLink("https://\u{FF45}vil.top/a")->host);
    }

    public function testImagesAreNotLinks()
    {
        $this->assertSame(0, $this->extract('[IMG]https://i.imgur.com/abc.png[/IMG] nice')->linkCount);
    }

    public function testTextMeasurements()
    {
        $result = $this->extract('https://evil.top/a');
        $this->assertSame(0, $result->wordCount);
        $result = $this->extract('Here is the new build for everyone, enjoy https://evil.top/a');
        $this->assertSame(8, $result->wordCount);
    }

    public function testHugePostIsCappedAndFast()
    {
        $message = str_repeat("\u{200B}", 2000);
        for ($i = 0; $i < 5000; $i++) {
            $message .= " https://spam$i.top/file$i.exe";
        }
        $started = microtime(true);
        $result = $this->extract($message);
        $elapsed = (microtime(true) - $started) * 1000;

        $this->assertTrue($result->truncated);
        $this->assertSame(LinkExtractor::MAX_LINKS, count($result->links));
        $this->assertGreaterThanOrEqual(LinkExtractor::MAX_LINKS, $result->linkCount);
        $this->assertLessThan(250, $elapsed, "Extraction took {$elapsed}ms");
    }

    public function testInvalidUtf8DoesNotBreakExtraction()
    {
        $result = $this->extract("bad \xC3\x28 bytes https://evil.top/a");
        $this->assertSame(1, $result->linkCount);
    }

    public function testRegistrableDomain()
    {
        $this->assertSame('evil.co.uk', HostInspector::registrableDomain('files.evil.co.uk'));
        $this->assertSame('bad.pages.dev', HostInspector::registrableDomain('x.bad.pages.dev'));
        $this->assertSame('example.com', HostInspector::registrableDomain('a.b.example.com'));
    }
}
