<?php
/**
 * Standalone test runner: php tests/run.php
 *
 * Runs every tests/*Test.php class with MiniTestCase. With PHPUnit
 * installed you can instead run: phpunit --bootstrap tests/bootstrap.php tests
 */

require __DIR__ . '/bootstrap.php';

use NSX\TrustGuard\Tests\MiniTestCase;

$files = glob(__DIR__ . '/*Test.php');
sort($files);

$passed = 0;
$failures = [];
foreach ($files as $file) {
    require_once $file;
    $class = 'NSX\\TrustGuard\\Tests\\' . basename($file, '.php');
    list($ok, $failed) = MiniTestCase::runAll($class);
    $passed += $ok;
    $failures = array_merge($failures, $failed);
    printf("%-28s %d passed, %d failed\n", basename($file, '.php'), $ok, count($failed));
}

echo "\n";
foreach ($failures as $failure) {
    echo "FAIL $failure\n\n";
}
printf(
    "Tests: %d, passed: %d, failed: %d, assertions: %d (PHP %s)\n",
    $passed + count($failures),
    $passed,
    count($failures),
    MiniTestCase::$assertions,
    PHP_VERSION
);
exit($failures ? 1 : 0);
