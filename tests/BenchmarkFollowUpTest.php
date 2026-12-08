<?php
/**
 * Tests for the benchmark follow-ups: index-friendly prune conditions,
 * the cheap path for link-free conversations, and one commit per check.
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\HistoryPlanner;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Cron\Prune;
use NSX\TrustGuard\Tests\Support\Forum;
use PHPUnit\Framework\TestCase;

class BenchmarkFollowUpTest extends TestCase
{
    public function testPruneConditionsListKindsInsteadOfExcludingOne()
    {
        $jobs = Prune::jobs(new Settings(), 1000000000);
        foreach ($jobs as $job) {
            $this->assertFalse(strpos($job[1], '<>') !== false, 'no "<>" in ' . $job[1]);
            $this->assertFalse(strpos($job[1], 'NOT ') !== false, 'no NOT in ' . $job[1]);
        }
        $this->assertSame('xf_nsx_tg_user_state', $jobs[0][0], 'user state is not starved by counter backlogs');
    }

    public function testLinkFreeConversationsOnlyTouchTheFanOutCounter()
    {
        $forum = new Forum(['scope' => 'all']);
        $userId = $forum->veteranWithLinks(1);
        $statesBefore = $forum->states;
        $countersBefore = count($forum->counters);
        for ($i = 0; $i < 4; $i++) {
            $this->assertNull($forum->startConversation($userId, 'hello, are you coming to the meetup?', [100 + $i]));
        }
        $this->assertSame(4, $forum->fanOutOnlyChecks);
        $this->assertSame($statesBefore, $forum->states, 'user state not written');
        $this->assertSame($countersBefore + 1, count($forum->counters), 'one counter row: the fan-out window');

        $fifth = $forum->startConversation($userId, 'hello, are you coming to the meetup?', [104]);
        $this->assertNotNull($fifth, 'fifth distinct recipient reaches the count: full check');
        $this->assertArrayHasKey('dm_fanout', $fifth->result->hits);

        $linked = $forum->startConversation($forum->veteranWithLinks(2), 'look https://evil.top/x', [7]);
        $this->assertNotNull($linked, 'a conversation with a link always gets the full check');
    }

    public function testShortKindsAreEveryKindButDomainHistory()
    {
        $all = [];
        foreach ((new \ReflectionClass(HistoryPlanner::class))->getConstants() as $name => $value) {
            if (strpos($name, 'KIND_') === 0) {
                $all[] = $value;
            }
        }
        $short = HistoryPlanner::SHORT_KINDS;
        sort($all);
        $expected = array_values(array_diff($all, [HistoryPlanner::KIND_DOMAIN]));
        sort($short);
        $this->assertSame($expected, $short);
    }
}
