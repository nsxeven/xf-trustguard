<?php

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\CounterWindow;
use NSX\TrustGuard\Core\Fingerprint;
use NSX\TrustGuard\Core\IpPrefix;
use NSX\TrustGuard\Core\StateRing;
use PHPUnit\Framework\TestCase;

class FingerprintTest extends TestCase
{
    private function hash($text)
    {
        return Fingerprint::simhash(Fingerprint::normalise($text));
    }

    public function testNormaliseFoldsCaseDigitsLinksAndMarkup()
    {
        $this->assertSame(
            'new version 0 0 is out get it zlink enjoy',
            Fingerprint::normalise("[B]NEW version 1.25 is out![/B]\nGet it: https://evil.top/x\u{200B} ...Enjoy")
        );
    }

    public function testOneWordChangeIsCloserThanUnrelatedText()
    {
        $a = $this->hash('Hey everyone, the new version of the game is out now, get it here https://a.top/1 enjoy the update');
        $b = $this->hash('Hey everyone, the new version of the game is out now, grab it here https://b.top/2 enjoy the update');
        $c = $this->hash('Does anyone know how to fix the black screen on Linux with the latest build of this');
        $this->assertLessThan(Fingerprint::distance($a, $c), Fingerprint::distance($a, $b));
    }

    public function testIdenticalTextAfterNormalisationMatchesExactly()
    {
        $a = $this->hash('Patch 1.2 is live, download from https://x.top/a and enjoy it guys');
        $b = $this->hash('PATCH 3.4 IS LIVE, download from https://y.top/b and enjoy it guys!!');
        $this->assertSame(0, Fingerprint::distance($a, $b));
    }

    public function testUnrelatedTextsAreFar()
    {
        $a = $this->hash('I really enjoyed the second chapter, the writing in the cafe scene was great');
        $b = $this->hash('Does anyone know how to fix the black screen on Linux with the latest build');
        $this->assertGreaterThanOrEqual(12, Fingerprint::distance($a, $b));
    }

    public function testLayoutIgnoresSynonymsButKeepsShape()
    {
        $one = Fingerprint::layout("Hello friends!\nNew mod released today\nhttps://evil.top/a\nEnjoy", ['evil.top']);
        $two = Fingerprint::layout("Hi guys!\nFresh patch dropped now\nhttps://evil.top/b\nHave fun", ['evil.top']);
        $three = Fingerprint::layout("https://evil.top/a\nHello friends!", ['evil.top']);
        $this->assertSame($one, $two);
        $this->assertTrue($one !== $three);
    }

    public function testCounterWindowCountsHitsAndMembers()
    {
        $row = CounterWindow::record(null, 1000, 3600, ['aaaaaaaa']);
        $row = CounterWindow::record($row, 1100, 3600, ['bbbbbbbb']);
        $row = CounterWindow::record($row, 1200, 3600, ['aaaaaaaa']);
        $this->assertSame(3, $row['hits']);
        $this->assertSame(2, CounterWindow::memberCount($row['members']));

        $expired = CounterWindow::record($row, 1000 + 7200, 3600, ['cccccccc']);
        $this->assertSame(1, $expired['hits']);
        $this->assertSame(1, CounterWindow::memberCount($expired['members']));
    }

    public function testCounterWindowKeepsAtMostSixteenMembers()
    {
        $row = null;
        for ($i = 0; $i < 40; $i++) {
            $row = CounterWindow::record($row, 1000, 3600, [str_pad(pack('N', $i), 8, '-')]);
        }
        $this->assertSame(16, CounterWindow::memberCount($row['members']));
    }

    public function testFingerprintRingKeepsRecentEntries()
    {
        $ring = '';
        for ($i = 0; $i < 25; $i++) {
            $ring = StateRing::addFingerprint($ring, 1000 + $i * 3600, str_repeat(chr($i), 8));
        }
        $this->assertSame(20 * 12, strlen($ring));
        $recent = StateRing::recentFingerprints($ring, 1000 + 24 * 3600, 3 * 3600);
        $this->assertCount(4, $recent);
    }

    public function testIpPrefixComparison()
    {
        $history = [inet_pton('203.0.113.7'), inet_pton('2001:db8:aaaa::1')];
        $this->assertFalse(IpPrefix::isNew(inet_pton('203.0.113.99'), $history));
        $this->assertTrue(IpPrefix::isNew(inet_pton('198.51.100.1'), $history));
        $this->assertFalse(IpPrefix::isNew(inet_pton('2001:db8:aaaa:1::5'), $history));
        $this->assertNull(IpPrefix::isNew(inet_pton('198.51.100.1'), []));
    }
}
