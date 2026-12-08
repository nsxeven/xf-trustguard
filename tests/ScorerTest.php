<?php

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\ExtractResult;
use NSX\TrustGuard\Core\Scale;
use NSX\TrustGuard\Core\Scorer;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\SignalInterface;
use NSX\TrustGuard\Core\UserScore;
use NSX\TrustGuard\Tests\Support\FixedSignal;
use PHPUnit\Framework\TestCase;

class ScorerTest extends TestCase
{
    private function context(array $settings = [])
    {
        return new Context(new Settings($settings), new ExtractResult(), 1000000);
    }

    private function fixed($group, $points, $forces = false)
    {
        return new FixedSignal('s' . mt_rand(), $group, $points, $forces);
    }

    public function testAllowCreditStopsAtZeroAndDoesNotOffsetOtherGroups()
    {
        $scorer = new Scorer([
            $this->fixed(SignalInterface::GROUP_CONTENT, 4),
            $this->fixed(SignalInterface::GROUP_CONTENT, -10),
            $this->fixed(SignalInterface::GROUP_BEHAVIOUR, 8),
            $this->fixed(SignalInterface::GROUP_ACCOUNT, 6),
        ]);
        $result = $scorer->score($this->context());
        $this->assertEqualsWithDelta(0.0, $result->contentPoints, 0.01);
        $this->assertEqualsWithDelta(14.0, $result->itemScore, 0.01);
    }

    public function testTrustedMultiplierSparesAccountPoints()
    {
        $scorer = new Scorer([
            $this->fixed(SignalInterface::GROUP_CONTENT, 20),
            $this->fixed(SignalInterface::GROUP_ACCOUNT, 10),
        ]);
        $context = $this->context();
        $context->isTrusted = true;
        $this->assertEqualsWithDelta(20 * 0.3 + 10, $scorer->score($context)->itemScore, 0.01);
    }

    public function testNodeOwnThreadAndDampenerMultipliers()
    {
        $scorer = new Scorer([$this->fixed(SignalInterface::GROUP_BEHAVIOUR, 40)]);
        $context = $this->context(['nodeMultipliers' => "7=1.5\n9=0.5"]);
        $context->nodeId = 7;
        $this->assertEqualsWithDelta(60.0, $scorer->score($context)->itemScore, 0.01);

        $context->isOwnThread = true;
        $this->assertEqualsWithDelta(12.0, $scorer->score($context)->itemScore, 0.01);

        $context->isOwnThread = false;
        $context->isDampened = true;
        $this->assertEqualsWithDelta(30.0, $scorer->score($context)->itemScore, 0.01);
    }

    public function testScoreIsClampedAndBrokenSignalsAreSkipped()
    {
        $scorer = new Scorer([
            $this->fixed(SignalInterface::GROUP_CONTENT, 400),
            new FixedSignal('broken', SignalInterface::GROUP_CONTENT, 0, false, true),
        ]);
        $result = $scorer->score($this->context());
        $this->assertEqualsWithDelta(150.0, $result->itemScore, 0.01);
        $this->assertCount(1, $result->errors);
    }

    public function testUserScoreHalvesEachHalfLife()
    {
        $this->assertEqualsWithDelta(20.0, UserScore::decay(40, 24 * 3600, 24), 0.01);
        $this->assertEqualsWithDelta(10.0, UserScore::decay(40, 48 * 3600, 24), 0.01);
        $settings = new Settings();
        $this->assertEqualsWithDelta(20 + 15, UserScore::add(40, 0, 24 * 3600, 30, $settings), 0.01);
    }

    public function testScaleMapsPointsToZeroToHundred()
    {
        $this->assertSame(0, Scale::of(-5));
        $this->assertSame(16, Scale::of(10));
        $this->assertSame(40, Scale::of(25));
        $this->assertSame(70, Scale::of(43.75));
        $this->assertSame(100, Scale::of(62.5));
        $this->assertSame(100, Scale::of(150), 'capped at 100');
    }

    public function testLevelsForEachThreatLevel()
    {
        $this->assertSame([40, 70, 90], (new Settings())->lines());
        $this->assertSame([50, 85, 95], (new Settings(['threatLevel' => 'low']))->lines());
        $this->assertSame([30, 55, 80], (new Settings(['threatLevel' => 'high']))->lines());
        $this->assertSame([40, 70, 90], (new Settings(['threatLevel' => 'bogus']))->lines());

        $normal = new ActionLadder(new Settings());
        $this->assertSame(0, $normal->tierFor(24.6), 'score 39: OK');
        $this->assertSame(1, $normal->tierFor(25), 'score 40: Watch');
        $this->assertSame(1, $normal->tierFor(43.4), 'score 69: Watch');
        $this->assertSame(2, $normal->tierFor(43.75), 'score 70: Report');
        $this->assertSame(3, $normal->tierFor(56.25), 'score 90: Very high');
        $this->assertSame(3, $normal->tierFor(150));
        $this->assertSame(1, $normal->tierFor(3, true));

        $high = new ActionLadder(new Settings(['threatLevel' => 'high']));
        $this->assertSame(1, $high->tierFor(18.75));
        $this->assertSame(2, $high->tierFor(34.4));
        $this->assertSame(3, $high->tierFor(50));
        $low = new ActionLadder(new Settings(['threatLevel' => 'low']));
        $this->assertSame(1, $low->tierFor(43.75), 'score 70 is only Watch at Low');
    }

    public function testLinesStayOrderedAndInRange()
    {
        $this->assertSame([60, 61, 62], Scale::lines([60, 20, 10], 'normal'));
        $this->assertSame([98, 99, 100], Scale::lines([120, 130, 140], 'normal'));
        $this->assertSame([1, 2, 3], Scale::lines([5, 5, 5], 'high'));
    }

    public function testContainmentNeedsToBeSwitchedOn()
    {
        $off = new ActionLadder(new Settings());
        $this->assertSame(['report'], $off->actionsFor(3));
        $noGroup = new ActionLadder(new Settings(['containFromTier' => 3]));
        $this->assertSame(['report'], $noGroup->actionsFor(3));
        $on = new ActionLadder(new Settings(['containFromTier' => 3, 'quarantineGroupId' => 9]));
        $this->assertSame(['contain', 'report'], $on->actionsFor(3));
        $this->assertSame(['report'], $on->actionsFor(2));
        $this->assertSame([], $on->actionsFor(0));
    }

    public function testShadowIsTheDefaultMode()
    {
        $this->assertSame('shadow', (new Settings())->mode());
        $this->assertFalse((new ActionLadder(new Settings()))->isEnforcing());
        $this->assertSame('shadow', (new Settings(['mode' => 'bogus']))->mode());
    }

    public function testHighThreatOnlyMovesTheLines()
    {
        $s = new Settings(['threatLevel' => 'high']);
        $this->assertEqualsWithDelta(8.0, $s->float('repeatUrlPoints'), 0.01);
        $this->assertSame(3, $s->int('repeatUrlMinCount'));
        $this->assertSame(24, $s->int('halfLifeHours'));
        $this->assertEqualsWithDelta(0.3, $s->trustedMultiplier(), 0.01);
    }

    public function testCheckStrengthScalesOrSkipsASignal()
    {
        $signal = new FixedSignal('risky_host', SignalInterface::GROUP_CONTENT, 10);
        $context = function (array $values) {
            return new Context(new Settings($values), new ExtractResult(), 0);
        };
        $scorer = new Scorer([$signal]);
        $this->assertEqualsWithDelta(10.0, $scorer->score($context([]))->itemScore, 0.01, 'medium by default');
        $this->assertEqualsWithDelta(5.0, $scorer->score($context(['linkChecks' => ['risky_host' => 'low']]))->itemScore, 0.01);
        $this->assertEqualsWithDelta(15.0, $scorer->score($context(['linkChecks' => ['risky_host' => 'high']]))->itemScore, 0.01);
        $off = $scorer->score($context(['linkChecks' => ['risky_host' => 'off']]));
        $this->assertSame(0.0, (float) $off->itemScore);
        $this->assertSame([], $off->hits, 'an Off check is not even run');
        $this->assertEqualsWithDelta(10.0, $scorer->score($context(['repeatChecks' => ['risky_host' => 'off']]))->itemScore, 0.01,
            'strength is read from the option for the signal group');
    }

    public function testListAndIdParsing()
    {
        $s = new Settings(['denyDomains' => "Evil.TOP\n\n  bad.example. \r\n", 'trustedGroupIds' => '5, 7,x,0,7']);
        $this->assertSame(['evil.top' => true, 'bad.example' => true], $s->lineSet('denyDomains'));
        $this->assertSame([5, 7], $s->idList('trustedGroupIds'));
    }

    public function testOptionsXmlDefaultsMatchSettings()
    {
        $file = dirname(__DIR__) . '/src/addons/NSX/TrustGuard/_data/options.xml';
        $this->assertTrue(is_file($file), 'options.xml missing; run tools/build_data.py');
        $xml = simplexml_load_file($file);
        $seen = [];
        foreach ($xml->option as $option) {
            $key = lcfirst(substr((string) $option['option_id'], strlen('nsxTg')));
            $seen[$key] = true;
            $this->assertArrayHasKey($key, Settings::DEFAULTS, "Option $key has no default in Settings");
            $default = Settings::DEFAULTS[$key];
            $expected = is_array($default) ? json_encode($default) : (string) $default;
            $this->assertSame($expected, (string) $option->default_value, "Default for $key differs");
        }
        foreach (array_keys(Settings::DEFAULTS) as $key) {
            $this->assertArrayHasKey($key, $seen, "Setting $key has no ACP option");
        }
    }
}
