<?php
/**
 * Where the time goes on a link-free post (the ~70% case).
 *
 *   php bench/breakdown.php [iterations=20000]
 *
 * Times the three steps Service\Checker runs for every post, separately:
 * building Settings from the option values, building the Engine (link
 * extractor + signal registry), and Engine::prepare() on a typical
 * link-free reply. Prints JSON.
 */

namespace NSX\TrustGuard\Bench;

use NSX\TrustGuard\Core\Draft;
use NSX\TrustGuard\Core\Engine;
use NSX\TrustGuard\Core\Hasher;
use NSX\TrustGuard\Core\Settings;

require dirname(__DIR__) . '/tests/bootstrap.php';
require __DIR__ . '/Corpus.php';

$n = isset($argv[1]) ? (int) $argv[1] : 20000;
$corpus = new Corpus(42);
$messages = [];
for ($i = 0; $i < 1000; $i++) {
    $messages[] = $corpus->plain()['message'];
}
$values = ['mode' => Settings::MODE_SHADOW];

function median(array $a)
{
    sort($a);
    return $a[(int) (count($a) / 2)];
}

$steps = ['settings' => [], 'engine' => [], 'prepare' => [], 'total' => []];
for ($i = 0; $i < $n + 1000; $i++) {
    $draft = new Draft();
    $draft->message = $messages[$i % 1000];
    $t0 = hrtime(true);
    $settings = new Settings($values);
    $t1 = hrtime(true);
    $engine = new Engine($settings, new Hasher('kkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk'), ['f95zone.to']);
    $t2 = hrtime(true);
    $prepared = $engine->prepare($draft);
    $t3 = hrtime(true);
    if ($prepared) {
        fwrite(STDERR, "unexpected link in plain message\n");
    }
    if ($i >= 1000) {
        $steps['settings'][] = $t1 - $t0;
        $steps['engine'][] = $t2 - $t1;
        $steps['prepare'][] = $t3 - $t2;
        $steps['total'][] = $t3 - $t0;
    }
}

$out = ['php' => PHP_VERSION, 'iterations' => $n, 'median_us' => []];
foreach ($steps as $step => $values) {
    $out['median_us'][$step] = round(median($values) / 1000, 1);
}
echo json_encode($out, JSON_PRETTY_PRINT), "\n";
