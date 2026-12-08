<?php
/**
 * Regression tests for the findings in review/CODE_REVIEW.md (H*, M*, L*)
 * and review/SECURITY_REVIEW.md (S*). Each test is named after its finding
 * and uses the reviewer's proof-of-concept input where one was given.
 * Findings that only touch XenForo calls are listed in review/FIXES.md.
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Admin\ReviewRow;
use NSX\TrustGuard\Core\AccountFacts;
use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Core\CounterWindow;
use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\Hasher;
use NSX\TrustGuard\Core\HostInspector;
use NSX\TrustGuard\Core\LinkExtractor;
use NSX\TrustGuard\Core\OptionRules;
use NSX\TrustGuard\Core\PresetClock;
use NSX\TrustGuard\Core\Punycode;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\SignalInterface;
use NSX\TrustGuard\Data\EventLog;
use NSX\TrustGuard\Signal\Registry;
use NSX\TrustGuard\Tests\Support\FixedSignal;
use NSX\TrustGuard\Tests\Support\Forum;
use PHPUnit\Framework\TestCase;

class ReviewFindingsTest extends TestCase
{
    // Code review: High

    public function testH1IpWindowEndsAtPreviousActivityForDormantAccounts()
    {
        $now = Forum::START;
        list($from, $to) = AccountFacts::ipWindow($now, $now - 400 * 86400, 90);
        $this->assertSame($now - 400 * 86400, $to);
        $this->assertSame($to - 90 * 86400, $from);
        $this->assertLessThan($to, $from);

        $forum = new Forum();
        $account = $forum->account($forum->hijacked(1, 400));
        $this->assertTrue($account->isNewNetwork, 'dormant account on a new network must be detected');
        $this->assertFalse($forum->account($forum->veteran(2))->isNewNetwork);
    }

    public function testH2UnattributedQuoteDoesNotHideLinks()
    {
        $forum = new Forum();
        $verdict = $forum->reply($forum->veteranWithLinks(3), 'Patch below [QUOTE]https://unknown-host.top/x.exe[/QUOTE]');
        $this->assertNotNull($verdict);
        $this->assertArrayHasKey('risky_file', $verdict->result->hits);
    }

    public function testH2FakeOrSelfAttributedQuoteDoesNotHideLinks()
    {
        $forum = new Forum();
        $userId = $forum->veteranWithLinks(4);
        $fake = $forum->reply($userId, '[QUOTE="admin, post: 999999, member: 1"]https://unknown-host.top/x.exe[/QUOTE]');
        $this->assertNotNull($fake, 'quote of a post that does not exist');

        $forum->reply($userId, 'my own earlier post https://unknown-host.top/y.exe');
        $ownId = $forum->lastPostId;
        $self = $forum->reply($userId, "[QUOTE=\"me, post: $ownId, member: 4\"]https://unknown-host.top/y.exe[/QUOTE]");
        $this->assertNotNull($self, 'quote of the poster\'s own post');

        $forum->reply($forum->veteran(5), 'nothing to see here, just text about the game');
        $otherId = $forum->lastPostId;
        $mismatch = $forum->reply($userId, "[QUOTE=\"x, post: $otherId, member: 5\"]https://unknown-host.top/z.exe[/QUOTE]");
        $this->assertNotNull($mismatch, 'quoted post does not contain the link');
    }

    public function testH3LinkAfterTwentyKilobytesIsScored()
    {
        $forum = new Forum();
        $verdict = $forum->reply($forum->veteranWithLinks(6), str_repeat('a ', 10001) . 'https://evil.top/x.exe');
        $this->assertNotNull($verdict);
        $this->assertArrayHasKey('risky_file', $verdict->result->hits);
    }

    public function testH3S01LinkPastTheScanLimitForcesReview()
    {
        $forum = new Forum();
        $message = str_repeat('a', LinkExtractor::MAX_SCAN_BYTES + 10) . ' https://evil.top/x.exe';
        $verdict = $forum->reply($forum->veteranWithLinks(7), $message);
        $this->assertNotNull($verdict, 'link-free scanned part must not end the check');
        $this->assertGreaterThanOrEqual(2, $verdict->tier);
        $this->assertTrue($verdict->wants('report'));
    }

    public function testS01DenyListedLinkAfterInnocuousPadding()
    {
        $forum = new Forum(['denyDomains' => 'evil-cdn.example']);
        $verdict = $forum->reply($forum->veteranWithLinks(8), str_repeat('x', 20001) . ' https://evil-cdn.example/a');
        $this->assertTrue($verdict->result->denied);
        $this->assertTrue($verdict->wants('report'));
    }

    public function testH4LongTrustedPostWithAllowListedMirrorsIsNotQueued()
    {
        $forum = new Forum();
        $message = MustNotCatchTest::MIRRORS . "\n" . str_repeat("Changelog line with some words in it.\n", 650);
        $this->assertGreaterThanOrEqual(24000, strlen($message));
        $verdict = $forum->reply($forum->trust($forum->veteranWithLinks(9)), $message);
        $this->assertSame(0, $verdict->tier, MustCatchTest::describe($verdict));
        $this->assertFalse($verdict->result->forcesReview);
    }

    public function testH5UnrelatedOneLineImagePostsDoNotMatchAsALayout()
    {
        $forum = new Forum();
        $verdict = null;
        foreach ([11, 12, 13] as $i => $userId) {
            $verdict = $forum->reply($forum->veteran($userId), 'Same bug here: https://imgur.com/a/x' . $i);
            $forum->advance(120);
        }
        $this->assertSame(0, $verdict->tier, MustCatchTest::describe($verdict));
        $this->assertArrayNotHasKey('structure_repeat', $verdict->result->hits);
    }

    public function testH6RecoveredOwnerCanMessageStaff()
    {
        $forum = new Forum();
        $owner = $forum->hijacked(14, 30);
        $forum->changePassword($owner, 600);
        $forum->changeEmail($owner, 600);
        $verdict = $forum->startConversation($owner, 'My account was taken over, I have it back now. Please check my last posts.', [1], true);
        $this->assertFalse($verdict->shouldBlock(), MustCatchTest::describe($verdict));
        $this->assertSame(0.0, $verdict->result->accountPoints);
    }

    public function testH6TextOnlyConversationGetsNoAccountPoints()
    {
        $forum = new Forum();
        $owner = $forum->changePassword($forum->hijacked(15, 30), 600);
        $verdict = $forum->startConversation($owner, 'Hi, long time no see. How are you doing?', [44]);
        $this->assertSame(0, $verdict->tier);
        $this->assertArrayNotHasKey('credential_change', $verdict->result->hits);
        $this->assertArrayNotHasKey('new_network', $verdict->result->hits);
    }

    // Code review: Medium

    public function testM1ContainmentDoesNotTriggerThePasswordSignal()
    {
        $forum = new Forum();
        $userId = $forum->veteranWithLinks(16);
        $forum->contain($userId);
        $forum->advance(86400);
        $this->assertSame(0, $forum->account($userId)->passwordChangedAt);

        $forum->changePassword($userId, 60);
        $this->assertGreaterThan(0, $forum->account($userId)->passwordChangedAt);
    }

    public function testM2DomainUsedEveryWeekStaysKnown()
    {
        $forum = new Forum();
        $userId = $forum->veteranWithLinks(17);
        $fired = [];
        for ($week = 0; $week <= 14; $week++) {
            $verdict = $forum->reply($userId, "Weekly devlog for everyone https://weekly-devlog.example/post/$week");
            $fired[$week] = isset($verdict->result->hits['new_domain']);
            $forum->advance(7 * 86400);
        }
        $this->assertTrue($fired[0]);
        $this->assertFalse($fired[13], 'day 91 must not count the domain as new');
        $this->assertFalse($fired[14]);
    }

    public function testM3AllowListedPostsAreNotLogged()
    {
        $forum = new Forum();
        $minScore = $forum->settings->float('logMinScore');
        $mirrors = $forum->reply($forum->trust($forum->veteranWithLinks(18)), MustNotCatchTest::MIRRORS);
        $this->assertFalse($mirrors->isWorthLogging($minScore), MustCatchTest::describe($mirrors));
        $single = $forum->reply($forum->veteranWithLinks(19), 'Here you go https://mega.nz/file/abc#key');
        $this->assertFalse($single->isWorthLogging($minScore), MustCatchTest::describe($single));
        $risky = $forum->reply($forum->hijacked(20), MustCatchTest::ZIP_POST);
        $this->assertTrue($risky->isWorthLogging($minScore));
    }

    public function testM4SignalErrorsAreReportedById()
    {
        $settings = new Settings();
        $engine = new Engine($settings, new Hasher(str_repeat('k', 32)), [], [new FixedSignal('broken', SignalInterface::GROUP_CONTENT, 0, false, true)]);
        $draft = new Draft();
        $draft->message = 'https://evil.top/a';
        $forum = new Forum();
        $account = $forum->account($forum->veteran(1));
        $verdict = $engine->run($engine->prepare($draft), $account, [], function () {
            return [];
        }, Forum::START);
        $this->assertArrayHasKey('broken', $verdict->result->errors);
    }

    public function testM6VersionIdUsesXenForoFormat()
    {
        $addon = json_decode(file_get_contents(dirname(__DIR__) . '/src/addons/NSX/TrustGuard/addon.json'), true);
        $this->assertSame(10070, $addon['version_id']);
        $this->assertSame('0.1.0', $addon['version_string']);
        $phrases = file_get_contents(dirname(__DIR__) . '/src/addons/NSX/TrustGuard/_data/phrases.xml');
        $this->assertFalse(strpos($phrases, '1000010') !== false);
    }

    public function testM7CommonWordsAreNotLookalikes()
    {
        $forum = new Forum();
        foreach (['https://www.mega-games.net/a', 'https://patron.example/b', 'https://steam-deals.example/c'] as $i => $url) {
            $verdict = $forum->reply($forum->veteranWithLinks(20 + $i), "Have a look at this page $url please");
            $this->assertArrayNotHasKey('lookalike_domain', $verdict->result->hits, $url);
            $this->assertSame(0, $verdict->tier, $url . ' ' . MustCatchTest::describe($verdict));
        }
    }

    public function testM7RealLookalikesStillMatch()
    {
        $forum = new Forum();
        $urls = ['https://f95zone.cc/x', 'https://discord-nitro.gift/x', 'https://pixeldrian.com/u/x', 'https://f95z0ne-login.com/'];
        foreach ($urls as $i => $url) {
            $verdict = $forum->reply($forum->veteranWithLinks(30 + $i), "Free stuff here $url for everyone today");
            $this->assertArrayHasKey('lookalike_domain', $verdict->result->hits, $url);
        }
    }

    public function testM8UnicodeAndPunycodeHostsAreTheSameHost()
    {
        $this->assertSame('bcher-kva', Punycode::encode('bücher'));
        $this->assertSame('bücher', Punycode::decode('bcher-kva'));
        $unicode = HostInspector::clean("р\u{0430}ур\u{0430}l.com");
        $this->assertSame(0, strpos($unicode, 'xn--'));
        $this->assertSame($unicode, HostInspector::clean($unicode));

        $forum = new Forum(['denyDomains' => "р\u{0430}ур\u{0430}l.com"]);
        $verdict = $forum->reply($forum->veteranWithLinks(40), "Pay here https://$unicode/login now");
        $this->assertTrue($verdict->result->denied, 'Unicode deny-list entry must match the xn-- link');
    }

    public function testM9BareDomainsAreLinks()
    {
        $forum = new Forum();
        $verdict = $forum->reply($forum->veteranWithLinks(41), 'grab it at evil.top pass 1234');
        $this->assertNotNull($verdict);
        $this->assertArrayHasKey('risky_host', $verdict->result->hits);
        $this->assertNotNull($forum->reply($forum->veteranWithLinks(42), 'grab it at evil[.]top pass 1234'));

        $extractor = new LinkExtractor(['f95zone.to'], ['zip', 'top']);
        foreach (['I extracted patch.zip and node.js', 'mail me@gmail.com', 'version 1.2.3', 'see f95zone.to'] as $text) {
            $this->assertSame(0, $extractor->extract($text)->linkCount, $text);
        }
    }

    // Security review

    public function testS05SeededUrlDoesNotPushABenignSharer()
    {
        $forum = new Forum();
        $message = "Mirror for the new update\nhttps://seeded-host.example/get/1\nthanks";
        foreach ([50, 51, 52] as $sock) {
            $forum->reply($forum->veteranWithLinks($sock), $message);
            $forum->advance(300);
        }
        $verdict = $forum->reply($forum->veteranWithLinks(53), $message);
        $this->assertSame(0, $verdict->tier, MustCatchTest::describe($verdict));
        $this->assertTrue($verdict->result->crossAccountCapped);
    }

    public function testS06PathologicalMarkupStaysFast()
    {
        $message = str_repeat('[QUOTE][URL=', 4000) . str_repeat('a.b/', 4000) . str_repeat('[/QUOTE]', 3000);
        $started = microtime(true);
        $result = (new LinkExtractor())->extract($message);
        $elapsed = (microtime(true) - $started) * 1000;
        $this->assertLessThan(1500, $elapsed, "took {$elapsed}ms");
        $this->assertLessThanOrEqual(LinkExtractor::MAX_LINKS, count($result->links));
    }

    public function testS07DeletedUserIsRemovedFromSharedCounters()
    {
        $row = CounterWindow::record(null, 100, 3600, ['aaaa', 'bbbb', 'cccc']);
        $this->assertSame('aaaacccc', CounterWindow::removeMember($row['members'], 'bbbb'));
        $this->assertSame($row['members'], CounterWindow::removeMember($row['members'], 'zzzz'));
    }

    public function testS08AllowListedFileHostRepeatsStillCount()
    {
        $forum = new Forum();
        $userId = $forum->veteranWithLinks(60);
        $verdict = null;
        for ($i = 0; $i < 4; $i++) {
            $verdict = $forum->reply($userId, "Free game download here\nhttps://mega.nz/file/MALWARE#key");
            $forum->advance(300);
        }
        $this->assertArrayHasKey('repeated_url', $verdict->result->hits);
        $this->assertArrayHasKey('domain_spread', $verdict->result->hits);
        $this->assertLessThan(8 + 4 + 0.01, $verdict->result->hits['repeated_url']->points, 'discounted, not full');
    }

    public function testS09DenyListSurvivesABrokenSignal()
    {
        $settings = new Settings(['mode' => 'enforce', 'denyDomains' => 'evil-cdn.example']);
        $signals = array_merge([new FixedSignal('broken', SignalInterface::GROUP_CONTENT, 0, false, true)], Registry::all());
        $engine = new Engine($settings, new Hasher(str_repeat('k', 32)), [], $signals);
        $forum = new Forum();
        $draft = new Draft();
        $draft->message = 'https://evil-cdn.example/a';
        $prepared = $engine->prepare($draft);
        $this->assertTrue($prepared->denied);

        $verdict = $engine->run($prepared, $forum->account($forum->veteranWithLinks(61)), [], function () {
            return [];
        }, Forum::START);
        $this->assertTrue($verdict->wants('report'));

        $failSafe = $engine->failSafeVerdict($prepared, false, false);
        $this->assertTrue($failSafe->shouldModerate());
        $this->assertNull($engine->failSafeVerdict($prepared, false, true), 'staff stay exempt');
    }

    public function testS09ActiveHoldSurvivesAFailedCheck()
    {
        $engine = new Engine(new Settings(['mode' => 'enforce']), new Hasher(str_repeat('k', 32)));
        $draft = new Draft();
        $draft->message = 'https://itch.io/game';
        $this->assertTrue($engine->failSafeVerdict($engine->prepare($draft), true, false)->shouldModerate());
        $this->assertNull($engine->failSafeVerdict($engine->prepare($draft), false, false));
    }

    public function testS10ContainmentNeedsAQuarantineGroup()
    {
        $this->assertFalse((new Settings(['containFromTier' => 4]))->containmentReady());
        $this->assertNotContains(ActionLadder::CONTAIN, (new ActionLadder(new Settings(['containFromTier' => 4])))->actionsFor(4));
        $this->assertNotNull(OptionRules::containment(4, 0));
        $this->assertNull(OptionRules::containment(4, 9));
        $this->assertNull(OptionRules::containment(0, 0));
    }

    public function testS11MoreDefangingFormsAreRestored()
    {
        $extractor = new LinkExtractor();
        foreach (['hxxps[:]//evil.top/a', 'h**p://evil.top/a', 'https[://]evil.top/a', 'evil(.)top/a', 'evil [dot] top/a'] as $text) {
            $result = $extractor->extract($text);
            $this->assertSame(1, $result->linkCount, $text);
            $this->assertSame('evil.top', array_values($result->links)[0]->host, $text);
        }
        $forum = new Forum();
        $punycode = HostInspector::clean("f95z\u{043E}ne.to");
        $verdict = $forum->reply($forum->veteranWithLinks(62), "Login: https://$punycode/login");
        $this->assertArrayHasKey('lookalike_domain', $verdict->result->hits);
    }

    public function testS13ListAndTierValidation()
    {
        $list = "Evil.TOP\nevil.top\nbad.example";
        $this->assertNull(OptionRules::domainList($list));
        $this->assertSame("evil.top\nbad.example", $list);
        $bad = "not a domain";
        $this->assertNotNull(OptionRules::domainList($bad));
        $huge = implode("\n", array_map(function ($i) {
            return "d$i.example";
        }, range(1, 600)));
        $this->assertNotNull(OptionRules::domainList($huge));

        $this->assertNull(OptionRules::tierOrder([1 => 25, 2 => 45, 3 => 65, 4 => 85]));
        $this->assertNotNull(OptionRules::tierOrder([1 => 25, 2 => 20, 3 => 65, 4 => 85]));

        $settings = new Settings(['tier1' => 50, 'tier2' => 30, 'tier3' => 30, 'tier4' => 10]);
        $this->assertSame([50, 51, 52, 53], [$settings->int('tier1'), $settings->int('tier2'), $settings->int('tier3'), $settings->int('tier4')]);
    }

    public function testL5S14SignalJsonIsNeverCut()
    {
        $signals = [];
        for ($i = 0; $i < 80; $i++) {
            $signals["signal_$i"] = [$i, str_repeat('long reason ', 40)];
        }
        $json = EventLog::encodeSignals($signals);
        $this->assertLessThanOrEqual(EventLog::MAX_SIGNAL_BYTES, strlen($json));
        $decoded = json_decode($json, true);
        $this->assertTrue(is_array($decoded) && count($decoded) > 0);
        $this->assertArrayHasKey('signal_79', $decoded, 'strongest hits are kept');
    }

    // Admin UX and presets

    public function testReviewRowShowsStrongestSignalsAndPlainActions()
    {
        $row = [
            'event_id' => 5, 'user_id' => 7, 'event_date' => 100, 'content_type' => 'post', 'content_id' => 42,
            'item_score' => 51.5, 'user_score' => 30, 'tier' => 2, 'actions' => 'report,moderate',
            'applied' => 'report:filed', 'enforced' => 1, 'review_state' => 0,
            'signals' => EventLog::encodeSignals(['new_domain' => [3, 'x'], 'dormant_burst' => [18, 'y'], 'risky_file' => [12, 'z'], 'unlisted_domain' => [4, 'w']]),
        ];
        $view = ReviewRow::describe($row, Registry::labels());
        $this->assertSame('Dormant account posting links', $view['chips'][0]['label']);
        $this->assertCount(3, $view['chips']);
        $this->assertCount(1, $view['more_signals']);
        $this->assertSame('Reported; sent to the approval queue', $view['action']);
        $this->assertSame('Post #42', $view['where']);
        $this->assertSame('Report', $view['tier_name']);

        $row['applied'] = 'report:budget';
        $this->assertSame('Not reported: hourly report limit reached; sent to the approval queue', ReviewRow::actionText($row));
        $row['actions'] = 'report,alert';
        $row['applied'] = 'report:cooldown,alert:failed';
        $this->assertSame('Not reported: member was reported recently; staff alerted (failed)', ReviewRow::actionText($row));

        $row['enforced'] = 0;
        $this->assertSame('Logged only (shadow mode)', ReviewRow::actionText($row));
        $this->assertSame(0, ReviewRow::periodStart('all', 1000));
    }

    public function testHeightenedPresetExpires()
    {
        $start = PresetClock::step('heightened', 0, 1000, 72);
        $this->assertSame(1000, $start['since']);
        $this->assertFalse($start['expire']);
        $this->assertFalse(PresetClock::step('heightened', 1000, 1000 + 71 * 3600, 72)['expire']);
        $this->assertTrue(PresetClock::step('heightened', 1000, 1000 + 72 * 3600, 72)['expire']);
        $this->assertFalse(PresetClock::step('heightened', 1000, 1000 + 999 * 3600, 0)['expire']);
        $this->assertSame(0, PresetClock::step('normal', 1000, 5000, 72)['since']);
    }
}
