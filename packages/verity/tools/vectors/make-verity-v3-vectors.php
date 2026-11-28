<?php

/*
 * Writes docs/verity/test-vectors-v3.json: known-answer cases for VERITY-3, from the PHP engine.
 * Run (from the repository root): php -d memory_limit=1G tools/vectors/make-verity-v3-vectors.php [--check]
 * docs/verity/test-vectors.json (VERITY-1 and VERITY-2) is frozen and not touched by this script.
 * Every implementation (PHP, the browser verifier, verifiers/python) must reproduce every case;
 * tests/Unit/TestVectorsV3Test.php, resources/js/tests/verity-vectors-v3.test.mjs and the Python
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

use RaffleLabs\Verity\Engine\EntrySnapshot;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Engine\VerityThree;

$spec = VerityThree::SPEC;
$seed = fn (string $label) => hash('sha256', 'verity-3-test-vector|seed|'.$label);
$beacon = fn (string $label) => hash('sha256', 'verity-3-test-vector|beacon|'.$label);

/**
 * Entries from a generator rule (so large cases stay small in JSON). With `carried`, entry i is carried
 * when i mod every == 0: origin = carried.origin, from = "{from_ref}:{from_ticket_start + (i / every)}".
 */
function generated3(array $g): array
{
    $out = [];
    for ($i = 0; $i < $g['count']; $i++) {
        $e = ['ticket' => $g['ticket_start'] + $i * $g['ticket_step'], 'owner' => EntrySnapshot::ownerTag('ORD-'.($i % $g['owner_mod']))];
        if (isset($g['carried']) && $i % $g['carried']['every'] === 0) {
            $e['origin'] = $g['carried']['origin'];
            $e['from'] = $g['carried']['from_ref'].':'.($g['carried']['from_ticket_start'] + intdiv($i, $g['carried']['every']));
        }
        $out[] = $e;
    }

    return $out;
}

/** The entry list as published: every entry with its origin and from. */
function canonical3(string $ref, array $entries): array
{
    return array_map(fn ($e) => [$e['ticket'], $e['owner'], $e['origin'], $e['from']], VerityThree::normalise($ref, $entries));
}

/** Carry-over check (spec §13.4), by the engine. */
function carryMatches(string $prevRef, array $prev, string $nextRef, array $next): bool
{
    return VerityThree::carryProblem($prevRef, $prev, $nextRef, $next) === null;
}

$cases = [];
$add = function (array $case) use (&$cases) {
    $case['id'] = sprintf('%03d-%s', count($cases) + 1, $case['id']);
    $cases[] = $case;
};

// 1. Entries hashes: own entries only, carried entries, unsorted input, the empty list.
$own = [['ticket' => 3, 'owner' => 'aa01'], ['ticket' => 1, 'owner' => 'bb02'], ['ticket' => 2, 'owner' => 'aa01']];
$mixed = [
    ['ticket' => 1, 'owner' => 'c0ffee000001', 'origin' => 'RR-2612-1', 'from' => 'RR-2612-1:1'],
    ['ticket' => 2, 'owner' => 'c0ffee000002', 'origin' => 'RR-2701-1', 'from' => 'RR-2701-1:1'],
    ['ticket' => 3, 'owner' => 'c0ffee000001'],
    ['ticket' => 4, 'owner' => 'c0ffee000003', 'origin' => 'RR-2612-1', 'from' => 'RR-2701-1:2'],
];
foreach ([['entries-hash-empty', 'VTY3-EMPTY', []], ['entries-hash-own', 'VTY3-OWN', $own], ['entries-hash-carried', 'RR-2702-1', $mixed]] as [$id, $ref, $entries]) {
    $add(['id' => $id, 'kind' => 'entries_hash', 'spec' => $spec, 'competition_ref' => $ref, 'entries' => $entries,
        'expected' => ['entries_hash' => VerityThree::entriesHash($ref, $entries), 'canonical' => canonical3($ref, $entries)]]);
}

// 2. Draws: edge sizes, multi-winner, carried entries (every third entry), redraws (k then k+1).
foreach ([
    ['one-entry', 1, 1, null], ['two-entries-two-winners', 2, 2, null], ['seven', 7, 3, null], ['hundred', 100, 1, null],
    ['n-1113', 1113, 3, null], ['n-2140-carried', 2140, 5, 3], ['n-65537-carried', 65537, 2, 2], ['all-win-carried', 40, 40, 4],
] as [$id, $n, $k, $every]) {
    $ref = 'VTY3-VEC-'.strtoupper(substr(md5($id), 0, 6));
    $g = ['count' => $n, 'ticket_start' => 1 + ($n % 5), 'ticket_step' => 3, 'owner_mod' => 97]
        + ($every ? ['carried' => ['every' => $every, 'origin' => 'VTY3-ORIGIN', 'from_ref' => 'VTY3-PREV', 'from_ticket_start' => 1]] : []);
    $r = Specs::run($spec, $ref, $seed($id), generated3($g), $beacon($id), $k);
    $add(['id' => "draw-{$id}", 'kind' => 'draw', 'spec' => $spec, 'competition_ref' => $ref, 'server_seed' => $seed($id),
        'beacon_randomness' => $beacon($id), 'winner_count' => $k, 'entries_generator' => $g,
        'expected' => ['commitment' => $r['commitment'], 'entries_hash' => $r['entries_hash'], 'draw_seed' => $r['draw_seed'],
            'winning_tickets' => array_column($r['winners'], 'ticket'), 'winning_index' => array_column($r['winners'], 'index')]]);
}
foreach ([['redraw-small', 10, 2], ['redraw-large', 5000, 1]] as [$id, $n, $k]) {
    $g = ['count' => $n, 'ticket_start' => 1, 'ticket_step' => 1, 'owner_mod' => 13];
    $ref = 'VTY3-VEC-'.strtoupper(substr(md5($id), 0, 6));
    $before = Specs::run($spec, $ref, $seed($id), generated3($g), $beacon($id), $k);
    $after = Specs::run($spec, $ref, $seed($id), generated3($g), $beacon($id), $k + 1);
    $add(['id' => $id, 'kind' => 'redraw', 'spec' => $spec, 'competition_ref' => $ref, 'server_seed' => $seed($id),
        'beacon_randomness' => $beacon($id), 'winner_count' => $k, 'entries_generator' => $g,
        'expected' => ['winning_tickets' => array_column($before['winners'], 'ticket'), 'redraw_ticket' => end($after['winners'])['ticket'],
            'draw_seed' => $before['draw_seed']]]);
}

// 3. Instant-win tables (the Christmas tree's demo table among them: 2,000 tickets, 268 prizes).
foreach ([
    ['tiny', 10, [['prize' => 'p1', 'quantity' => 1]]],
    ['every-ticket', 20, [['prize' => 'p1', 'quantity' => 5], ['prize' => 'p2', 'quantity' => 15]]],
    ['christmas-tree', 2000, [['prize' => 'c100', 'quantity' => 1], ['prize' => 'c50', 'quantity' => 2], ['prize' => 'c20', 'quantity' => 5],
        ['prize' => 'c10', 'quantity' => 20], ['prize' => 'c5', 'quantity' => 40], ['prize' => 'c2', 'quantity' => 100], ['prize' => 'c1', 'quantity' => 100]]],
    ['zero-quantity-tier', 500, [['prize' => 'p1', 'quantity' => 0], ['prize' => 'p2', 'quantity' => 4]]],
    ['million', 999999, [['prize' => 'p1', 'quantity' => 3], ['prize' => 'p2', 'quantity' => 50]]],
] as [$id, $max, $prizes]) {
    $ref = 'VTY3-IW-'.strtoupper(substr(md5($id), 0, 6));
    $t = Specs::allocate($spec, $ref, $seed('iw-'.$id), $max, $prizes);
    $add(['id' => "instant-{$id}", 'kind' => 'instant_table', 'spec' => $spec, 'competition_ref' => $ref, 'server_seed' => $seed('iw-'.$id),
        'max_tickets' => $max, 'prizes' => $prizes,
        'expected' => ['table' => array_map(fn ($r) => [$r['ticket'], $r['prize'], $r['slot']], $t), 'instant_table_hash' => Specs::tableHash($spec, $ref, $t, $max)]]);
}

// 4. Carry-over chains (D2): A closes below its minimum, its whole list is carried into B; B closes
// below its minimum too and everything in it (A's entries again, with origin A) is carried into C,
// which is drawn. Each list's hash, C's draw, and whether each next list carries its previous one.
$a = 'RR-2612-1';
$b = 'RR-2701-1';
$c = 'RR-2702-1';
$listA = [];
for ($i = 1; $i <= 12; $i++) {
    $listA[] = ['ticket' => $i, 'owner' => EntrySnapshot::ownerTag('ORD-A'.($i % 5))];
}
$listB = [];
foreach ($listA as $i => $e) { // carried first (CheckoutService numbers them in), then B's own entries
    $listB[] = ['ticket' => $i + 1, 'owner' => $e['owner'], 'origin' => $a, 'from' => "{$a}:{$e['ticket']}"];
}
for ($i = 13; $i <= 20; $i++) {
    $listB[] = ['ticket' => $i, 'owner' => EntrySnapshot::ownerTag('ORD-B'.($i % 4))];
}
$listC = [];
foreach (VerityThree::normalise($b, $listB) as $i => $e) {
    $listC[] = ['ticket' => $i + 1, 'owner' => $e['owner'], 'origin' => $e['origin'], 'from' => "{$b}:{$e['ticket']}"];
}
for ($i = 21; $i <= 30; $i++) {
    $listC[] = ['ticket' => $i, 'owner' => EntrySnapshot::ownerTag('ORD-C'.($i % 3))];
}
$steps = [[null, $a, $listA], [$a, $b, $listB], [$b, $c, $listC]];
foreach ($steps as $s => [$prevRef, $ref, $list]) {
    $prevList = $s ? $steps[$s - 1][2] : null;
    $add(['id' => "carry-chain-{$ref}", 'kind' => 'carry', 'spec' => $spec, 'competition_ref' => $ref, 'entries' => $list,
        'previous' => $prevRef ? ['competition_ref' => $prevRef, 'entries' => $prevList] : null,
        'expected' => ['entries_hash' => VerityThree::entriesHash($ref, $list), 'entries_count' => count($list),
            'carries_previous' => $prevRef ? carryMatches($prevRef, $prevList, $ref, $list) : null]]);
}
$draw = Specs::run($spec, $c, $seed('carry-c'), $listC, $beacon('carry-c'), 3);
$add(['id' => 'draw-carried-twice', 'kind' => 'draw', 'spec' => $spec, 'competition_ref' => $c, 'server_seed' => $seed('carry-c'),
    'beacon_randomness' => $beacon('carry-c'), 'winner_count' => 3, 'entries' => $listC,
    'expected' => ['commitment' => $draw['commitment'], 'entries_hash' => $draw['entries_hash'], 'draw_seed' => $draw['draw_seed'],
        'winning_tickets' => array_column($draw['winners'], 'ticket'), 'winning_index' => array_column($draw['winners'], 'index')]]);
// Tampered carries the check must catch: an entry dropped, an owner swapped, an entry carried twice.
$dropped = array_slice($listB, 1);
$swapped = $listB;
$swapped[0]['owner'] = 'deadbeef0000';
$twice = $listB;
$twice[] = ['ticket' => 21, 'owner' => $listB[0]['owner'], 'origin' => $a, 'from' => "{$a}:1"];
foreach ([['dropped', $dropped], ['owner-swapped', $swapped], ['carried-twice', $twice]] as [$id, $list]) {
    $ok = carryMatches($a, $listA, $b, $list);
    if ($ok) {
        fwrite(STDERR, "carry-{$id} was accepted\n");
        exit(1);
    }
    $add(['id' => "carry-{$id}", 'kind' => 'carry', 'spec' => $spec, 'competition_ref' => $b, 'entries' => $list,
        'previous' => ['competition_ref' => $a, 'entries' => $listA],
        'expected' => ['entries_hash' => VerityThree::entriesHash($b, $list), 'entries_count' => count($list), 'carries_previous' => false]]);
}

// 5. Inputs every implementation must refuse.
$bad = [
    'own-entry-with-other-origin' => [['ticket' => 1, 'owner' => 'ab', 'origin' => 'VTY3-X', 'from' => '-']],
    'carried-from-itself' => [['ticket' => 1, 'owner' => 'ab', 'origin' => 'VTY3-PREV', 'from' => 'VTY3-ERR:1']],
    'carried-with-own-origin' => [['ticket' => 1, 'owner' => 'ab', 'origin' => 'VTY3-ERR', 'from' => 'VTY3-PREV:1']],
    'from-without-ticket' => [['ticket' => 1, 'owner' => 'ab', 'origin' => 'VTY3-PREV', 'from' => 'VTY3-PREV']],
    'from-ticket-zero' => [['ticket' => 1, 'owner' => 'ab', 'origin' => 'VTY3-PREV', 'from' => 'VTY3-PREV:0']],
    'origin-with-pipe' => [['ticket' => 1, 'owner' => 'ab', 'origin' => 'VTY3|X', 'from' => 'VTY3-PREV:1']],
    'duplicate-ticket' => [['ticket' => 1, 'owner' => 'ab'], ['ticket' => 1, 'owner' => 'cd']],
    'uppercase-owner' => [['ticket' => 1, 'owner' => 'AB']],
];
foreach ($bad as $id => $entries) {
    try {
        VerityThree::entriesHash('VTY3-ERR', $entries);
        fwrite(STDERR, "error-{$id} was accepted\n");
        exit(1);
    } catch (VerityException) {
        $add(['id' => "error-{$id}", 'kind' => 'entries_hash', 'spec' => $spec, 'competition_ref' => 'VTY3-ERR', 'entries' => $entries,
            'expected' => ['error' => true]]);
    }
}

$doc = [
    'title' => 'Verity VERITY-3 test vectors',
    'spec_document' => 'docs/verity/VERITY-1-SPEC.md (part C, sections 13 to 15)',
    'generated_by' => 'backend/tests/make-verity-v3-vectors.php (from the PHP engine, App\\Verity\\VerityThree)',
    'format' => [
        'note' => 'Every case is VERITY-3. The VERITY-1 and VERITY-2 cases are in test-vectors.json, which is frozen. A missing origin means the entry is the draw\'s own (origin = competition_ref, from = "-").',
        'entries_hash' => 'entries_hash = SHA-256("VERITY-3|entries|{ref}\n" + "{ticket}|{owner}|{origin}|{from}" lines, ascending ticket, joined by "\n"). expected.canonical lists [ticket, owner, origin, from]. expected.error = true: the implementation must refuse the input.',
        'entries_generator' => 'Entry i (0-based, i < count): ticket = ticket_start + i * ticket_step, owner = owner_tag("ORD-" + (i mod owner_mod)). With carried: entry i with i mod carried.every == 0 has origin = carried.origin and from = carried.from_ref + ":" + (carried.from_ticket_start + floor(i / carried.every)).',
        'draw' => 'The VERITY-3 main draw (VERITY-2\'s construction with the label VERITY-3): compare commitment, entries_hash, draw_seed, winning_tickets (in position order) and winning_index (index into the sorted list).',
        'redraw' => 'winning_tickets: the draw with winner_count winners; redraw_ticket: position winner_count + 1 of the draw with winner_count + 1 winners.',
        'instant_table' => 'Rows [ticket, prize, slot] sorted by ticket, and the table hash (VERITY-3 labels; max_tickets in the hash).',
        'carry' => 'A carry-over (spec §13.4): entries_hash and entries_count of the list; carries_previous = whether the entries whose from starts with "{previous.competition_ref}:" are exactly the previous list, ticket for ticket, with the same owner and origin (null for the first list of a chain).',
    ],
    'cases' => $cases,
];
$verityWrite(__DIR__.'/../../docs/verity/test-vectors-v3.json', json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
echo 'Wrote '.count($cases)." VERITY-3 cases\n";
