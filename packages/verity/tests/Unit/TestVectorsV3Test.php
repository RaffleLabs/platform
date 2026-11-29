<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RaffleLabs\Verity\Engine\EntrySnapshot;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Engine\VerityThree;

/**
 * The engine reproduces every case in docs/verity/test-vectors-v3.json (VERITY-3, shared with the
 * browser verifier and verifiers/python). test-vectors.json (VERITY-1 and VERITY-2) is frozen:
 * TestVectorsTest runs it, and nothing here may change it.
 */
class TestVectorsV3Test extends TestCase
{
    private static ?array $doc = null;

    private static function doc(): array
    {
        return self::$doc ??= json_decode(file_get_contents(__DIR__.'/../../docs/verity/test-vectors-v3.json'), true);
    }

    public static function cases(): iterable
    {
        foreach (self::doc()['cases'] as $c) {
            yield $c['id'] => [$c];
        }
    }

    private static function entries(array $c): array
    {
        if (isset($c['entries'])) {
            return $c['entries'];
        }
        $g = $c['entries_generator'];
        $out = [];
        for ($i = 0; $i < $g['count']; $i++) {
            $e = ['ticket' => $g['ticket_start'] + $i * $g['ticket_step'], 'owner' => EntrySnapshot::ownerTag('ORD-'.($i % $g['owner_mod']))];
            if (isset($g['carried']) && $i % $g['carried']['every'] === 0) {
                $e += ['origin' => $g['carried']['origin'], 'from' => $g['carried']['from_ref'].':'.($g['carried']['from_ticket_start'] + intdiv($i, $g['carried']['every']))];
            }
            $out[] = $e;
        }

        return $out;
    }

    public function test_the_file_covers_every_kind_and_only_verity_3(): void
    {
        $cases = self::doc()['cases'];
        $this->assertGreaterThanOrEqual(30, count($cases));
        $this->assertSame([VerityThree::SPEC], array_values(array_unique(array_column($cases, 'spec'))));
        foreach (['entries_hash', 'draw', 'redraw', 'instant_table', 'carry'] as $kind) {
            $this->assertNotEmpty(array_filter($cases, fn ($c) => $c['kind'] === $kind), $kind);
        }
        $this->assertNotEmpty(array_filter($cases, fn ($c) => isset($c['entries_generator']['carried'])), 'draws with carried entries');
        $this->assertCount(3, array_filter($cases, fn ($c) => $c['kind'] === 'carry' && $c['expected']['carries_previous'] === false), 'tampered carries');
        // The frozen file has no VERITY-3 case, and the current spec isn't frozen.
        $frozen = json_decode(file_get_contents(__DIR__.'/../../docs/verity/test-vectors.json'), true)['cases'];
        $this->assertEmpty(array_filter($frozen, fn ($c) => ($c['spec'] ?? null) === VerityThree::SPEC));
        $this->assertNotContains(Specs::CURRENT, Specs::FROZEN);
    }

    #[DataProvider('cases')]
    public function test_vector(array $c): void
    {
        if (ini_get('memory_limit') !== '-1' && (int) ini_get('memory_limit') < 1024 && ! str_ends_with((string) ini_get('memory_limit'), 'G')) {
            ini_set('memory_limit', '1G'); // raise only, never lower
        }
        $e = $c['expected'];
        switch ($c['kind']) {
            case 'entries_hash':
                if ($e['error'] ?? false) {
                    $this->expectException(VerityException::class);
                    Specs::entriesHash($c['spec'], $c['competition_ref'], $c['entries']);
                }
                $this->assertSame($e['entries_hash'], Specs::entriesHash($c['spec'], $c['competition_ref'], $c['entries']));
                $this->assertSame($e['canonical'], array_map(fn ($x) => array_values($x), VerityThree::normalise($c['competition_ref'], $c['entries'])));
                break;
            case 'draw':
                $r = Specs::run($c['spec'], $c['competition_ref'], $c['server_seed'], self::entries($c), $c['beacon_randomness'], $c['winner_count']);
                $this->assertSame([$e['commitment'], $e['entries_hash'], $e['draw_seed'], $e['winning_tickets'], $e['winning_index']],
                    [$r['commitment'], $r['entries_hash'], $r['draw_seed'], array_column($r['winners'], 'ticket'), array_column($r['winners'], 'index')]);
                break;
            case 'redraw':
                $entries = self::entries($c);
                $before = Specs::run($c['spec'], $c['competition_ref'], $c['server_seed'], $entries, $c['beacon_randomness'], $c['winner_count']);
                $after = Specs::run($c['spec'], $c['competition_ref'], $c['server_seed'], $entries, $c['beacon_randomness'], $c['winner_count'] + 1);
                $this->assertSame($e['winning_tickets'], array_column($before['winners'], 'ticket'));
                $this->assertSame($before['winners'], array_slice($after['winners'], 0, $c['winner_count']));
                $this->assertSame($e['redraw_ticket'], end($after['winners'])['ticket']);
                break;
            case 'instant_table':
                $t = Specs::allocate($c['spec'], $c['competition_ref'], $c['server_seed'], $c['max_tickets'], $c['prizes']);
                $this->assertSame($e['table'], array_map(fn ($r) => [$r['ticket'], $r['prize'], $r['slot']], $t));
                $this->assertSame($e['instant_table_hash'], Specs::tableHash($c['spec'], $c['competition_ref'], $t, $c['max_tickets']));
                break;
            case 'carry':
                $this->assertSame($e['entries_hash'], Specs::entriesHash($c['spec'], $c['competition_ref'], $c['entries']));
                $this->assertSame($e['entries_count'], count($c['entries']));
                $p = $c['previous'];
                $this->assertSame($e['carries_previous'], $p ? VerityThree::carryProblem($p['competition_ref'], $p['entries'], $c['competition_ref'], $c['entries']) === null : null);
                break;
            default:
                $this->fail("unknown kind {$c['kind']}");
        }
    }

    public function test_the_entry_list_differs_from_verity_2_only_by_origin_and_label(): void
    {
        // Same tickets and owners: VERITY-3 hashes a different text (label + origin), so a VERITY-2 list can't pass as VERITY-3.
        $entries = [['ticket' => 1, 'owner' => 'ab'], ['ticket' => 2, 'owner' => 'cd']];
        $this->assertNotSame(Specs::entriesHash('VERITY-2', 'VTY-X', $entries), Specs::entriesHash('VERITY-3', 'VTY-X', $entries));
        $this->assertSame(hash('sha256', "VERITY-3|entries|VTY-X\n1|ab|VTY-X|-\n2|cd|VTY-X|-"), VerityThree::entriesHash('VTY-X', $entries));
    }
}
