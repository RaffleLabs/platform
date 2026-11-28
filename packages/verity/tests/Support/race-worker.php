<?php

/**
 * One contender in a race (tests/Feature/ConcurrencyTest.php). Boots its own Laravel application with the
 * package, on the database the test made (a SQLite file, or MySQL), waits for the start signal so every
 * worker goes at once, does one thing, and prints the outcome as JSON. Run as its own PHP process, so the
 * workers really are concurrent: they share nothing but the database.
 *
 *   php race-worker.php <spec.json>
 *   spec: {connection, app_key, seed_key, pepper, go_file, ready_file, action: play|play_next|add_label, entry?, competition?, owner?, label?}
 */

use Orchestra\Testbench\Foundation\Application;
use RaffleLabs\Verity\VerityEngine;
use RaffleLabs\Verity\VerityServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$spec = json_decode((string) file_get_contents($argv[1]), true);

$app = Application::create(basePath: null, options: ['extra' => ['providers' => [VerityServiceProvider::class], 'dont-discover' => ['*']], 'load_environment_variables' => false]);
$app['config']->set('app.key', $spec['app_key']);
$app['config']->set('database.default', 'race');
$app['config']->set('database.connections.race', $spec['connection']);
$app['config']->set('cache.default', 'array');
$app['config']->set('mail.default', 'array');
$app['config']->set('verity.beacon', 'local');
$app['config']->set('verity.seed_key', $spec['seed_key']);
$app['config']->set('verity.owner_pepper', $spec['pepper']);
$app['db']->purge();

$verity = $app->make(VerityEngine::class);
$app['db']->connection()->getPdo(); // connect before the start, so the race is the work and not the boot
touch($spec['ready_file']);

$deadline = microtime(true) + 30;
while (! file_exists($spec['go_file']) && microtime(true) < $deadline) {
    usleep(500);
}

$out = ['pid' => getmypid()];
try {
    $out += match ($spec['action']) {
        'play' => ['result' => $verity->play((int) $spec['entry'])],
        'play_next' => ['result' => $verity->playNext((string) $spec['competition'], (string) $spec['owner'])],
        'add_label' => ['result' => ['group' => $verity->addEntries((string) $spec['competition'], (string) $spec['owner'], 1, ['label' => $spec['label']])->reference]],
    };
    $out['ok'] = true;
} catch (Throwable $e) {
    $out += ['ok' => false, 'error' => get_class($e), 'message' => mb_substr($e->getMessage(), 0, 300)];
}
echo json_encode($out), "\n";
