<?php
/**
 * Regression tests for review/AUDIT_REPORT.md (TG-AUD-01 to TG-AUD-09).
 * Findings that only touch XenForo calls are covered by VERIFY.md items
 * instead; review/FIXES.md maps each id to its test or item.
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Core\DomainLists;
use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\Hasher;
use NSX\TrustGuard\Core\OptionRules;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\SignalInterface;
use NSX\TrustGuard\Core\StateMerge;
use NSX\TrustGuard\Signal\Registry;
use NSX\TrustGuard\Tests\Support\FixedSignal;
use NSX\TrustGuard\Tests\Support\Forum;
use PHPUnit\Framework\TestCase;

class AuditFindingsTest extends TestCase
{
    // TG-AUD-01: concurrent posts must not overwrite each other's state

    public function testAud01InterleavedPostsBothCount()
    {
        $forum = new Forum(['holdLinksFromTier' => 1]);
        $userId = $forum->hijacked(1, 400);

        // Two requests read the same (empty) state before either one writes.
        $a = $forum->submit($this->draft(5001, 'first wave of links here, grab it now https://evil-a.top/x.zip before it goes'), $userId, false);
        $b = $forum->submit($this->draft(5002, 'completely different words in this second message https://evil-b.top/y.zip enjoy'), $userId, false);
        $this->assertGreaterThan(0, $a->pending['delta']['hold_until'], 'setup: the first item asks for a hold');
        $forum->commit($a, $userId);
        $forum->commit($b, $userId);

        $state = $forum->states[$userId];
        $expected = round(min(150, $a->itemScore * 0.5 + $b->itemScore * 0.5), 1);
        $this->assertEqualsWithDelta($expected, $state['score'], 0.11, 'both items add to the running score');
        $this->assertSame(2, $state['link_items']);
        $this->assertSame(2, strlen($state['fingerprints']) / 12, 'both fingerprints kept');
        $this->assertSame(max($a->pending['delta']['hold_until'], $b->pending['delta']['hold_until']), $state['hold_links_until']);
    }

    public function testAud01LateWriterCannotShortenAHoldOrLowerTheScore()
    {
        $now = 1000000;
        $state = StateMerge::apply([], $this->delta($now, 80, $now + 86400));
        $late = StateMerge::apply($state, $this->delta($now - 5, 0, 0));

        $this->assertSame($now + 86400, $late['hold_links_until']);
        $this->assertGreaterThanOrEqual($state['score'], $late['score']);
        $this->assertSame($now, $late['score_date'], 'an older request does not move the clock back');
    }

    // TG-AUD-02: fail-open; a failing signal is skipped and reported, never escalated

    public function testAud02BrokenSignalIsSkippedAndNothingIsHeldBecauseOfIt()
    {
        $settings = new Settings(['mode' => 'enforce'] + FlagLadderTest::ALL_OPT_INS);
        $signals = array_merge([new FixedSignal('broken', SignalInterface::GROUP_CONTENT, 0, false, true)], Registry::all());
        $engine = new Engine($settings, new Hasher(str_repeat('k', 32)), [], $signals);
        $forum = new Forum();
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_POST;
        $draft->message = 'The update is on the official page https://itch.io/some-game as usual';
        $verdict = $engine->run($engine->prepare($draft), $forum->account($forum->veteranWithLinks(40)), [], function () {
            return [];
        }, Forum::START);

        $this->assertArrayHasKey('broken', $verdict->result->errors);
        $this->assertSame(0, $verdict->tier);
        $this->assertFalse($verdict->shouldModerate());
        $this->assertTrue($verdict->isWorthLogging(10), 'signal errors are logged for the review page');
    }

    // TG-AUD-03: list entries match exact hosts; "*." opts into subdomains

    public function testAud03ListsMatchExactHostsUnlessWildcarded()
    {
        $set = [];
        foreach (['mega.nz', '*.itch.io', 'www.evil.example'] as $line) {
            $set[Settings::domainEntry($line)] = true;
        }
        $this->assertTrue(DomainLists::matches($set, 'mega.nz'));
        $this->assertTrue(DomainLists::matches($set, 'www.mega.nz'), 'www. is ignored');
        $this->assertFalse(DomainLists::matches($set, 'files.mega.nz'), 'no subdomains without *.');
        $this->assertFalse(DomainLists::matches($set, 'mega.nz.evil.com'));
        $this->assertTrue(DomainLists::matches($set, 'itch.io'), '*.itch.io covers itch.io');
        $this->assertTrue(DomainLists::matches($set, 'somedev.itch.io'));
        $this->assertFalse(DomainLists::matches($set, 'notitch.io'));
        $this->assertTrue(DomainLists::matches($set, 'evil.example'), 'www. stripped from entries too');

        $value = "*.Example.com\nmega.nz";
        $this->assertNull(OptionRules::domainList($value));
        $bad = "*.\n";
        $this->assertNotNull(OptionRules::domainList($bad));
        $bad = "ex*mple.com";
        $this->assertNotNull(OptionRules::domainList($bad));
    }

    public function testAud03DenyListNeedsWildcardForSubdomains()
    {
        $forum = new Forum(['denyDomains' => 'evil.example']);
        $this->assertTrue($forum->reply($forum->veteranWithLinks(10), 'see https://evil.example/a')->result->denied);
        $this->assertFalse($forum->reply($forum->veteranWithLinks(11), 'see https://cdn.evil.example/a')->result->denied);

        $forum = new Forum(['denyDomains' => '*.evil.example']);
        $this->assertTrue($forum->reply($forum->veteranWithLinks(12), 'see https://cdn.evil.example/a')->result->denied);
    }

    // TG-AUD-04: the allow list is a credit only

    public function testAud04ArchivesOnAllowListedFileHostsStillScoreButStayBelowReports()
    {
        $hosts = [
            'https://mega.nz/file/AbC123/archive.zip',
            'https://pixeldrain.com/api/file/AbC123/game.rar',
            'https://gofile.io/d/AbC123/build.7z',
            'https://www.mediafire.com/file/abc123/patch.zip',
            'https://workupload.com/file/AbC123/mod.zip',
        ];
        foreach ($hosts as $i => $url) {
            $forum = new Forum();
            $verdict = $forum->reply($forum->veteranWithLinks(20 + $i), "Updated build for the new version, enjoy: $url");
            $this->assertArrayHasKey('risky_file', $verdict->result->hits, $url);
            $this->assertLessThan(2, $verdict->tier, "single archive from an aged account: $url");
            $this->assertNotContains(ActionLadder::REPORT, $verdict->actions, $url);
        }
    }

    public function testAud04AllowListDoesNotHideExecutablesDisguisesOrLookalikes()
    {
        $forum = new Forum(['allowDomains' => "*.f95z0ne.com\nmega.nz"]);
        $userId = $forum->veteranWithLinks(30);

        $exe = $forum->reply($userId, 'installer here https://mega.nz/file/x/setup.exe');
        $this->assertArrayHasKey('risky_file', $exe->result->hits);

        $look = $forum->reply($userId, 'login here https://login.f95z0ne.com/');
        $this->assertArrayHasKey('lookalike_domain', $look->result->hits, 'misspelled brand is not excused by the allow list');

        $hidden = $forum->reply($userId, 'mirror hxxps://mega[.]nz/file/x');
        $this->assertArrayHasKey('obfuscated_link', $hidden->result->hits);

        $real = $forum->reply($userId, 'real one https://mega.nz/folder/abc');
        $this->assertArrayNotHasKey('lookalike_domain', $real->result->hits, 'correct spelling on an allow-listed host is fine');
    }

    // Helpers

    private function draft($threadId, $message)
    {
        $draft = new Draft();
        $draft->contentType = Draft::TYPE_POST;
        $draft->message = $message;
        $draft->containerId = $threadId;
        $draft->nodeId = 2;
        return $draft;
    }

    private function delta($now, $itemScore, $holdUntil)
    {
        return [
            'now' => $now,
            'item_score' => $itemScore,
            'score_share' => 0.5,
            'half_life_hours' => 24,
            'fingerprint' => '',
            'country' => '',
            'link_item' => true,
            'hold_until' => $holdUntil,
            'rate_limit_until' => 0,
        ];
    }
}
