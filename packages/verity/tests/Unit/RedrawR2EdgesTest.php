<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Engine\RedrawR2;
use RaffleLabs\Verity\Engine\VerityException;

/**
 * RedrawR2's edges, exactly as the spec writes them (§5.6.1–5.6.2): the seed material byte for byte,
 * its refusals, the empty eligible list, and round() against a plain transcription of step 1.3 over
 * a grid of times, margins and latest rounds. Written against the mutants Infection left
 * (the upstream mutation-testing notes).
 */
class RedrawR2EdgesTest extends TestCase
{
    private static function h(string $s): string
    {
        return hash('sha256', $s);
    }

    public function test_the_seed_material_is_the_documented_bytes(): void
    {
        [$e, $n, $p] = RedrawR2::seedMaterial('VTY-ABC', self::h('d'), 258, self::h('f'), self::h('e'), self::h('b'));
        $this->assertSame(hex2bin(self::h('d')).'redraw'."\x00\x00\x01\x02".hex2bin(self::h('f')).hex2bin(self::h('e')).hex2bin(self::h('b')), $e);
        $this->assertSame(138, strlen($e));
        $this->assertSame(hash('sha256', 'VERITY-R2|redraw-nonce|VTY-ABC|258', true), $n);
        $this->assertSame('VERITY-R2|redraw|VTY-ABC|258', $p);
        // The largest n is four bytes of ff.
        $this->assertSame("\xff\xff\xff\xff", substr(RedrawR2::seedMaterial('X', self::h('d'), RedrawR2::MAX_N, self::h('f'), self::h('e'), self::h('b'))[0], 38, 4));
    }

    public function test_the_seed_material_refuses_n_out_of_range_and_anything_but_64_lowercase_hex(): void
    {
        foreach ([0, -1, RedrawR2::MAX_N + 1] as $n) {
            $this->assertRefused(fn () => RedrawR2::seedMaterial('X', self::h('d'), $n, self::h('f'), self::h('e'), self::h('b')), 'Redraw number must be 1 to 2^32 - 1.');
            $this->assertRefused(fn () => RedrawR2::eligibleHash('X', $n, []), 'Redraw number must be 1 to 2^32 - 1.');
        }
        $good = ['Draw seed' => self::h('d'), 'Forfeit hash' => self::h('f'), 'Eligible hash' => self::h('e'), 'Beacon randomness' => self::h('b')];
        foreach (array_keys($good) as $which) {
            foreach (['x'.self::h('z'), self::h('z').'x', '0'.self::h('z'), strtoupper(self::h('z')), substr(self::h('z'), 1), ''] as $bad) {
                $args = array_values(array_replace($good, [$which => $bad]));
                $this->assertRefused(fn () => RedrawR2::seedMaterial('X', $args[0], 1, $args[1], $args[2], $args[3]), "{$which} must be 64 lowercase hex characters.");
            }
        }
    }

    public function test_an_empty_eligible_list_is_refused_with_its_own_message(): void
    {
        $entries = [['ticket' => 1, 'owner' => 'ab'], ['ticket' => 2, 'owner' => 'cd']];
        $this->assertRefused(fn () => RedrawR2::run('X', self::h('d'), 1, self::h('f'), $entries, [2, 1], self::h('b')), 'No entries left to redraw from.');
        $this->assertRefused(fn () => RedrawR2::run('X', self::h('d'), 1, self::h('f'), [], [], self::h('b')), 'No entries left to redraw from.');
        // One left: index 0, nothing drawn from the stream.
        $r = RedrawR2::run('X', self::h('d'), 1, self::h('f'), $entries, ['1'], self::h('b'));
        $this->assertSame([2, 'cd', 0, 0, 1], [$r['ticket'], $r['owner'], $r['index'], $r['counter'], $r['eligible_count']]);
    }

    /** §5.6.1 step 1.3, transcribed. */
    private static function rule(int $t, int $delay, int $ahead, ?int $latest, float $s): array
    {
        $roundAt = fn (int $x) => max(1, (int) ceil(($x - Drand::GENESIS_TIME) / 3) + 1);
        $ahead = $ahead < 3 ? 3 : $ahead;
        $planned = $roundAt($t + ($delay < 0 ? 0 : $delay));
        $earliest = $roundAt($t + $ahead);
        if ($latest !== null) {
            $earliest = max($earliest, $latest + 1 + (int) ceil(($ahead + ($s < 0 ? 0 : $s)) / 3));
        }

        return $planned >= $earliest ? ['planned' => $planned, 'round' => $planned, 'late' => false] : ['planned' => $planned, 'round' => $earliest, 'late' => true];
    }

    public function test_round_is_the_spec_rule_exactly(): void
    {
        $t0 = Drand::roundTime(5000000) - 60;
        $n = 0;
        for ($t = $t0 - 3; $t <= $t0 + 3; $t++) {
            foreach ([-5, -1, 0, 1, 2, 3, 4, 59, 60, 61] as $delay) {
                foreach ([-1, 0, 2, 3, 4, 8, 9, 10] as $ahead) {
                    foreach ([null, 4999970, Drand::roundAt($t) - 1, Drand::roundAt($t), Drand::roundAt($t) + 5, Drand::roundAt($t) + 30] as $latest) {
                        foreach ([0.0, -1.0, 0.001, 0.999, 1.0, 2.0, 2.999, 3.0, 3.001, 7.5] as $s) {
                            $this->assertSame(self::rule($t, $delay, $ahead, $latest, $s), RedrawR2::round($t, $delay, $ahead, $latest, $s), "t={$t} delay={$delay} ahead={$ahead} latest={$latest} s={$s}");
                            $n++;
                        }
                    }
                }
            }
        }
        $this->assertGreaterThan(30000, $n);
        // The time since the latest read defaults to none.
        $latest = Drand::roundAt($t0) + 30;
        $this->assertSame(self::rule($t0, 60, 3, $latest, 0), RedrawR2::round($t0, 60, 3, $latest));
        $this->assertSame($latest + 2, RedrawR2::round($t0, 60, 3, $latest)['round']);
    }

    private function assertRefused(callable $f, string $message): void
    {
        try {
            $f();
        } catch (VerityException $e) {
            $this->assertSame($message, $e->getMessage());

            return;
        }
        $this->fail("Expected a refusal: {$message}");
    }
}
