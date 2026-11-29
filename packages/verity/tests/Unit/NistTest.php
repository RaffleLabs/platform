<?php

namespace RaffleLabs\Verity\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RaffleLabs\Verity\Console\RandomnessReportCommand as RandomnessReport;
use RaffleLabs\Verity\Tools\Randomness\Nist;
use RaffleLabs\Verity\Tools\Randomness\Stats;

require_once __DIR__.'/../../tools/randomness/Nist.php';
require_once __DIR__.'/../../tools/randomness/Stats.php';

/**
 * The pure-PHP NIST SP 800-22 implementation (tools/randomness) against the
 * worked examples in the specification, section 2.
 */
class NistTest extends TestCase
{
    // The 100-bit example sequence used throughout SP 800-22 (binary expansion of π).
    private const PI100 = '1100100100001111110110101010001000100001011010001100001000110100110001001100011001100010100010111000';

    private function near(float $expected, float $actual, float $tol = 1e-5): void
    {
        $this->assertEqualsWithDelta($expected, $actual, $tol);
    }

    public function test_special_functions(): void
    {
        $this->near(0.157299, Stats::erfc(1.0), 1e-6);
        $this->near(1.0, Stats::erfc(0.0), 1e-12);
        $this->near(0.5, Stats::phi(0.0), 1e-12);
        $this->near(exp(-2.5), Stats::igamc(1, 2.5), 1e-12);      // Q(1, x) = e^-x
        $this->near(0.05, Stats::chiSquareP(16.918978, 9), 1e-5);  // χ²(9) 95th percentile
        $this->near(0.5, Stats::chiSquareP(15000 - 0.6667, 15000), 3e-3); // large df ≈ median
    }

    public function test_frequency_and_block_frequency(): void
    {
        $this->near(0.527089, Nist::frequency('1011010101'));
        $this->near(0.109599, Nist::frequency(self::PI100));
        $this->near(0.801252, Nist::blockFrequency('0110011010', 3));
        $this->near(0.706438, Nist::blockFrequency(self::PI100, 10));
    }

    public function test_runs_and_longest_run(): void
    {
        $this->near(0.147232, Nist::runs('1001101011'));
        $this->near(0.500798, Nist::runs(self::PI100));
        $this->near(0.180609, Nist::longestRun('11001100000101010110110001001100111000000000001001001101010100010001001111010110100000001101011111001100111001101101100010110010'), 1e-4);
    }

    public function test_dft(): void
    {
        // The spec's worked examples leave out the DC term; the reference code (which we
        // follow) counts it. For 1001010011 every |X_j| (0, 2, 4.47, 2, 4.47) is below
        // T = 5.47, so N1 = 5 with it and 4 without — the spec's figure.
        // (The spec's 100-bit DFT figure, 0.168669, needs two more peaks above T than the
        // π sequence has — 48 of its 50 magnitudes are below T — so it isn't asserted here.)
        $this->near(0.029523, Nist::dft('1001010011', false));
        $this->near(0.468160, Nist::dft('1001010011'));
        // The FFT path (power of two) agrees with the naive DFT.
        $bits = substr(str_repeat(self::PI100, 11), 0, 1024);
        $ref = (new \ReflectionClass(Nist::class));
        $fft = $ref->getMethod('fftModulus');
        $naive = $ref->getMethod('naiveDftModulus');
        $x = array_map(fn ($b) => $b === '1' ? 1.0 : -1.0, str_split($bits));
        $a = $fft->invoke(null, $x);
        $b = $naive->invoke(null, $x);
        foreach ($a as $j => $v) {
            $this->near($b[$j], $v, 1e-6);
        }
    }

    public function test_templates_and_rank(): void
    {
        $this->assertCount(148, Nist::aperiodicTemplates(9)); // NIST ships 148 templates for m = 9
        $this->near(0.344154, Nist::nonOverlappingTemplates('10100100101110010110', 3, 2, ['001'])['001']);
        $this->near(0.2888, Nist::rankProbability(32), 1e-4);
        $this->near(0.5776, Nist::rankProbability(31), 1e-4);
        $this->assertSame(32, Nist::gf2Rank(array_map(fn ($i) => 1 << $i, range(0, 31))));
        $this->assertSame(2, Nist::gf2Rank([0b11, 0b01, 0b10]));
    }

    public function test_universal_linear_complexity_serial_entropy(): void
    {
        $this->near(1.1949875, Nist::universalStatistic('01011010011101010111', 2, 4), 1e-6);
        $this->assertSame(4, Nist::berlekampMassey('1101011110001'));
        [$p1, $p2] = Nist::serial('0011011101', 3);
        $this->near(0.808792, $p1);
        $this->near(0.670320, $p2);
        $this->near(0.261961, Nist::approximateEntropy('0100110101', 3));
        $this->near(0.235301, Nist::approximateEntropy(self::PI100, 2));
    }

    public function test_cumulative_sums_and_excursions(): void
    {
        $this->near(0.4116588, Nist::cumulativeSums('1011010111'));
        $this->near(0.219194, Nist::cumulativeSums(self::PI100));
        $this->near(0.114866, Nist::cumulativeSums(self::PI100, true));
        $this->near(0.502529, Nist::randomExcursions('0110110101', true)['1'], 1e-4);
        $this->near(0.683091, Nist::randomExcursionsVariant('0110110101', true)['1']);
    }

    public function test_the_assessment_catches_a_slightly_biased_generator(): void
    {
        // 52% ones: hard to see by eye, but the battery's proportion test rejects it.
        $p = [];
        for ($s = 0; $s < 30; $s++) {
            $e = '';
            for ($i = 0; $i < 65536; $i++) {
                $e .= random_int(1, 100) <= 52 ? '1' : '0';
            }
            $p[] = Nist::frequency($e);
        }
        $this->assertFalse(Nist::assess($p)['ok']);
    }

    public function test_chi_square_catches_modulo_bias_that_rejection_sampling_avoids(): void
    {
        // The naive "x mod n" with x from 0..1023 and n = 1000 makes 0–23 twice as likely.
        $naive = array_fill(0, 1000, 0);
        $fair = array_fill(0, 1000, 0);
        for ($i = 0; $i < 200000; $i++) {
            $naive[random_int(0, 1023) % 1000]++;
            do {
                $x = random_int(0, 1023);
            } while ($x >= 1000); // rejection, as Picker does
            $fair[$x]++;
        }
        $this->assertLessThan(1e-6, Stats::uniformChiSquare($naive)['p']);
        $this->assertGreaterThan(1e-4, Stats::uniformChiSquare($fair)['p']);
    }

    public function test_chance_of_a_stream_failing_and_the_battery_bound(): void
    {
        // m = 100: more than 3 of 100 p-values below 0.01 fails (NIST's 96.02 minimum).
        $this->near(0.0185, RandomnessReport::chanceOfFailing(100), 5e-4);
        $this->assertSame(0, RandomnessReport::poissonBound(0.0005));
        $this->assertSame(11, RandomnessReport::poissonBound(3.6));
    }

    public function test_obviously_non_random_data_fails(): void
    {
        $zeros = str_repeat('0', 1 << 16);
        $alternating = str_repeat('01', 1 << 15);
        $this->assertLessThan(0.01, Nist::frequency($zeros));
        $this->assertLessThan(0.01, Nist::runs($alternating));
        $this->assertLessThan(0.01, Nist::serial($alternating, 8)[0]);
        $rand = '';
        while (strlen($rand) < (1 << 16)) {
            $rand .= str_pad(decbin(random_int(0, 0xFFFFFF)), 24, '0', STR_PAD_LEFT);
        }
        $this->assertGreaterThan(0.0001, Nist::frequency($rand)); // and random data doesn't (with overwhelming probability)
    }
}
