<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RaffleLabs\Verity\Engine\Drand;

/**
 * The BLS check of drand rounds on the PHP side (mutation testing, MUT-). The vectors were only
 * checked by the JS port; here PHP checks them too, plus two forgeries the vectors don't cover:
 * a valid signature with its sign bit flipped (the negated point) and a point on the curve that
 * isn't in the prime-order subgroup.
 */
class DrandChecksTest extends TestCase
{
    protected function setUp(): void
    {
        if (! Drand::available()) {
            $this->markTestSkipped('ext-gmp is not loaded');
        }
    }

    private function vectors(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../Fixtures/verity-vectors.json'), true)['drand'];
    }

    private function round(int $round): array
    {
        foreach ($this->vectors() as $v) {
            if ($v['round'] === $round && $v['valid']) {
                return $v;
            }
        }
        $this->fail("No valid vector for round {$round}");
    }

    public function test_every_drand_vector_verifies_as_labelled(): void
    {
        foreach ($this->vectors() as $i => $v) {
            $r = Drand::verifyRound($v['round'], $v['randomness'], $v['signature']);
            $this->assertSame($v['valid'], $r['valid'], "vector {$i} (round {$v['round']}): ".($r['reason'] ?? ''));
        }
    }

    public function test_round_zero_and_below_are_refused(): void
    {
        $v = $this->round(1);
        $this->assertSame(['valid' => false, 'reason' => 'Bad round number.'], Drand::verifyRound(0, $v['randomness'], $v['signature']));
        $this->assertSame(['valid' => false, 'reason' => 'Bad round number.'], Drand::verifyRound(-1, $v['randomness'], $v['signature']));
        $this->assertTrue(Drand::verifyRound(1, $v['randomness'], $v['signature'])['valid']);
    }

    public function test_a_signature_with_its_sign_bit_flipped_is_refused(): void
    {
        foreach ([1, 1000, 5000000] as $round) {
            $v = $this->round($round);
            $bytes = hex2bin($v['signature']);
            $bytes[0] = chr(ord($bytes[0]) ^ 0x20); // same x, the other y: the negated point
            $forged = bin2hex($bytes);
            $r = Drand::verifyRound($round, hash('sha256', $bytes), $forged);
            $this->assertSame(['valid' => false, 'reason' => 'Signature does not verify against the drand quicknet key.'], $r, "round {$round}");
        }
    }

    public function test_a_point_outside_the_prime_order_subgroup_is_refused(): void
    {
        // (0, ±2) is on y² = x³ + 4 but has order 3, so it isn't in G1.
        foreach (['80', 'a0'] as $flags) {
            $sig = $flags.str_repeat('00', 47);
            $r = Drand::verifyRound(1000, hash('sha256', hex2bin($sig)), $sig);
            $this->assertSame(['valid' => false, 'reason' => 'Signature does not verify against the drand quicknet key.'], $r, $flags);
        }
    }
}
