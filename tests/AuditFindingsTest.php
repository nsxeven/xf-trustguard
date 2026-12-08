<?php
/**
 * Regression tests for review/AUDIT_REPORT.md (TG-AUD-01 to TG-AUD-09).
 * Findings that only touch XenForo calls are covered by VERIFY.md items
 * instead; review/FIXES.md maps each id to its test or item.
 */

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\StateMerge;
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
