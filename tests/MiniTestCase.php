<?php
/**
 * Minimal stand-in for PHPUnit's TestCase, so the tests run on a bare PHP
 * install with `php tests/run.php`. Implements only the assertions used here.
 */

namespace NSX\TrustGuard\Tests;

class MiniTestCase
{
    public static $assertions = 0;

    protected function setUp()
    {
    }

    public function assertTrue($value, $message = '')
    {
        $this->check($value === true, $message ?: 'Expected true, got ' . var_export($value, true));
    }

    public function assertFalse($value, $message = '')
    {
        $this->check($value === false, $message ?: 'Expected false, got ' . var_export($value, true));
    }

    public function assertNull($value, $message = '')
    {
        $this->check($value === null, $message ?: 'Expected null, got ' . var_export($value, true));
    }

    public function assertNotNull($value, $message = '')
    {
        $this->check($value !== null, $message ?: 'Expected a value, got null');
    }

    public function assertSame($expected, $actual, $message = '')
    {
        $this->check($expected === $actual, $message ?: sprintf(
            'Expected %s, got %s',
            var_export($expected, true),
            var_export($actual, true)
        ));
    }

    public function assertEqualsWithDelta($expected, $actual, $delta, $message = '')
    {
        $this->check(abs($expected - $actual) <= $delta, $message ?: "Expected $expected (+/- $delta), got $actual");
    }

    public function assertGreaterThanOrEqual($minimum, $actual, $message = '')
    {
        $this->check($actual >= $minimum, $message ?: "Expected >= $minimum, got $actual");
    }

    public function assertLessThanOrEqual($maximum, $actual, $message = '')
    {
        $this->check($actual <= $maximum, $message ?: "Expected <= $maximum, got $actual");
    }

    public function assertGreaterThan($minimum, $actual, $message = '')
    {
        $this->check($actual > $minimum, $message ?: "Expected > $minimum, got $actual");
    }

    public function assertNotContains($needle, array $haystack, $message = '')
    {
        $this->check(!in_array($needle, $haystack, true), $message ?: "Unexpected value $needle");
    }

    public function assertContains($needle, array $haystack, $message = '')
    {
        $this->check(in_array($needle, $haystack, true), $message ?: "Missing value $needle");
    }

    public function assertLessThan($maximum, $actual, $message = '')
    {
        $this->check($actual < $maximum, $message ?: "Expected < $maximum, got $actual");
    }

    public function assertArrayHasKey($key, array $array, $message = '')
    {
        $this->check(array_key_exists($key, $array), $message ?: "Missing key $key in [" . implode(', ', array_keys($array)) . ']');
    }

    public function assertArrayNotHasKey($key, array $array, $message = '')
    {
        $this->check(!array_key_exists($key, $array), $message ?: "Unexpected key $key");
    }

    public function assertCount($expected, $countable, $message = '')
    {
        $this->check(count($countable) === $expected, $message ?: "Expected count $expected, got " . count($countable));
    }

    /**
     * Run every public test* method on a fresh instance.
     *
     * @return array [passed, failures]
     */
    public static function runAll($class)
    {
        $passed = 0;
        $failures = [];
        foreach (get_class_methods($class) as $method) {
            if (strpos($method, 'test') !== 0) {
                continue;
            }
            $test = new $class();
            try {
                $test->setUp();
                $test->$method();
                $passed++;
            } catch (\Throwable $e) {
                $failures[] = "$class::$method\n    " . $e->getMessage()
                    . ($e instanceof AssertionFailed ? '' : "\n    at " . $e->getFile() . ':' . $e->getLine());
            }
        }
        return [$passed, $failures];
    }

    private function check($ok, $message)
    {
        self::$assertions++;
        if (!$ok) {
            throw new AssertionFailed($message);
        }
    }
}

class AssertionFailed extends \Exception
{
}
