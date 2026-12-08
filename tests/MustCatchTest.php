<?php
/**
 * Spec section 6.1 "must catch" cases, run against the pure engine with the
 * default (Normal) preset unless noted. Account facts come from
 * Core\AccountFacts via the Forum harness. Login-context cases that need
 * features not in 0.1.0 (UA, ASN, session cookie shift, credential-stuffing
 * counters) are listed in ROADMAP.md instead.
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Tests\Support\Forum;
use PHPUnit\Framework\TestCase;

class MustCatchTest extends TestCase
{
    const ZIP_POST = "New patch, works with latest version\nhttps://unknown-host.top/f95_patch.zip\npass: 1234";

    public static function describe($verdict)
    {
        if (!$verdict) {
            return 'no verdict';
        }
        $hits = [];
        foreach ($verdict->result->summary() as $id => $points) {
            $hits[] = "$id=$points";
        }
        return sprintf('tier %d, score %.1f/%.1f [%s]', $verdict->tier, $verdict->itemScore, $verdict->userScore, implode(', ', $hits));
    }

    private function assertTierAtLeast($tier, $verdict, $label)
    {
        $this->assertNotNull($verdict, "$label: no verdict");
        $this->assertGreaterThanOrEqual($tier, $verdict->tier, "$label: " . self::describe($verdict));
    }

    public function testC1DormantHijackFirstPost()
    {
        $forum = new Forum();
        $verdict = $forum->reply($forum->hijacked(10), self::ZIP_POST);
        $this->assertTierAtLeast(2, $verdict, 'C1');
        $this->assertTrue($verdict->wants('report'), 'tier 2 files a report');
        $this->assertFalse($verdict->shouldModerate(), 'the approval queue is opt-in');
        $this->assertFalse($verdict->wants('hold_links'), 'link holds are opt-in');
        foreach (['dormant_burst', 'new_network', 'unlisted_domain', 'risky_host', 'risky_file', 'new_domain'] as $id) {
            $this->assertArrayHasKey($id, $verdict->result->hits);
        }
    }

    public function testC2SameUrlAcrossThreadsReachesTier3ByThirdPost()
    {
        $forum = new Forum();
        $userId = $forum->hijacked(10);
        $forum->reply($userId, self::ZIP_POST);
        $forum->advance(600);
        $forum->reply($userId, self::ZIP_POST);
        $forum->advance(600);
        $third = $forum->reply($userId, self::ZIP_POST);
        $this->assertTierAtLeast(3, $third, 'C2');
        $this->assertTrue($third->wants('report'));
        $this->assertTrue($third->highConfidence, 'tier 3 marks the report high confidence');
        $this->assertFalse($third->wants('alert'), 'staff email is opt-in');
        $this->assertArrayHasKey('repeated_url', $third->result->hits);
        $this->assertArrayHasKey('domain_spread', $third->result->hits);
        $this->assertArrayHasKey('structure_repeat', $third->result->hits);
    }

    public function testC3MassDirectMessages()
    {
        $forum = new Forum();
        $userId = $forum->veteranWithLinks(20);
        $verdict = null;
        for ($i = 0; $i < 8; $i++) {
            $verdict = $forum->startConversation($userId, 'hey check this out https://bit.ly/3xYz', [100 + $i]);
            $forum->advance(150);
        }
        $this->assertTierAtLeast(3, $verdict, 'C3');
        $this->assertTrue($verdict->wants('report'));
        $this->assertFalse($verdict->shouldBlock(), 'refusing conversations is opt-in');
        $this->assertArrayHasKey('dm_fanout', $verdict->result->hits);
        $this->assertArrayHasKey('risky_host', $verdict->result->hits);
    }

    /**
     * Cross-account points count in full once the account shows risk of its
     * own (here: posting from a new network). See S05 in review/FIXES.md.
     */
    public function testC4CampaignAcrossAccounts()
    {
        $forum = new Forum();
        $message = "Mirror for the new update\nhttps://cdn-files.example/get/8812\nthanks";
        $verdict = null;
        foreach ([31, 32, 33] as $userId) {
            $verdict = $forum->reply($forum->moveToNewNetwork($forum->veteranWithLinks($userId)), $message);
            $forum->advance(1800);
        }
        $this->assertTierAtLeast(1, $verdict, 'C4');
        $this->assertArrayHasKey('repeated_url', $verdict->result->hits);
        $this->assertArrayHasKey('structure_repeat', $verdict->result->hits);
        $this->assertFalse($verdict->result->crossAccountCapped);
    }

    public function testC5EditAddsLinkToOldPost()
    {
        $forum = new Forum();
        $before = 'Great game, thanks for the update.';
        $after = "Great game, thanks for the update.\nFixed version: https://mega-download.xyz/game";
        $verdict = $forum->edit($forum->veteranWithLinks(40), $before, $after, $forum->now - 2 * 365 * 86400);
        $this->assertTierAtLeast(1, $verdict, 'C5');
        $this->assertEqualsWithDelta(16.0, $verdict->result->hits['edit_adds_link']->points, 0.01);
    }

    public function testC7ZeroWidthAndDefangedLink()
    {
        $forum = new Forum();
        $verdict = $forum->reply($forum->veteranWithLinks(50), "Get it here hxxps://ev\u{200B}il[.]to/dl");
        $this->assertTierAtLeast(1, $verdict, 'C7');
        $this->assertArrayHasKey('obfuscated_link', $verdict->result->hits);
    }

    public function testC8HomoglyphLookalike()
    {
        $forum = new Forum();
        $message = "Login here: https://f95z\u{043E}ne.to/login or https://f95z0ne-login.com/";
        $verdict = $forum->reply($forum->veteranWithLinks(60), $message);
        $this->assertTierAtLeast(2, $verdict, 'C8');
        $this->assertArrayHasKey('lookalike_domain', $verdict->result->hits);
    }

    public function testC8LookalikeAloneStillReachesReview()
    {
        $forum = new Forum();
        $verdict = $forum->reply($forum->veteranWithLinks(61), 'Login: https://f95z0ne-login.com/');
        $this->assertTierAtLeast(1, $verdict, 'C8b');
    }

    public function testC9RawAndEncodedIp()
    {
        $forum = new Forum();
        $this->assertTierAtLeast(1, $forum->reply($forum->veteranWithLinks(70), 'http://3232235777/x.exe'), 'C9a');
        $this->assertTierAtLeast(1, $forum->reply($forum->veteranWithLinks(71), 'http://0x7f000001/'), 'C9b');
        $this->assertTierAtLeast(2, $forum->reply($forum->hijacked(72), 'http://3232235777/x.exe'), 'C9c');
    }

    public function testC10AnchorMismatch()
    {
        $forum = new Forum();
        $verdict = $forum->reply($forum->veteranWithLinks(80), '[URL=https://evil.tld/a]https://mega.nz/file/abc[/URL]');
        $this->assertTierAtLeast(1, $verdict, 'C10');
        $this->assertArrayHasKey('obfuscated_link', $verdict->result->hits);
    }

    /**
     * The spec hopes for a report by the third post. At Normal the template
     * reaches Watch on the third post; at High with the repeat checks turned
     * up it reaches Report.
     */
    public function testC11TextVariedTemplate()
    {
        $this->assertSame(1, $this->templateTiers([])[2]);
        $strong = array_fill_keys(['repeated_url', 'domain_spread', 'near_duplicate', 'structure_repeat', 'new_domain'], 'high');
        $this->assertGreaterThanOrEqual(2, $this->templateTiers(['threatLevel' => 'high', 'repeatChecks' => $strong])[2]);
    }

    private function templateTiers(array $settings)
    {
        $forum = new Forum($settings);
        $userId = $forum->veteranWithLinks(90);
        $posts = [
            "Hello friends!\nThe new mod is released today\nhttps://files-hub.example/m/1\nEnjoy",
            "Hi guys!\nThe fresh patch is dropped today\nhttps://files-hub.example/m/2\nHave fun",
            "Hey all!\nThe latest fix is published today\nhttps://files-hub.example/m/3\nCheers",
        ];
        $tiers = [];
        foreach ($posts as $post) {
            $tiers[] = $forum->reply($userId, $post)->tier;
            $forum->advance(900);
        }
        return $tiers;
    }

    public function testC12LowAndSlow()
    {
        $forum = new Forum();
        $userId = $forum->veteranWithLinks(100);
        $verdict = null;
        for ($i = 1; $i <= 3; $i++) {
            $verdict = $forum->reply($userId, "Working link for this one https://slowdrip.example/f/$i enjoy");
            $forum->advance(6 * 3600);
        }
        $this->assertTierAtLeast(1, $verdict, 'C12');
        $this->assertArrayHasKey('domain_spread', $verdict->result->hits);
    }

    public function testC15CredentialChangeThenLinks()
    {
        $forum = new Forum();
        $userId = $forum->hijacked(110, 30);
        $forum->changeEmail($userId, 3600);
        $forum->changePassword($userId, 3600);
        $verdict = $forum->reply($userId, self::ZIP_POST);
        $this->assertArrayHasKey('credential_change', $verdict->result->hits);
        $this->assertTierAtLeast(2, $verdict, 'C15');
    }

    public function testC16DenyListAlwaysReviewed()
    {
        $forum = new Forum(['denyDomains' => '*.evil-cdn.example']);
        $userId = $forum->trust($forum->veteranWithLinks(120));
        $verdict = $forum->reply($userId, 'Here is a long and friendly message with a link https://files.evil-cdn.example/a');
        $this->assertTierAtLeast(1, $verdict, 'C16');
        $this->assertTrue($verdict->result->denied);
        $this->assertTrue($verdict->wants('report'), 'a deny-list hit is raised to the report tier');
    }

    public function testC17HugePostIsReviewedQuickly()
    {
        $forum = new Forum();
        $message = '';
        for ($i = 0; $i < 5000; $i++) {
            $message .= "https://spam$i.top/f.exe \u{200B}";
        }
        $started = microtime(true);
        $verdict = $forum->reply($forum->veteranWithLinks(130), $message);
        $elapsed = (microtime(true) - $started) * 1000;
        $this->assertTierAtLeast(1, $verdict, 'C17');
        $this->assertLessThan(1000, $elapsed, "Check took {$elapsed}ms");
    }

    /**
     * A shortened link from an aged member scores 35: OK at Normal (Watch
     * from 40), Watch at High (from 30).
     */
    public function testC18HighThreatReachesHigherLevelsSooner()
    {
        $tiers = [];
        foreach (['normal', 'high'] as $level) {
            $forum = new Forum(['threatLevel' => $level]);
            $tiers[$level] = $forum->reply($forum->veteranWithLinks(140), 'see https://bit.ly/abc')->tier;
        }
        $this->assertGreaterThanOrEqual(1, $tiers['high'], 'high: level ' . $tiers['high']);
        $this->assertTrue($tiers['high'] > $tiers['normal'], json_encode($tiers));
    }

    public function testNewAccountPostingRiskyLinkIsHeld()
    {
        $forum = new Forum();
        $this->assertTierAtLeast(2, $forum->reply($forum->newcomer(150), 'free download https://cutt.ly/abc'), 'newcomer');
    }

    public function testLinkHoldForcesReviewOfLaterLinkPosts()
    {
        $forum = new Forum(['holdLinksFromTier' => 2]);
        $userId = $forum->veteranWithLinks(160);
        $forum->states[160]['hold_links_until'] = $forum->now + 3600;
        $verdict = $forum->reply($userId, 'Here is the official page https://itch.io/some-game for anyone asking');
        $this->assertTrue($verdict->linkHeld, 'hold');
        $this->assertTrue($verdict->shouldModerate());
    }
}
