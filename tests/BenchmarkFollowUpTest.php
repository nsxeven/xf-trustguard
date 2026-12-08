<?php
/**
 * Tests for the benchmark follow-ups: index-friendly prune conditions,
 * the cheap path for link-free conversations, and one commit per check.
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\HistoryPlanner;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Cron\Prune;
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
