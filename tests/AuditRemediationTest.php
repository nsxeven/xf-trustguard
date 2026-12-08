<?php
/**
 * Regression tests for the remediation findings in review/AUDIT_REPORT.md
 * (TG-AUD-10 to TG-AUD-12). The stores run against tests/Support/FakeDb;
 * what only a real XenForo database can show is listed in VERIFY.md.
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Data\Stats;
use NSX\TrustGuard\Data\UserStateStore;
use NSX\TrustGuard\Data\WriteTransaction;
use NSX\TrustGuard\Tests\Support\FakeDb;
use PHPUnit\Framework\TestCase;

class AuditRemediationTest extends TestCase
{
    const NOW = 1767225600;

    // TG-AUD-10: the checker owns the write transaction; stores never commit

    public function testAud10ApplyDeltaRefusesToRunOutsideTheCheckersTransaction()
    {
        $db = new FakeDb();
        $error = $this->thrown(function () use ($db) {
            (new UserStateStore($db))->applyDelta(7, $this->delta(40));
        });
        $this->assertTrue($error instanceof \LogicException, 'applyDelta() needs an open transaction');
        $this->assertSame([], $db->log, 'nothing is written or locked');
    }

    public function testAud10OneBeginAndOneCommitPerCheck()
    {
        $db = new FakeDb();
        WriteTransaction::run($db, function () use ($db) {
            (new UserStateStore($db))->applyDelta(7, $this->delta(40));
        });

        $this->assertSame('begin', $db->log[0]);
        $this->assertSame('commit', end($db->log));
        $this->assertSame(1, count(array_keys($db->log, 'begin', true)), 'the store opens no transaction of its own');
        $this->assertSame(1, count(array_keys($db->log, 'commit', true)), 'the store never commits');
        $this->assertTrue(strpos($db->statements()[1], 'FOR UPDATE') !== false, 'the row lock is taken inside the transaction');
        $this->assertEqualsWithDelta(20.0, $db->tables['state'][7]['score'], 0.01);
        $this->assertFalse(WriteTransaction::isOpen());
    }

    public function testAud10FailureAfterApplyDeltaRollsBackTheWholeCheck()
    {
        $db = new FakeDb();
        $error = $this->thrown(function () use ($db) {
            WriteTransaction::run($db, function () use ($db) {
                (new UserStateStore($db))->applyDelta(7, $this->delta(40));
                throw new \RuntimeException('log insert failed');
            });
        });

        $this->assertSame('log insert failed', $error ? $error->getMessage() : null, 'the error reaches Checker for Health');
        $this->assertSame('rollback', end($db->log));
        $this->assertNotContains('commit', $db->log, 'no write was committed early');
        $this->assertSame([], $db->tables['state'], 'the state change was rolled back with the rest');
        $this->assertFalse(WriteTransaction::isOpen());
    }

    public function testAud10FailingStoreStatementRollsBackToo()
    {
        $db = new FakeDb();
        $db->failOn('/^UPDATE xf_nsx_tg_user_state/');
        $error = $this->thrown(function () use ($db) {
            WriteTransaction::run($db, function () use ($db) {
                (new UserStateStore($db))->applyDelta(7, $this->delta(40));
            });
        });

        $this->assertTrue($error instanceof \RuntimeException);
        $this->assertSame(['begin', 'rollback'], array_values(array_intersect($db->log, ['begin', 'commit', 'rollback'])));
        $this->assertSame([], $db->tables['state'], 'the inserted placeholder row is gone too');
    }

    public function testAud10NestedRunIsRefused()
    {
        $db = new FakeDb();
        $error = $this->thrown(function () use ($db) {
            WriteTransaction::run($db, function () use ($db) {
                WriteTransaction::run($db, function () {
                });
            });
        });

        $this->assertTrue($error instanceof \LogicException);
        $this->assertSame(['begin', 'rollback'], $db->log, 'one begin, and the outer transaction is rolled back');
        $this->assertFalse(WriteTransaction::isOpen());
    }

    // TG-AUD-11: the hourly report budget is reserved atomically

    public function testAud11CheckThenIncrementOverrunsTheBudget()
    {
        // The old pattern, to show the fake models the race: every request
        // reads the count before any of them adds its report.
        $db = new FakeDb();
        $requests = array_fill(0, 8, new Stats($db));
        $allowed = [];
        foreach ($requests as $i => $stats) {
            $allowed[$i] = $stats->countThisHour('reported', self::NOW) < 3;
        }
        foreach ($requests as $i => $stats) {
            if ($allowed[$i]) {
                $stats->bump('reported', self::NOW);
            }
        }
        $this->assertSame(8, (new Stats($db))->countThisHour('reported', self::NOW));
    }

    public function testAud11ParallelReservationsStopAtTheCap()
    {
        $db = new FakeDb();
        $granted = 0;
        for ($request = 0; $request < 8; $request++) {
            $granted += (new Stats($db))->reserve('reported', self::NOW + $request, 3) ? 1 : 0;
        }
        $this->assertSame(3, $granted);
        $last = end($db->log);
        $this->assertTrue(strpos($last, 'SET hits = hits + 1') !== false && strpos($last, 'AND hits < ?') !== false, 'check and increment are one statement');
        $this->assertSame(3, (new Stats($db))->countThisHour('reported', self::NOW), 'the page shows the same count');
        $this->assertTrue((new Stats($db))->reserve('reported', self::NOW + 3600, 3), 'a new clock hour has a new budget');
    }

    public function testAud11FailedReportGivesItsSlotBack()
    {
        $db = new FakeDb();
        $stats = new Stats($db);
        $this->assertTrue($stats->reserve('reported', self::NOW, 1));
        $this->assertFalse($stats->reserve('reported', self::NOW, 1));
        $stats->release('reported', self::NOW);
        $this->assertSame(0, $stats->countThisHour('reported', self::NOW));
        $this->assertTrue($stats->reserve('reported', self::NOW, 1), 'the slot can be used again');
        $stats->release('reported', self::NOW);
        $stats->release('reported', self::NOW);
        $this->assertSame(0, $stats->countThisHour('reported', self::NOW), 'never below zero');

        $off = new FakeDb();
        $this->assertFalse((new Stats($off))->reserve('reported', self::NOW, 0), 'a budget of 0 files nothing');
        $this->assertSame([], $off->log);
    }

    // Helpers

    /**
     * The exception $code throws, or null.
     */
    private function thrown(callable $code)
    {
        try {
            $code();
        } catch (\Throwable $e) {
            return $e;
        }
        return null;
    }

    private function delta($itemScore)
    {
        return [
            'now' => self::NOW,
            'item_score' => $itemScore,
            'score_share' => 0.5,
            'half_life_hours' => 24,
            'fingerprint' => '',
            'country' => '',
            'link_item' => true,
            'hold_until' => 0,
            'rate_limit_until' => 0,
        ];
    }
}
