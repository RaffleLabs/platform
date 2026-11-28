<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RaffleLabs\Verity\Engine\DrawEngine;
use RaffleLabs\Verity\Engine\EntrySnapshot;
use RaffleLabs\Verity\Engine\HmacDrbg;
use RaffleLabs\Verity\Engine\InstantWinAllocator;
use RaffleLabs\Verity\Engine\Sampler;
use RaffleLabs\Verity\Engine\Specs;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Engine\VerityThree;
use RaffleLabs\Verity\Engine\VerityTwo;

/**
 * VERITY-2: the Simple Discard sampler, the forward Fisher–Yates, the draw and the
 * instant-win table, and the spec dispatcher (VERITY-1 keeps giving its old answers).
 */
class VerityTwoTest extends TestCase
{
    private const SEED = '9f2c4e6a8b0d1f3e5a7c9e1b3d5f7a9c2e4b6d8f0a1c3e5b7d9f1a3c5e7b9d0f';

    private function drbg(string $label = 'test'): HmacDrbg
    {
        return new HmacDrbg(hash('sha256', $label, true), 'nonce', 'unit');
    }

    private function entries(int $n): array
    {
        return array_map(fn ($i) => ['ticket' => $i * 3 + 1, 'owner' => EntrySnapshot::ownerTag("ORD-{$i}")], range(1, $n));
    }

    public function test_bit_length(): void
    {
        foreach ([0 => 0, 1 => 1, 2 => 2, 3 => 2, 4 => 3, 255 => 8, 256 => 9, 999998 => 20, 65536 => 17, Sampler::MAX_N - 1 => 48] as $x => $bits) {
            $this->assertSame($bits, Sampler::bitLength($x), (string) $x);
        }
    }

    public function test_below_takes_the_leftmost_m_bits_of_one_generate_call_and_discards_out_of_range_values(): void
    {
        // n = 5: m = 3 bits, one byte per attempt, the value is that byte's top 3 bits.
        $reference = $this->drbg();
        $expected = null;
        $discarded = 0;
        while ($expected === null) {
            $c = ord($reference->generate(1)) >> 5;
            $c < 5 ? $expected = $c : $discarded++;
        }
        $s = Sampler::below($this->drbg(), 5);
        $this->assertSame(['value' => $expected, 'discarded' => $discarded], $s);

        // n = 2^16 + 1: m = 17 bits from 3 bytes (24 bits, the top 17 kept).
        $reference = $this->drbg('wide');
        do {
            $c = unpack('N', "\x00".$reference->generate(3))[1] >> 7;
        } while ($c >= 65537);
        $this->assertSame($c, Sampler::below($this->drbg('wide'), 65537)['value']);
    }

    public function test_n_of_one_uses_no_randomness(): void
    {
        $a = $this->drbg();
        $this->assertSame(['value' => 0, 'discarded' => 0], Sampler::below($a, 1));
        $this->assertSame($this->drbg()->generate(8), $a->generate(8), 'n = 1 consumed nothing');
    }

    public function test_ranges_are_refused_outside_1_to_2_48(): void
    {
        foreach ([0, -1, Sampler::MAX_N + 1] as $n) {
            try {
                Sampler::below($this->drbg(), $n);
                $this->fail("n = {$n} accepted");
            } catch (VerityException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertLessThan(Sampler::MAX_N, Sampler::below($this->drbg(), Sampler::MAX_N)['value']);
    }

    public function test_below_is_exactly_uniform_for_small_n(): void
    {
        // Every output byte maps to a value or a discard, so over many draws each value appears
        // close to 1/n of the time (a quick check; docs/verity/evidence has the full statistics).
        foreach ([2, 3, 7, 10] as $n) {
            $d = $this->drbg("uniform-{$n}");
            $counts = array_fill(0, $n, 0);
            $draws = 20000;
            for ($i = 0; $i < $draws; $i++) {
                $counts[Sampler::below($d, $n)['value']]++;
            }
            $chi = 0.0;
            foreach ($counts as $c) {
                $chi += ($c - $draws / $n) ** 2 / ($draws / $n);
            }
            // 99.99th percentile of chi-square with up to 9 degrees of freedom is about 33.7.
            $this->assertLessThan(34, $chi, "n = {$n}: ".json_encode($counts));
        }
    }

    public function test_first_k_is_a_prefix_of_the_full_shuffle_and_never_repeats(): void
    {
        foreach ([[1, 1], [2, 2], [10, 3], [10, 10], [1113, 40], [65537, 100]] as [$n, $k]) {
            $full = array_column(Sampler::firstK($this->drbg("fy-{$n}"), $n, $n > 2000 ? $k : $n), 'value');
            $part = array_column(Sampler::firstK($this->drbg("fy-{$n}"), $n, $k), 'value');
            $this->assertSame(array_slice($full, 0, $k), $part, "n = {$n}");
            $this->assertCount($k, array_unique($part));
            foreach ($part as $v) {
                $this->assertTrue($v >= 0 && $v < $n);
            }
            if ($k === $n) {
                $sorted = $full;
                sort($sorted);
                $this->assertSame(range(0, $n - 1), $sorted, 'a full run is a permutation');
            }
        }
        $this->assertSame([], Sampler::firstK($this->drbg(), 5, 0));
        $this->expectException(VerityException::class);
        Sampler::firstK($this->drbg(), 3, 4);
    }

    public function test_the_draw_is_fixed_by_its_inputs_and_each_one_changes_it(): void
    {
        $entries = $this->entries(500);
        $beacon = hash('sha256', 'beacon');
        $r = VerityTwo::run('VTY-T', self::SEED, $entries, $beacon, 3);
        $this->assertSame('VERITY-2', $r['spec']);
        $this->assertSame($r, VerityTwo::run('VTY-T', self::SEED, array_reverse($entries), $beacon, 3), 'order of the input list doesn\'t matter');
        $this->assertSame(Verity::commitment(self::SEED), $r['commitment']);
        $this->assertSame(VerityTwo::entriesHash('VTY-T', $entries), $r['entries_hash']);
        $this->assertNotSame(EntrySnapshot::hash('VTY-T', $entries), $r['entries_hash'], 'domain-separated from VERITY-1');
        $this->assertSame(hash('sha256', hex2bin(self::SEED).hex2bin($beacon).hex2bin($r['entries_hash']).'VERITY-2|main|VTY-T'), $r['draw_seed']);

        $tickets = fn ($x) => array_column($x['winners'], 'ticket');
        $this->assertNotSame($tickets($r), $tickets(VerityTwo::run('VTY-T', str_repeat('1f', 32), $entries, $beacon, 3)), 'seed');
        $this->assertNotSame($tickets($r), $tickets(VerityTwo::run('VTY-T', self::SEED, $entries, hash('sha256', 'other'), 3)), 'beacon');
        $this->assertNotSame($tickets($r), $tickets(VerityTwo::run('VTY-U', self::SEED, $entries, $beacon, 3)), 'competition');
        $this->assertNotSame($r['entries_hash'], VerityTwo::run('VTY-T', self::SEED, array_slice($entries, 1), $beacon, 3)['entries_hash'], 'entries');

        foreach ($r['winners'] as $i => $w) {
            $this->assertSame($i + 1, $w['position']);
            $this->assertSame(EntrySnapshot::normalise($entries)[$w['index']]['ticket'], $w['ticket'], 'index is into the sorted list');
        }
    }

    public function test_a_redraw_is_the_next_position_of_the_same_shuffle(): void
    {
        $entries = $this->entries(50);
        $beacon = hash('sha256', 'b');
        $three = VerityTwo::run('VTY-R', self::SEED, $entries, $beacon, 3);
        $four = VerityTwo::run('VTY-R', self::SEED, $entries, $beacon, 4);
        $this->assertSame($three['winners'], array_slice($four['winners'], 0, 3));
        $this->assertSame($three['draw_seed'], $four['draw_seed']);
        $this->assertNotContains($four['winners'][3]['ticket'], array_column($three['winners'], 'ticket'));
        $every = VerityTwo::run('VTY-R', self::SEED, $entries, $beacon, 50);
        $this->assertCount(50, array_unique(array_column($every['winners'], 'ticket')), 'every entry can be drawn exactly once');
    }

    public function test_edge_cases_for_the_draw(): void
    {
        $beacon = hash('sha256', 'edge');
        $one = VerityTwo::run('VTY-E', self::SEED, $this->entries(1), $beacon);
        $this->assertSame(4, $one['winners'][0]['ticket']);
        $this->assertSame(0, $one['winners'][0]['counter']);
        $two = VerityTwo::run('VTY-E', self::SEED, $this->entries(2), $beacon, 2);
        $this->assertEqualsCanonicalizing([4, 7], array_column($two['winners'], 'ticket'));

        $bad = [
            fn () => VerityTwo::run('VTY-E', self::SEED, [], $beacon),
            fn () => VerityTwo::run('VTY-E', self::SEED, $this->entries(2), $beacon, 3),
            fn () => VerityTwo::run('VTY-E', self::SEED, $this->entries(2), $beacon, 0),
            fn () => VerityTwo::run('VTY-E', self::SEED, [['ticket' => 1, 'owner' => 'ab'], ['ticket' => 1, 'owner' => 'cd']], $beacon),
            fn () => VerityTwo::run('VTY-E', strtoupper(self::SEED), $this->entries(2), $beacon),
            fn () => VerityTwo::run('VTY-E', self::SEED, $this->entries(2), 'abc'),
            fn () => VerityTwo::run('VTY-E', self::SEED, $this->entries(2), str_repeat('ab', 8)),
        ];
        foreach ($bad as $i => $f) {
            try {
                $f();
                $this->fail("case {$i} accepted");
            } catch (VerityException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_instant_table(): void
    {
        $prizes = [['prize' => 'p1', 'quantity' => 2], ['prize' => 'p2', 'quantity' => 5]];
        $t = VerityTwo::allocate('VTY-I', self::SEED, 100, $prizes);
        $this->assertCount(7, $t);
        $this->assertSame($t, VerityTwo::allocate('VTY-I', self::SEED, 100, $prizes));
        $tickets = array_column($t, 'ticket');
        $this->assertSame($tickets, array_values(array_unique($tickets)));
        $sorted = $tickets;
        sort($sorted);
        $this->assertSame($sorted, $tickets, 'sorted by ticket');
        $bySlot = array_column($t, 'prize', 'slot');
        ksort($bySlot);
        $this->assertSame(['p1', 'p1', 'p2', 'p2', 'p2', 'p2', 'p2'], array_values($bySlot), 'slots in prize-list order');

        // Every ticket a prize: the table is a permutation of 1..max.
        $all = VerityTwo::allocate('VTY-I', self::SEED, 20, [['prize' => 'all', 'quantity' => 20]]);
        $this->assertSame(range(1, 20), array_column($all, 'ticket'));
        $this->assertSame([], VerityTwo::allocate('VTY-I', self::SEED, 20, []));
        $this->assertSame(VerityTwo::tableHash('VTY-I', $t, 100), VerityTwo::tableHash('VTY-I', VerityTwo::allocate('VTY-I', self::SEED, 100, $prizes), 100));
        $this->assertNotSame(VerityTwo::tableHash('VTY-I', $t, 100), InstantWinAllocator::tableHash('VTY-I', $t));
        // The same rows under a different max_tickets give a different hash: the commitment fixes the range too.
        $this->assertNotSame(VerityTwo::tableHash('VTY-I', $t, 100), VerityTwo::tableHash('VTY-I', $t, 101));

        $big = VerityTwo::allocate('VTY-I', self::SEED, 999999, [['prize' => 'x', 'quantity' => 300]]);
        $this->assertCount(300, array_unique(array_column($big, 'ticket')));
        $this->assertTrue(max(array_column($big, 'ticket')) <= 999999 && min(array_column($big, 'ticket')) >= 1);

        // The instant stream is separate from the draw stream: same seed, different purpose.
        $this->assertNotSame(
            array_column(VerityTwo::allocate('VTY-I', self::SEED, 100, [['prize' => 'a', 'quantity' => 3]]), 'ticket'),
            array_map(fn ($w) => $w['ticket'], VerityTwo::run('VTY-I', self::SEED, array_map(fn ($i) => ['ticket' => $i, 'owner' => 'ab'], range(1, 100)), hash('sha256', ''), 3)['winners']),
        );
        $this->expectException(VerityException::class);
        VerityTwo::allocate('VTY-I', self::SEED, 5, [['prize' => 'x', 'quantity' => 6]]);
    }

    public function test_the_dispatcher_keeps_verity_1_answers_and_refuses_unknown_specs(): void
    {
        $entries = $this->entries(30);
        $beacon = hash('sha256', 'disp');
        $this->assertSame(DrawEngine::run('VTY-D', self::SEED, $entries, $beacon, 2), Specs::run(null, 'VTY-D', self::SEED, $entries, $beacon, 2));
        $this->assertSame(DrawEngine::run('VTY-D', self::SEED, $entries, $beacon, 2), Specs::run('VERITY-1', 'VTY-D', self::SEED, $entries, $beacon, 2));
        $this->assertSame(VerityTwo::run('VTY-D', self::SEED, $entries, $beacon, 2), Specs::run('VERITY-2', 'VTY-D', self::SEED, $entries, $beacon, 2));
        $this->assertSame(EntrySnapshot::hash('VTY-D', $entries), Specs::entriesHash(null, 'VTY-D', $entries));
        $this->assertSame(VerityThree::run('VTY-D', self::SEED, $entries, $beacon, 2), Specs::run('VERITY-3', 'VTY-D', self::SEED, $entries, $beacon, 2));
        $this->assertSame('VERITY-3', Specs::CURRENT);
        $this->assertSame(['VERITY-1', 'VERITY-2'], Specs::FROZEN);
        $this->expectException(VerityException::class);
        Specs::of('VERITY-4');
    }
}
