<?php
/**
 * Regression tests for the remediation findings in review/AUDIT_REPORT.md
 * (TG-AUD-10 to TG-AUD-12). The stores run against tests/Support/FakeDb;
 * what only a real XenForo database can show is listed in VERIFY.md.
 */

namespace NSX\TrustGuard\Tests;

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
