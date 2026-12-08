<?php
/**
 * Result of FakeDb::query(): only rowsAffected() is used.
 */

namespace NSX\TrustGuard\Tests\Support;

class FakeStatement
{
    private $affected;

    public function __construct($affected)
    {
        $this->affected = $affected;
    }

    public function rowsAffected()
    {
        return $this->affected;
    }
}
