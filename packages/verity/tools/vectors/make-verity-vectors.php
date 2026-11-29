<?php

/*
 * Regenerates tests/verity-vectors.json from the PHP engine.
 * Run (from the repository root): php tools/vectors/make-verity-vectors.php [--check]
 * The JS verifier test (resources/js/tests) must reproduce every expected value.
 */
$verityWrite = function (string $path, string $json) use ($argv): void {
    if (in_array('--check', $argv, true)) {
        $same = is_file($path) && file_get_contents($path) === $json;
        fwrite($same ? STDOUT : STDERR, ($same ? 'unchanged: ' : 'DIFFERS: ').basename($path)."\n");
        exit($same ? 0 : 1);
    }
    file_put_contents($path, $json);
    echo 'wrote '.basename($path)."\n";
};

spl_autoload_register(function ($class) {
    if (str_starts_with($class, 'RaffleLabs\\Verity\\Engine\\')) {
        require __DIR__.'/../../src/Engine/'.substr($class, strlen('RaffleLabs\\Verity\\Engine\\')).'.php';
    }
});

use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\EntrySnapshot;
use RaffleLabs\Verity\Engine\Specs;

$draws = [];
$cases = [
    ['VTY-DEMO-0001', str_repeat('1f', 32), 1, 1, str_repeat('ab', 32)],
    ['VTY-DEMO-0002', '9f2c4e6a8b0d1f3e5a7c9e1b3d5f7a9c2e4b6d8f0a1c3e5b7d9f1a3c5e7b9d0f', 250, 3, 'a3f1c9e2b7d4085e6c1f9a2b3d4e5f60718293a4b5c6d7e8f9012a3b4c5d6e7f8'],
    ['VTY-DEMO-0003', hash('sha256', 'vector-3'), 7919, 5, hash('sha256', 'beacon-3')],
];
foreach (Specs::FROZEN as $spec) {
    foreach ($cases as [$ref, $seed, $n, $k, $beacon]) {
        $entries = [];
        for ($i = 1; $i <= $n; $i++) {
            $t = ($i * 37) % 100000 + 1; // non-contiguous ticket numbers
            $entries[] = ['ticket' => $t, 'owner' => EntrySnapshot::ownerTag('ORD-'.($i % 41))];
        }
        // VERITY-2 takes the beacon as bytes, so an odd-length hex string (VERITY-1 accepted one) is replaced.
        $beacon = $spec !== 'VERITY-1' && strlen($beacon) % 2 ? hash('sha256', $beacon) : $beacon;
        $r = Specs::run($spec, $ref, $seed, $entries, $beacon, $k);
        $draws[] = [
            'spec' => $spec, 'competition_ref' => $ref, 'server_seed' => $seed, 'beacon' => $beacon, 'winner_count' => $k,
            'entries' => $entries,
            'expected' => [
                'commitment' => $r['commitment'],
                'entries_hash' => $r['entries_hash'],
                'draw_seed' => $r['draw_seed'],
                'winning_tickets' => array_column($r['winners'], 'ticket'),
                'winning_index' => array_column($r['winners'], 'index'),
            ],
        ];
    }
}

$instant = [];
foreach (Specs::FROZEN as $spec) {
    foreach ([['VTY-DEMO-0001', str_repeat('1f', 32), 100, [['prize' => 'p1', 'quantity' => 3], ['prize' => 'p2', 'quantity' => 10]]],
        ['VTY-DEMO-0004', hash('sha256', 'iw'), 20, [['prize' => 'all', 'quantity' => 20]]],
        ['VTY-DEMO-0005', hash('sha256', 'iw-big'), 999999, [['prize' => 'top', 'quantity' => 1], ['prize' => 'mid', 'quantity' => 25], ['prize' => 'low', 'quantity' => 200]]]] as [$ref, $seed, $max, $prizes]) {
        $t = Specs::allocate($spec, $ref, $seed, $max, $prizes);
        $instant[] = ['spec' => $spec, 'table_hash' => Specs::tableHash($spec, $ref, $t, $max), 'competition_ref' => $ref, 'server_seed' => $seed, 'max_tickets' => $max, 'prizes' => $prizes,
            'expected' => array_map(fn ($r) => [$r['ticket'], $r['prize']], $t)];
    }
}

// drand quicknet rounds as published by the network (https://api.drand.sh/<chain>/public/<round>),
// plus tampered copies that must fail. Expected results come from src/Engine/Drand.php.
$real = [
    [1, '1466a6cd24e327188770752f6134001c64d6efcc590ccc26b721611ad96f165a', 'b55e7cb2d5c613ee0b2e28d6750aabbb78c39dcc96bd9d38c2c2e12198df95571de8e8e402a0cc48871c7089a2b3af4b'],
    [1000, 'fe290beca10872ef2fb164d2aa4442de4566183ec51c56ff3cd603d930e54fdd', 'b44679b9a59af2ec876b1a6b1ad52ea9b1615fc3982b19576350f93447cb1125e342b73a8dd2bacbe47e4b6b63ed5e39'],
    [5000000, '4c6c26dc9b7f65728845b67eb8d3c4a5f0f6c5f582de936df22bea654e68d4a9', 'a597f735255263bf239b481d8065e0ef91eed416290da51e3ee6f128a9be29b4429525552c32fbbdb0dee406743a863b'],
];
$flip = fn (string $hex, int $i) => substr($hex, 0, $i).dechex(hexdec($hex[$i]) ^ 1).substr($hex, $i + 1);
$cases = [];
foreach ($real as [$round, $rand, $sig]) {
    $cases[] = ['label' => "round {$round}", 'round' => $round, 'randomness' => $rand, 'signature' => $sig];
}
[$round, $rand, $sig] = $real[1];
$forged = $flip($sig, 60);
$cases[] = ['label' => 'signature reused for another round', 'round' => $round + 1, 'randomness' => $rand, 'signature' => $sig];
$cases[] = ['label' => 'randomness swapped', 'round' => $round, 'randomness' => $real[0][1], 'signature' => $sig];
$cases[] = ['label' => 'forged signature (hash matches)', 'round' => $round, 'randomness' => hash('sha256', hex2bin($forged)), 'signature' => $forged];
$cases[] = ['label' => 'not a point', 'round' => $round, 'randomness' => hash('sha256', str_repeat("\x80", 48)), 'signature' => '80'.str_repeat('00', 47)];
foreach ($cases as &$c) {
    $c['valid'] = Drand::verifyRound($c['round'], $c['randomness'], $c['signature'])['valid'];
}
unset($c);
foreach (array_slice($cases, 0, 3) as $c) {
    if (! $c['valid']) {
        fwrite(STDERR, "Real drand {$c['label']} did not verify â€” refusing to write vectors.\n");
        exit(1);
    }
}

$verityWrite(__DIR__.'/../../tests/Fixtures/verity-vectors.json', json_encode(['specs' => Specs::FROZEN, 'draws' => $draws, 'instant' => $instant, 'drand' => $cases], JSON_UNESCAPED_SLASHES));
echo 'Wrote '.count($draws).' draw vectors, '.count($instant).' instant-win vectors and '.count($cases)." drand vectors\n";
