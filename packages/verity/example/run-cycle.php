<?php

/*
 * The full cycle on the LIVE drand network, in a minimal host application:
 *
 *   publish → orders paid and fulfilled (+ a postal and a free entry) → instant wins played → close
 *   (entries frozen, a future drand round committed) → draw on that round once it is out (BLS-verified)
 *   → a winner forfeited and redrawn under protocol R2 on a second future round → the public record
 *   verified independently in PHP, JavaScript and Python.
 *
 *   php example/run-cycle.php [--no-redraw] [--entries=40] [--tsa=https://freetsa.org/tsr] [--python=python]
 *
 * Needs network access to the drand relays, PHP with ext-gmp, Node 20+ and Python 3.12+ (py_ecc 8.0.0 for the
 * Python BLS check; without it Python reports the BLS check as SKIP). Takes about three minutes: it waits for
 * real rounds. Output: example/out/<ref>.json (the record, with its audit events) and a summary.
 * The host is a Laravel 12 app made by orchestra/testbench (the package's dev dependency) with the package
 * and example/host/ registered, on a fresh SQLite file: what a real host does in its own app.
 */

use Example\Host\Checkout;
use Example\Host\HostServiceProvider;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;
use Orchestra\Testbench\Foundation\Application;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Facades\Verity;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Models\Winner;
use RaffleLabs\Verity\Support\DrawReverify;
use RaffleLabs\Verity\Support\Invariants;
use RaffleLabs\Verity\Verifier\RecordVerifier;
use RaffleLabs\Verity\VerityServiceProvider;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
foreach (['Checkout', 'HostServiceProvider'] as $class) {
    require_once __DIR__."/host/{$class}.php";
}

$opt = getopt('', ['no-redraw', 'entries:', 'tsa:', 'python:']);
$redraw = ! isset($opt['no-redraw']);
$orders = max(5, (int) ($opt['entries'] ?? 40));
$python = (string) ($opt['python'] ?? 'python');
@mkdir(__DIR__.'/storage', 0777, true);
@mkdir(__DIR__.'/out', 0777, true);
$db = __DIR__.'/storage/cycle.sqlite';
@unlink($db);
touch($db);

$say = fn (string $s) => print '['.gmdate('H:i:s')."] {$s}\n";
$key = fn () => 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));

$app = Application::create(basePath: null, options: ['extra' => ['providers' => [VerityServiceProvider::class, HostServiceProvider::class], 'dont-discover' => ['*']], 'load_environment_variables' => false]);
(function ($app) use ($db, $key, $opt) {
    $app['config']->set('app.key', $key());
    $app['config']->set('database.default', 'cycle');
    $app['config']->set('database.connections.cycle', ['driver' => 'sqlite', 'database' => $db, 'prefix' => '', 'foreign_key_constraints' => true]);
    $app['config']->set('mail.default', 'log');
    $app['config']->set('cache.default', 'array');
    // The settings a live site has: drand, the clock check on, its own seed key and pepper.
    $app['config']->set('verity.beacon', 'drand');
    $app['config']->set('verity.drand.clock_check_at_close', true);
    $app['config']->set('verity.seed_key', $key());
    $app['config']->set('verity.owner_pepper', bin2hex(random_bytes(32)));
    $app['config']->set('verity.anchor_log', dirname($db).'/anchors.log');
    $app['config']->set('verity.tsa_url', (string) ($opt['tsa'] ?? ''));
    $app['db']->purge();
})($app);

Artisan::call('migrate', ['--force' => true]);
$say('Migrated: the engine tables (verity_*) and the host\'s own host_orders.');

$wait = function (int $until, string $why) use ($say) {
    $say('Waiting '.max(0, $until - time())."s for {$why}…");
    while (time() < $until) {
        usleep(500_000);
    }
};
$due = function () {
    Artisan::call('verity:process-due');

    return trim(Artisan::output());
};

// 1. Publish. Closing in ~45 s; the draw's drand round is fixed now: the first round 60 s after the close.
$closes = now()->addSeconds(45)->startOfSecond();
$c = Verity::publish(
    ['title' => 'Example cycle', 'max_tickets' => 5000, 'ticket_price_pence' => 200, 'closes_at' => $closes, 'max_per_person' => 50],
    [['name' => 'First prize', 'value_pence' => 100_000], ['name' => 'Second prize', 'value_pence' => 25_000], ['name' => 'Third prize', 'value_pence' => 5_000]],
    [['name' => 'Instant 5', 'quantity' => 40, 'value_pence' => 500], ['name' => 'Instant 50', 'quantity' => 3, 'value_pence' => 5000]],
);
$say("Published {$c->ref} ({$c->spec}): commitment {$c->commitment}, planned drand round {$c->beacon_planned_round}, closes {$closes->toIso8601String()}.");

// 2. Entries: the host's orders, paid and fulfilled (a retried webhook allocates nothing twice), a postal and a free entry.
$n = 0;
for ($i = 1; $i <= $orders; $i++) {
    $id = Checkout::placeOrder(1000 + $i % 12, $c->ref, 1 + $i % 5);
    $ref = Checkout::fulfil($id);
    Checkout::fulfil($id); // the webhook again: the same group, nothing more
    $n++;
}
Checkout::postal(5000, $c->ref);
Verity::addEntries($c, 'customer:5001', 2, ['source' => 'free']);
$sold = (int) Competition::query()->find($c->id)?->tickets_sold;
$say("{$n} orders fulfilled, 1 postal and 2 free entries: {$sold} entries.");

// 3. Instant wins: one customer plays all their entries (the outcome was fixed at publish).
$played = 0;
while ($r = Verity::playNext($c, 'customer:1001')) {
    $played++;
}
$say("customer:1001 played {$played} entries.");

// 4. Close (the scheduler's job): drand's latest round is read from the network, the entries frozen, a future round committed.
$wait($closes->getTimestamp() + 1, 'the closing time');
$say('verity:process-due → '.str_replace("\n", ' | ', $due()));
$c = Competition::query()->findOrFail($c->id);
$say("Closed: {$c->entries_count} entries, entries hash {$c->entries_hash}, drand round {$c->beacon_round}".($c->beacon_late ? ' (late)' : '').'.');

// 5. Draw once the committed round is out (verity:process-due, every minute on a real site).
$wait(Drand::roundTime((int) $c->beacon_round) + 2, "drand round {$c->beacon_round}");
for ($try = 0; $try < 20 && Competition::query()->find($c->id)?->status !== 'drawn'; $try++) {
    $say('verity:process-due → '.str_replace("\n", ' | ', $due()));
    if (Competition::query()->find($c->id)?->status !== 'drawn') {
        sleep(3);
    }
}
$c = Competition::query()->findOrFail($c->id);
if ($c->status !== 'drawn') {
    $say("FAILED: {$c->ref} is {$c->status}.");
    exit(1);
}
$say("Drawn on drand round {$c->beacon_round} (randomness {$c->beacon_randomness}); winning tickets: ".implode(', ', $c->winners()->where('type', 'main')->orderBy('position')->get()->map(fn ($w) => $w->entry->number)->all()).'.');

// 6. A winner forfeited by the host (say, their prize claim failed): redrawn under R2 on a round still in the future.
if ($redraw) {
    $first = Winner::query()->where('competition_id', $c->id)->where('type', 'main')->where('position', 1)->firstOrFail();
    $r = Verity::redraw($first, 'The winner did not complete the host\'s ID check', 'operator:1', 'operator:2');
    $say("Redraw {$r->number} scheduled: forfeit {$r->forfeit_hash}, eligible {$r->eligible_count}, drand round {$r->beacon_round}.");
    $wait(Drand::roundTime((int) $r->beacon_round) + 2, "drand round {$r->beacon_round}");
    for ($try = 0; $try < 20 && ! $r->fresh()?->isDone(); $try++) {
        $say('verity:process-due → '.str_replace("\n", ' | ', $due()));
        if (! $r->fresh()?->isDone()) {
            sleep(3);
        }
    }
    $r = $r->fresh();
    $say("Redrawn: ticket {$r?->winning_ticket} on round {$r?->beacon_round}.");
}

foreach (HostServiceProvider::$log as $line) {
    $say("host listener: {$line}");
}

// 7. Verify. First the server's own checks, then the public record, three times, independently.
Artisan::call('verity:anchor', ['--local' => true]);
$problems = DrawReverify::problems($c->fresh() ?? $c, true);
$say('Server re-verification (DrawReverify, BLS): '.($problems ? 'FAILED: '.implode('; ', $problems) : 'ok'));
$failing = array_filter(Invariants::run(null, true), fn ($row) => ! $row['ok']);
$say('verity:invariants: '.($failing ? 'FAILED: '.implode('; ', array_column($failing, 'detail')) : 'all '.count(Invariants::CHECKS).' pass'));

$record = Verity::verification($c->ref);
$file = __DIR__."/out/{$c->ref}.json";
file_put_contents($file, json_encode(['data' => $record], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
$say('Published record: '.$file);

$results = [];
$rows = RecordVerifier::verify($record, true);
$results['PHP'] = ! RecordVerifier::failed($rows);
$say('PHP verifier: '.($results['PHP'] ? 'ok' : 'FAILED').' ('.count(array_filter($rows, fn ($x) => $x[0] === 'PASS')).' checks passed)');

$run = function (array $cmd, ?string $cwd = null) {
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    $out = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

    return [proc_close($p), $out];
};
[$code, $out] = $run(['node', __DIR__.'/verify-js.mjs', $file]);
$results['JS'] = $code === 0;
$say('JavaScript verifier: '.trim((string) strrchr(trim($out), "\n") ?: trim($out)));

[$code, $out] = $run([$python, '-m', 'verity_ref', 'verify', $file], $root.'/verifiers/python');
$results['Python'] = $code === 0;
preg_match('/^\d+ verified.*$/m', $out, $m);
$say('Python verifier: '.($m[0] ?? trim($out)).(str_contains($out, 'SKIP') && str_contains($out, 'BLS') ? ' (BLS skipped: py_ecc not installed)' : ''));
file_put_contents(__DIR__."/out/{$c->ref}.python.txt", $out);

$ok = ! $problems && ! $failing && ! in_array(false, $results, true);
$say($ok ? "CYCLE OK: {$c->ref} drawn on live drand round {$c->beacon_round} and verified in PHP, JavaScript and Python." : 'CYCLE FAILED.');
exit($ok ? 0 : 1);
