<?php
/**
 * Check scope: "Links only" (default) skips every item without an external
 * link before any database work; "All posts and DMs" also scores text-only
 * posts and link-free conversations.
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Tests\Support\Forum;
use PHPUnit\Framework\TestCase;

class ScopeTest extends TestCase
{
    const TEXT = "Hello everyone, I can sell you cheap game keys, write to me in private for the price list today";

    public function testLinksOnlyIsTheDefault()
    {
        $this->assertSame(Settings::SCOPE_LINKS, (new Settings())->scope());
        $this->assertSame(Settings::SCOPE_LINKS, (new Settings(['scope' => 'bogus']))->scope());
    }

    public function testLinksOnlySkipsTextPostsEditsAndConversationsWithNoWork()
    {
        $forum = new Forum();
        $userId = $forum->newcomer(1);
        $states = $forum->states;
        $counters = $forum->counters;
        for ($i = 0; $i < 5; $i++) {
            $this->assertNull($forum->reply($userId, self::TEXT, 10 + $i), 'text-only reply skipped');
        }
        $this->assertNull($forum->edit($userId, 'old text', 'new text without links', $forum->now - 86400));
        $this->assertNull($forum->startConversation($userId, self::TEXT, [100, 101, 102, 103, 104, 105, 106]),
            'link-free conversation to many people skipped');
        $this->assertSame(0, $forum->fanOutOnlyChecks, 'not even the fan-out counter');
        $this->assertSame($states, $forum->states);
        $this->assertSame($counters, $forum->counters);
    }

    public function testLinksOnlyStillScoresAccountSignalsOnLinkItems()
    {
        $forum = new Forum();
        $verdict = $forum->reply($forum->hijacked(2), 'grab it here https://files-hub.example/x/1');
        $this->assertNotNull($verdict);
        $this->assertArrayHasKey('dormant_burst', $verdict->result->hits);
    }

    public function testAllPostsScoresTextOnlyRepeats()
    {
        $forum = new Forum(['scope' => 'all']);
        $userId = $forum->newcomer(3);
        $verdict = null;
        for ($i = 0; $i < 4; $i++) {
            $verdict = $forum->reply($userId, self::TEXT, 20 + $i);
            $this->assertNotNull($verdict, 'text-only reply is checked');
            $forum->advance(300);
        }
        $this->assertArrayHasKey('near_duplicate', $verdict->result->hits);
        $this->assertArrayNotHasKey('account_age', $verdict->result->hits, 'account points need a link');
    }

    public function testAllPostsCountsLinkFreeConversationFanOut()
    {
        $forum = new Forum(['scope' => 'all']);
        $userId = $forum->veteranWithLinks(4);
        $this->assertNull($forum->startConversation($userId, self::TEXT, [100]));
        $this->assertSame(1, $forum->fanOutOnlyChecks);
        $verdict = $forum->startConversation($userId, self::TEXT, [101, 102, 103, 104, 105]);
        $this->assertNotNull($verdict);
        $this->assertArrayHasKey('dm_fanout', $verdict->result->hits);
    }
}
