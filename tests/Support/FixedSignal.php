<?php

namespace NSX\TrustGuard\Tests\Support;

use NSX\TrustGuard\Core\Context;
use NSX\TrustGuard\Core\Hit;
use NSX\TrustGuard\Core\SignalInterface;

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
