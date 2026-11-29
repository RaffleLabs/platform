<?php

/*
 * Writes docs/verity/test-vectors.json: known-answer cases for both specs, from the PHP engine.
 * Run (from the repository root): php tools/vectors/make-verity-test-vectors.php [--check]
 * Every implementation (PHP, the browser verifier, verifiers/python) must reproduce every case;
 * tests/Unit/TestVectorsTest.php, resources/js/tests/verity-vectors.test.mjs and the Python
 * verifier's tests check them. The format is described in the file's "format" field.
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
use RaffleLabs\Verity\Engine\HmacDrbg;
use RaffleLabs\Verity\Engine\RedrawR2;
use RaffleLabs\Verity\Engine\Sampler;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;

$seed = fn (string $label) => hash('sha256', 'verity-test-vector|seed|'.$label);
$beacon = fn (string $label) => hash('sha256', 'verity-test-vector|beacon|'.$label);

/** Entries from a generator rule (so large cases stay small in JSON). */
function generated(array $g): array
{
    $out = [];
    for ($i = 0; $i < $g['count']; $i++) {
        $out[] = ['ticket' => $g['ticket_start'] + $i * $g['ticket_step'], 'owner' => EntrySnapshot::ownerTag('ORD-'.($i % $g['owner_mod']))];
    }

    return $out;
}

$cases = [];
$add = function (array $case) use (&$cases) {
    $case['id'] = sprintf('%03d-%s', count($cases) + 1, $case['id']);
    $cases[] = $case;
};

// 1. HMAC_DRBG: several requests in a row from one instance.
foreach ([
    ['drbg-empty-personalisation', str_repeat('00', 32), '', '', [32, 1, 6, 64, 3]],
    ['drbg-main-shape', $seed('d1'), $beacon('d1').hash('sha256', 'eh'), bin2hex('VERITY-2|main|VTY-VEC-001'), [1, 2, 3, 4, 5, 6]],
    ['drbg-long-request', $seed('d2'), 'abcd', bin2hex('p'), [65536, 33]],
] as [$id, $e, $n, $p, $requests]) {
    $d = new HmacDrbg(hex2bin($e), hex2bin($n), hex2bin($p));
    $outs = array_map(fn ($r) => $r > 64 ? hash('sha256', $d->generate($r)) : bin2hex($d->generate($r)), $requests);
    $add(['id' => $id, 'kind' => 'drbg', 'entropy_input' => $e, 'nonce' => $n, 'personalization_string' => $p, 'requests' => $requests,
        'expected' => ['outputs' => $outs, 'note' => 'requests over 64 bytes are given as the SHA-256 of the output']]);
}

// 2. The Simple Discard sampler: successive below(n) calls on one stream.
foreach ([[1], [2], [3], [7], [100], [1113], [2140], [65537], [999999], [Sampler::MAX_N], [2, 3, 4, 5, 255, 256, 257, 65535, 65536]] as $ns) {
    $label = implode('-', $ns);
    $d = new HmacDrbg(hash('sha256', 'sampler|'.$label, true), 'nonce', 'sampler');
    $vals = [];
    foreach (array_merge(...array_fill(0, $ns === [1] ? 3 : 8, $ns)) as $n) {
        $s = Sampler::below($d, $n);
        $vals[] = [$n, $s['value'], $s['discarded']];
    }
    $add(['id' => 'below-'.(count($ns) > 1 ? 'mixed' : $label), 'kind' => 'below', 'entropy_input' => hash('sha256', 'sampler|'.$label),
        'nonce' => bin2hex('nonce'), 'personalization_string' => bin2hex('sampler'), 'ns' => array_column($vals, 0),
        'expected' => ['values' => array_column($vals, 1), 'discarded' => array_column($vals, 2)]]);
}

// 3. Forward Fisher–Yates prefixes.
foreach ([[1, 1], [5, 5], [10, 3], [52, 52], [1113, 25], [999999, 10]] as [$n, $k]) {
    $d = new HmacDrbg(hash('sha256', "fy|{$n}|{$k}", true), '', 'shuffle');
    $add(['id' => "firstk-{$n}-{$k}", 'kind' => 'first_k', 'entropy_input' => hash('sha256', "fy|{$n}|{$k}"), 'nonce' => '',
        'personalization_string' => bin2hex('shuffle'), 'n' => $n, 'k' => $k, 'expected' => ['values' => array_column(Sampler::firstK($d, $n, $k), 'value')]]);
}

// 4. Owner tags, commitments and entries hashes.
foreach (['ORD-ABCDEFGH', 'ORD-00000001', 'POSTAL-1'] as $ref) {
    $add(['id' => 'owner-tag', 'kind' => 'owner_tag', 'order_reference' => $ref, 'expected' => ['owner_tag' => EntrySnapshot::ownerTag($ref)]]);
}
$add(['id' => 'commitment', 'kind' => 'commitment', 'server_seed' => $seed('c'), 'expected' => ['commitment' => Verity::commitment($seed('c'))]]);
foreach (Specs::FROZEN as $spec) {
    $add(['id' => "entries-hash-empty-{$spec}", 'kind' => 'entries_hash', 'spec' => $spec, 'competition_ref' => 'VTY-EMPTY', 'entries' => [],
        'expected' => ['entries_hash' => Specs::entriesHash($spec, 'VTY-EMPTY', [])]]);
    $unsorted = [['ticket' => 30, 'owner' => 'ab'], ['ticket' => 2, 'owner' => '0f'], ['ticket' => 11, 'owner' => 'ab']];
    $add(['id' => "entries-hash-unsorted-{$spec}", 'kind' => 'entries_hash', 'spec' => $spec, 'competition_ref' => 'VTY-SORT', 'entries' => $unsorted,
        'expected' => ['entries_hash' => Specs::entriesHash($spec, 'VTY-SORT', $unsorted)]]);
}

// 5. Draws, both specs: edge sizes, multi-winner, redraws (k then k+1).
$draws = [
    ['one-entry', 1, 1], ['two-entries-one-winner', 2, 1], ['two-entries-two-winners', 2, 2], ['three-entries-three-winners', 3, 3],
    ['seven', 7, 3], ['hundred', 100, 1], ['n-1113', 1113, 3], ['n-2140', 2140, 5], ['n-65537', 65537, 2], ['n-999999', 999999, 1],
    ['all-win', 40, 40],
];
foreach (Specs::FROZEN as $spec) {
    foreach ($draws as [$id, $n, $k]) {
        $g = ['count' => $n, 'ticket_start' => 1 + ($n % 5), 'ticket_step' => $n > 100000 ? 1 : 3, 'owner_mod' => 97];
        $ref = 'VTY-VEC-'.strtoupper(substr(md5($id), 0, 6));
        $r = Specs::run($spec, $ref, $seed($id), generated($g), $beacon($id), $k);
        $add(['id' => "draw-{$id}-{$spec}", 'kind' => 'draw', 'spec' => $spec, 'competition_ref' => $ref, 'server_seed' => $seed($id),
            'beacon_randomness' => $beacon($id), 'winner_count' => $k, 'entries_generator' => $g,
            'expected' => ['commitment' => $r['commitment'], 'entries_hash' => $r['entries_hash'], 'draw_seed' => $r['draw_seed'],
                'winning_tickets' => array_column($r['winners'], 'ticket'), 'winning_index' => array_column($r['winners'], 'index')]]);
    }
    foreach ([['redraw-small', 10, 2], ['redraw-large', 5000, 1]] as [$id, $n, $k]) {
        $g = ['count' => $n, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 13];
        $ref = 'VTY-VEC-'.strtoupper(substr(md5($id), 0, 6));
        $before = Specs::run($spec, $ref, $seed($id), generated($g), $beacon($id), $k);
        $after = Specs::run($spec, $ref, $seed($id), generated($g), $beacon($id), $k + 1);
        $add(['id' => "{$id}-{$spec}", 'kind' => 'redraw', 'spec' => $spec, 'competition_ref' => $ref, 'server_seed' => $seed($id),
            'beacon_randomness' => $beacon($id), 'winner_count' => $k, 'entries_generator' => $g,
            'expected' => ['winning_tickets' => array_column($before['winners'], 'ticket'), 'redraw_ticket' => end($after['winners'])['ticket'],
                'draw_seed' => $before['draw_seed']]]);
    }
}

// 6. Instant-win tables, both specs.
$tables = [
    ['tiny', 10, [['prize' => 'p1', 'quantity' => 1]]],
    ['every-ticket', 20, [['prize' => 'p1', 'quantity' => 5], ['prize' => 'p2', 'quantity' => 15]]],
    ['tiers', 2000, [['prize' => 'p1', 'quantity' => 1], ['prize' => 'p2', 'quantity' => 10], ['prize' => 'p3', 'quantity' => 100]]],
    ['zero-quantity-tier', 500, [['prize' => 'p1', 'quantity' => 0], ['prize' => 'p2', 'quantity' => 4]]],
    ['million', 999999, [['prize' => 'p1', 'quantity' => 3], ['prize' => 'p2', 'quantity' => 50]]],
];
foreach (Specs::FROZEN as $spec) {
    foreach ($tables as [$id, $max, $prizes]) {
        $ref = 'VTY-IW-'.strtoupper(substr(md5($id), 0, 6));
        $t = Specs::allocate($spec, $ref, $seed('iw-'.$id), $max, $prizes);
        $add(['id' => "instant-{$id}-{$spec}", 'kind' => 'instant_table', 'spec' => $spec, 'competition_ref' => $ref, 'server_seed' => $seed('iw-'.$id),
            'max_tickets' => $max, 'prizes' => $prizes,
            'expected' => ['table' => array_map(fn ($r) => [$r['ticket'], $r['prize'], $r['slot']], $t), 'instant_table_hash' => Specs::tableHash($spec, $ref, $t, $max)]]);
    }
}

// 7. Inputs every implementation must refuse.
$errors = [
    ['no-entries', fn ($s) => Specs::run($s, 'VTY-ERR', $seed('e'), [], $beacon('e'), 1), ['entries' => [], 'winner_count' => 1]],
    ['more-winners-than-entries', fn ($s) => Specs::run($s, 'VTY-ERR', $seed('e'), [['ticket' => 1, 'owner' => 'ab']], $beacon('e'), 2), ['entries' => [['ticket' => 1, 'owner' => 'ab']], 'winner_count' => 2]],
    ['duplicate-ticket', fn ($s) => Specs::run($s, 'VTY-ERR', $seed('e'), [['ticket' => 1, 'owner' => 'ab'], ['ticket' => 1, 'owner' => 'cd']], $beacon('e'), 1), ['entries' => [['ticket' => 1, 'owner' => 'ab'], ['ticket' => 1, 'owner' => 'cd']], 'winner_count' => 1]],
    ['ticket-zero', fn ($s) => Specs::run($s, 'VTY-ERR', $seed('e'), [['ticket' => 0, 'owner' => 'ab']], $beacon('e'), 1), ['entries' => [['ticket' => 0, 'owner' => 'ab']], 'winner_count' => 1]],
    ['owner-with-separator', fn ($s) => Specs::run($s, 'VTY-ERR', $seed('e'), [['ticket' => 1, 'owner' => 'ab|c']], $beacon('e'), 1), ['entries' => [['ticket' => 1, 'owner' => 'ab|c']], 'winner_count' => 1]],
];
foreach (Specs::FROZEN as $spec) {
    foreach ($errors as [$id, $f, $input]) {
        try {
            $f($spec);
            fwrite(STDERR, "{$id} ({$spec}) was accepted\n");
            exit(1);
        } catch (VerityException) {
            $add(['id' => "error-{$id}-{$spec}", 'kind' => 'draw', 'spec' => $spec, 'competition_ref' => 'VTY-ERR', 'server_seed' => $seed('e'),
                'beacon_randomness' => $beacon('e')] + $input + ['expected' => ['error' => true]]);
        }
    }
}
try {
    Specs::run('VERITY-2', 'VTY-ERR', $seed('e'), [['ticket' => 1, 'owner' => 'ab']], 'abc', 1);
    exit(1);
} catch (VerityException) {
    $add(['id' => 'error-odd-length-beacon-VERITY-2', 'kind' => 'draw', 'spec' => 'VERITY-2', 'competition_ref' => 'VTY-ERR', 'server_seed' => $seed('e'),
        'beacon_randomness' => 'abc', 'entries' => [['ticket' => 1, 'owner' => 'ab']], 'winner_count' => 1, 'expected' => ['error' => true]]);
}

// 7. Redraw protocol R2 (spec §5.6): chains of 1, 2 and 3 redraws after a real draw of each spec,
//    small and large lists, the last entry left, and the round rule (normal, late, boundaries).
$forfeitHash = fn (string $label) => hash('sha256', 'verity-test-vector|forfeit|'.$label);
foreach ([
    ['r2-two-entries', 'VERITY-2', ['count' => 2, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 2], 1, 1],
    ['r2-three-entries', 'VERITY-1', ['count' => 3, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 3], 1, 2],
    ['r2-small', 'VERITY-2', ['count' => 10, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 13], 1, 3],
    ['r2-small', 'VERITY-1', ['count' => 10, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 13], 1, 3],
    ['r2-three-prizes', 'VERITY-2', ['count' => 1113, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 400], 3, 3],
    ['r2-gappy', 'VERITY-1', ['count' => 2140, 'ticket_start' => 7, 'ticket_step' => 3, 'owner_mod' => 97], 2, 2],
    ['r2-power-of-two', 'VERITY-2', ['count' => 65537, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 5000], 1, 2],
    ['r2-large', 'VERITY-2', ['count' => 999999, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 50000], 1, 1],
    ['r2-256-eligible', 'VERITY-2', ['count' => 258, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 29], 2, 1], // M = 2^8: no discards possible
    ['r2-257-eligible', 'VERITY-1', ['count' => 258, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 29], 1, 1], // M = 2^8 + 1: 9 bits, half discarded
] as [$id, $spec, $g, $k, $chain]) {
    $ref = 'VTY-R2-'.strtoupper(substr(hash('sha256', $id.$spec), 0, 6));
    $entries = generated($g);
    $draw = Specs::run($spec, $ref, $seed($id.$spec), $entries, $beacon($id.$spec), $k);
    $won = array_column($draw['winners'], 'ticket');
    for ($n = 1; $n <= $chain; $n++) {
        $fh = $forfeitHash("{$id}|{$spec}|{$n}");
        $bx = $beacon("{$id}|{$spec}|redraw|{$n}");
        $r = RedrawR2::run($ref, $draw['draw_seed'], $n, $fh, $entries, $won, $bx);
        $add(['id' => "{$id}-{$spec}-redraw-{$n}", 'kind' => 'redraw_r2', 'competition_spec' => $spec, 'competition_ref' => $ref,
            'draw_seed' => $draw['draw_seed'], 'n' => $n, 'forfeit_hash' => $fh, 'beacon_randomness' => $bx,
            ...($g['count'] <= 12 ? ['entries' => EntrySnapshot::normalise($entries)] : ['entries_generator' => $g]),
            'won' => $won,
            'expected' => array_intersect_key($r, array_flip(['eligible_count', 'eligible_hash', 'redraw_seed', 'index', 'counter', 'ticket']))]);
        $won[] = $r['ticket'];
    }
}
// Every entry has already won: nothing to redraw from. And a redraw number out of range.
$two = [['ticket' => 1, 'owner' => 'ab'], ['ticket' => 2, 'owner' => 'cd']];
foreach ([['r2-none-left', 1, [1, 2]], ['r2-n-zero', 0, [1]]] as [$id, $n, $won]) {
    try {
        RedrawR2::run('VTY-R2-ERR', $seed('r2err'), $n, $forfeitHash($id), $two, $won, $beacon($id));
        throw new RuntimeException("{$id} should be refused");
    } catch (VerityException) {
    }
    $add(['id' => $id, 'kind' => 'redraw_r2', 'competition_ref' => 'VTY-R2-ERR', 'draw_seed' => $seed('r2err'), 'n' => $n, 'forfeit_hash' => $forfeitHash($id),
        'beacon_randomness' => $beacon($id), 'entries' => $two, 'won' => $won, 'expected' => ['error' => true]]);
}
// The round a forfeit commits to (§5.6.1), with the published margins (60 s delay, 9 s ahead).
$g0 = Drand::roundTime(30000000);
foreach ([
    ['round-on-a-round', $g0, null, 0],
    ['round-between-rounds', $g0 + 1, null, 0],
    ['round-just-before', $g0 + 2, null, 0],
    ['round-drand-agrees', $g0 + 1, 30000000, 1.0],
    ['round-clock-30s-behind', $g0, 30000010, 0.5],
    ['round-clock-75s-behind-late', $g0, 30000025, 0.0],
    ['round-clock-behind-slow-relay-late', $g0, 30000021, 7.25],
] as [$id, $t, $latest, $since]) {
    $r = RedrawR2::round($t, 60, 9, $latest, $since);
    $add(['id' => $id, 'kind' => 'redraw_round', 'scheduled_at' => $t, 'close_delay_seconds' => 60, 'commit_ahead_seconds' => 9,
        ...($latest !== null ? ['drand_latest_round' => $latest, 'seconds_since_latest' => $since] : []),
        'expected' => ['beacon_planned_round' => $r['planned'], 'beacon_round' => $r['round'], 'beacon_late' => $r['late']]]);
}

$doc = [
    'title' => 'Verity known-answer test vectors (VERITY-1, VERITY-2 and redraw protocol R2)',
    'spec_document' => 'docs/verity/VERITY-1-SPEC.md',
    'generated_by' => 'backend/tests/make-verity-test-vectors.php (the PHP engine)',
    'format' => [
        'hex' => 'All byte strings are lowercase hex. server_seed, beacon_randomness and hashes are hex text exactly as published.',
        'drbg' => 'HMAC_DRBG-SHA256 Instantiate(entropy_input, nonce, personalization_string), then one Generate per entry of requests; outputs[i] is its hex output (or the SHA-256 of it when the request is over 64 bytes).',
        'below' => 'One DRBG instance; for each n in ns, call below(n) (Simple Discard); values[i] and discarded[i] are its result.',
        'first_k' => 'One DRBG instance; the first k values of the forward Fisher–Yates shuffle of 0..n-1.',
        'entries_generator' => 'Entry i (0-based, i < count): ticket = ticket_start + i * ticket_step, owner = owner_tag("ORD-" + (i mod owner_mod)). Used instead of an explicit "entries" list for large cases.',
        'draw' => 'Run the main draw of the given spec with winner_count winners; compare commitment, entries_hash, draw_seed, winning_tickets (in position order) and winning_index (VERITY-2: index into the sorted list; VERITY-1: index into the shrinking pool). expected.error = true: the implementation must refuse the input.',
        'redraw' => 'winning_tickets: the draw with winner_count winners; redraw_ticket: position winner_count + 1 of the draw with winner_count + 1 winners.',
        'instant_table' => 'Rows [ticket, prize, slot] sorted by ticket, and the table hash.',
        'redraw_r2' => 'Redraw protocol R2 (spec §5.6): eligible = entries without the tickets in won (every ticket that has won so far), eligible_hash over it with redraw number n, the redraw stream from draw_seed, n, forfeit_hash, eligible_hash and beacon_randomness, and index = below(eligible_count) on it; ticket = eligible[index].ticket, counter = attempts discarded. competition_spec only says which spec made draw_seed (the redraw is the same for both). expected.error = true: the implementation must refuse the input.',
        'redraw_round' => 'The drand round a forfeit at scheduled_at (Unix seconds) commits to (spec §5.6.1), with drand\'s latest round read seconds_since_latest seconds earlier when given.',
    ],
    'cases' => $cases,
];
$verityWrite(__DIR__.'/../../docs/verity/test-vectors.json', json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
echo 'Wrote '.count($cases)." cases\n";
