<?php
/**
 * Tests for the flag-first action ladder: what each tier does by default,
 * the opt-in actions, and the report text moderators see.
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\OptionRules;
use NSX\TrustGuard\Core\ReportMessage;
use NSX\TrustGuard\Core\ScoreResult;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\Verdict;
use NSX\TrustGuard\Tests\Support\Forum;
use PHPUnit\Framework\TestCase;

class FlagLadderTest extends TestCase
{
    const ALL_OPT_INS = [
        'moderateFromTier' => 1,
        'holdLinksFromTier' => 2,
        'rateLimitFromTier' => 2,
        'refuseDmFromTier' => 1,
        'alertFromTier' => 3,
        'containFromTier' => 4,
        'quarantineGroupId' => Forum::QUARANTINE_GROUP,
    ];

    public function testDefaultsOnlyLogAndReport()
    {
        $ladder = new ActionLadder(new Settings());
        $this->assertSame([], $ladder->actionsFor(0));
        $this->assertSame([], $ladder->actionsFor(1), 'tier 1 is log only');
        $this->assertSame(['report'], $ladder->actionsFor(2));
        $this->assertSame(['report'], $ladder->actionsFor(4));
        $this->assertFalse($ladder->isHighConfidence(2));
        $this->assertTrue($ladder->isHighConfidence(3));

        $defaults = new Settings();
        foreach (ActionLadder::INTRUSIVE as $action) {
            $this->assertSame(0, $defaults->int(ActionLadder::FROM_TIER[$action]), "$action is off by default");
        }
        $this->assertSame(0, $defaults->int('alertFromTier'), 'staff email is off by default');
        $this->assertSame('shadow', $defaults->mode());
    }

    public function testOptInActionsFollowTheirTiers()
    {
        $ladder = new ActionLadder(new Settings(self::ALL_OPT_INS));
        $this->assertSame(['moderate', 'refuse_dm'], $ladder->actionsFor(1));
        $this->assertSame(['report', 'moderate', 'hold_links', 'rate_limit', 'refuse_dm'], $ladder->actionsFor(2));
        $this->assertSame(['contain', 'report', 'alert', 'moderate', 'hold_links', 'rate_limit', 'refuse_dm'], $ladder->actionsFor(4));

        $noReports = new ActionLadder(new Settings(['reportFromTier' => 0]));
        $this->assertSame([], $noReports->actionsFor(4));
        $this->assertSame(1, $noReports->forcedTier(), 'deny hits still logged when reports are off');
    }

    public function testShadowModeFilesNoReports()
    {
        $forum = new Forum(['mode' => 'shadow']);
        $verdict = $forum->reply($forum->hijacked(1), MustCatchTest::ZIP_POST);
        $this->assertGreaterThanOrEqual(2, $verdict->tier);
        $this->assertContains('report', $verdict->actions, 'the plan is logged');
        $this->assertFalse($verdict->wants('report'), 'but nothing is filed');
    }

    public function testExemptStaffAreNeverReported()
    {
        $forum = new Forum(['denyDomains' => 'evil.example', 'logStaff' => 1]);
        $verdict = $forum->reply($forum->makeStaff($forum->veteran(2)), 'do not use https://evil.example/x');
        $this->assertFalse($verdict->wants('report'));
    }

    public function testLinkHoldAndRateLimitOnlyWhenSwitchedOn()
    {
        $forum = new Forum(self::ALL_OPT_INS);
        $userId = $forum->hijacked(3);
        $first = $forum->reply($userId, MustCatchTest::ZIP_POST);
        $this->assertTrue($first->shouldModerate());
        $this->assertGreaterThan($forum->now, $forum->states[$userId]['hold_links_until']);
        $this->assertGreaterThan($forum->now, $forum->states[$userId]['rate_limit_until']);

        $forum->advance(60);
        $next = $forum->reply($userId, 'ok one more https://itch.io/some-game');
        $this->assertTrue($next->linkHeld);
        $this->assertTrue($next->rateLimited, 'second link post within 10 minutes');
        $this->assertTrue($next->shouldModerate());

        $plain = new Forum();
        $other = $plain->hijacked(4);
        $plain->reply($other, MustCatchTest::ZIP_POST);
        $this->assertSame(0, $plain->states[$other]['hold_links_until']);
    }

    public function testStaffOnlyTextConversationIsNeverRefusedOrReported()
    {
        $forum = new Forum(self::ALL_OPT_INS + ['dmFanoutMinRecipients' => 2, 'scope' => 'all']);
        $owner = $forum->hijacked(5, 30);
        $forum->changePassword($owner, 600);
        $verdict = $forum->startConversation($owner, 'I got my account back, please check my posts.', [1, 2], true);
        $this->assertNotNull($verdict, 'two staff recipients reach the lowered fan-out count');
        $this->assertFalse($verdict->shouldBlock());
        $this->assertSame([], $verdict->actions);
    }

    public function testReportTextIsPlainAndOrdered()
    {
        $verdict = new Verdict();
        $verdict->tier = 3;
        $verdict->highConfidence = true;
        $verdict->itemScore = 58.0;
        $verdict->userScore = 66.4;
        $verdict->result = new ScoreResult();
        $verdict->result->hits = [
            'new_domain' => new Hit(3, 'One domain this member has not linked before'),
            'dormant_burst' => new Hit(18, 'Inactive for 412 days before this visit'),
            'unlisted_domain' => new Hit(-5, 'credit'),
            'repeated_url' => new Hit(16, 'Same link 4 times in 24 hours'),
        ];
        $text = ReportMessage::build($verdict, ['dormant_burst' => 'Dormant account posting links', 'repeated_url' => 'Same link repeated'], [], 'https://example.test/admin.php?trustguard/');

        $this->assertSame(0, strpos($text, 'TrustGuard automatic flag: HIGH CONFIDENCE'));
        $this->assertTrue(strpos($text, 'Score 100 of 100 (Very high).') !== false, $text);
        $this->assertTrue(strpos($text, 'Dormant account posting links: Inactive for 412 days before this visit (+18)') < strpos($text, 'Same link repeated'));
        $this->assertFalse(strpos($text, 'credit'), 'negative hits are not reasons');
        $this->assertTrue(strpos($text, 'TrustGuard took no other action.') !== false);
        $this->assertTrue(strpos($text, 'Details: https://example.test/admin.php?trustguard/') !== false);

        $verdict->highConfidence = false;
        $plain = ReportMessage::build($verdict, [], ['sent to the approval queue'], '');
        $this->assertSame(0, strpos($plain, "TrustGuard automatic flag\n"));
        $this->assertTrue(strpos($plain, 'TrustGuard also: sent to the approval queue.') !== false);
    }

    public function testReportOptionsAreChecked()
    {
        $this->assertNotNull(OptionRules::reporter(2, ''));
        $this->assertNull(OptionRules::reporter(2, 'TrustGuard'));
        $this->assertNull(OptionRules::reporter(0, ''));
        $this->assertNotNull(OptionRules::fromTier(5));
        $this->assertNull(OptionRules::fromTier(0));
    }
}
