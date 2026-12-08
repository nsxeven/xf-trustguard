<?php
/**
 * Test bootstrap: autoloads the add-on's pure classes (no XenForo needed)
 * and provides a TestCase base. Under PHPUnit the real TestCase is used;
 * otherwise tests/MiniTestCase.php stands in for it.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

spl_autoload_register(function ($class) {
    $prefixes = [
        'NSX\\TrustGuard\\Tests\\' => __DIR__ . '/',
        'NSX\\TrustGuard\\' => dirname(__DIR__) . '/src/addons/NSX/TrustGuard/',
    ];
    foreach ($prefixes as $prefix => $dir) {
        if (strpos($class, $prefix) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

if (!class_exists('PHPUnit\Framework\TestCase')) {
    require __DIR__ . '/MiniTestCase.php';
    class_alias('NSX\TrustGuard\Tests\MiniTestCase', 'PHPUnit\Framework\TestCase');
}
