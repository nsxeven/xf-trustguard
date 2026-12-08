<?php

namespace NSX\TrustGuard\Tests;

use NSX\TrustGuard\Core\ActionLadder;
use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\ExtractResult;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\Scorer;
use NSX\TrustGuard\Core\Settings;
use NSX\TrustGuard\Core\SignalInterface;
use NSX\TrustGuard\Core\UserScore;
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

    public function testTiersNormalAndHeightened()
    {
        $normal = new ActionLadder(new Settings());
        $this->assertSame(0, $normal->tierFor(24.9));
        $this->assertSame(1, $normal->tierFor(25));
        $this->assertSame(2, $normal->tierFor(45));
        $this->assertSame(3, $normal->tierFor(65));
        $this->assertSame(4, $normal->tierFor(85));
        $this->assertSame(1, $normal->tierFor(3, true));

        $heightened = new ActionLadder(new Settings(['preset' => 'heightened']));
        $this->assertSame(1, $heightened->tierFor(18));
        $this->assertSame(2, $heightened->tierFor(35));
        $this->assertSame(3, $heightened->tierFor(50));
        $this->assertSame(4, $heightened->tierFor(70));
    }

    public function testContainmentNeedsToBeSwitchedOn()
    {
        $off = new ActionLadder(new Settings());
        $this->assertSame(['moderate', 'hold_links', 'alert'], $off->actionsFor(4));
        $on = new ActionLadder(new Settings(['containmentEnabled' => 1]));
        $this->assertSame(['moderate', 'hold_links', 'alert', 'contain'], $on->actionsFor(4));
        $this->assertSame([], $on->actionsFor(0));
    }

    public function testShadowIsTheDefaultMode()
    {
        $this->assertSame('shadow', (new Settings())->mode());
        $this->assertFalse((new ActionLadder(new Settings()))->isEnforcing());
        $this->assertSame('shadow', (new Settings(['mode' => 'bogus']))->mode());
    }

    public function testHeightenedPresetScalesWeightsAndCounts()
    {
        $s = new Settings(['preset' => 'heightened']);
        $this->assertEqualsWithDelta(12.0, $s->float('repeatUrlPoints'), 0.01);
        $this->assertSame(2, $s->int('repeatUrlMinCount'));
        $this->assertSame(2, $s->int('domainSpreadMinThreads'));
        $this->assertSame(72, $s->int('halfLifeHours'));
        $this->assertSame(4, $s->int('nearDuplicateDistance'));
        $this->assertEqualsWithDelta(100.0, $s->float('denyDomainPoints'), 0.01);
        $this->assertEqualsWithDelta(3.0, $s->float('allowCreditPoints'), 0.01);
        $this->assertEqualsWithDelta(0.5, $s->trustedMultiplier(), 0.01);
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
            $this->assertSame((string) Settings::DEFAULTS[$key], (string) $option->default_value, "Default for $key differs");
        }
        foreach (array_keys(Settings::DEFAULTS) as $key) {
            $this->assertArrayHasKey($key, $seen, "Setting $key has no ACP option");
        }
    }
}

/**
 * Test double: a signal that returns fixed points (or throws).
 */
class FixedSignal implements SignalInterface
{
    private $id;
    private $group;
    private $points;
    private $forces;
    private $throws;

    public function __construct($id, $group, $points, $forces = false, $throws = false)
    {
        $this->id = $id;
        $this->group = $group;
        $this->points = $points;
        $this->forces = $forces;
        $this->throws = $throws;
    }

    public function id()
    {
        return $this->id;
    }

    public function label()
    {
        return $this->id;
    }

    public function group()
    {
        return $this->group;
    }

    public function evaluate(Context $context)
    {
        if ($this->throws) {
            throw new \RuntimeException('boom');
        }
        return new Hit($this->points, 'fixed', $this->forces);
    }
}
