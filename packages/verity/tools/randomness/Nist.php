<?php

namespace RaffleLabs\Verity\Tools\Randomness;

require_once __DIR__.'/Stats.php';

/**
 * NIST SP 800-22 Rev. 1a statistical test suite, pure PHP.
 *
 * Every test takes a sequence as a string of '0'/'1' and returns its p-value(s)
 * (null = the test's applicability condition isn't met). Parameters are the
 * NIST defaults for 1,000,000-bit sequences. Section numbers refer to the spec;
 * where the spec's worked example and the reference C code differ (Universal),
 * the reference code is followed. Checked against the spec's worked examples in
 * tests/Unit/NistTest.php.
 */
final class Nist
{
    public const ALPHA = 0.01;

    /** All tests, in NIST order: name => [callable, number of p-values]. */
    public static function battery(): array
    {
        return [
            'Frequency' => fn ($e) => ['' => self::frequency($e)],
            'BlockFrequency' => fn ($e) => ['' => self::blockFrequency($e, 128)],
            'CumulativeSums' => fn ($e) => ['forward' => self::cumulativeSums($e, false), 'backward' => self::cumulativeSums($e, true)],
            'Runs' => fn ($e) => ['' => self::runs($e)],
            'LongestRun' => fn ($e) => ['' => self::longestRun($e)],
            'Rank' => fn ($e) => ['' => self::rank($e)],
            'FFT' => fn ($e) => ['' => self::dft($e)],
            'NonOverlappingTemplate' => fn ($e) => self::nonOverlappingTemplates($e, 9),
            'OverlappingTemplate' => fn ($e) => ['' => self::overlappingTemplate($e)],
            'Universal' => fn ($e) => ['' => self::universal($e)],
            'ApproximateEntropy' => fn ($e) => ['' => self::approximateEntropy($e, 10)],
            'RandomExcursions' => fn ($e) => self::randomExcursions($e),
            'RandomExcursionsVariant' => fn ($e) => self::randomExcursionsVariant($e),
            'Serial' => fn ($e) => array_combine(['1', '2'], self::serial($e, 16)),
            'LinearComplexity' => fn ($e) => ['' => self::linearComplexity($e, 500)],
        ];
    }

    // 2.1
    public static function frequency(string $e): float
    {
        $n = strlen($e);
        $s = 2 * substr_count($e, '1') - $n;

        return Stats::erfc(abs($s) / sqrt($n) / M_SQRT2);
    }

    // 2.2
    public static function blockFrequency(string $e, int $m): float
    {
        $blocks = intdiv(strlen($e), $m);
        $sum = 0.0;
        for ($i = 0; $i < $blocks; $i++) {
            $pi = substr_count($e, '1', $i * $m, $m) / $m;
            $sum += ($pi - 0.5) ** 2;
        }

        return Stats::igamc($blocks / 2, 4 * $m * $sum / 2);
    }

    // 2.3
    public static function runs(string $e): float
    {
        $n = strlen($e);
        $pi = substr_count($e, '1') / $n;
        if (abs($pi - 0.5) >= 2 / sqrt($n)) {
            return 0.0;
        }
        $v = 1 + preg_match_all('/(?<=0)1|(?<=1)0/', $e);

        return Stats::erfc(abs($v - 2 * $n * $pi * (1 - $pi)) / (2 * sqrt(2 * $n) * $pi * (1 - $pi)));
    }

    // 2.4
    public static function longestRun(string $e): ?float
    {
        $n = strlen($e);
        if ($n < 128) {
            return null;
        }
        if ($n < 6272) {
            [$m, $lo, $pi] = [8, 1, [0.2148, 0.3672, 0.2305, 0.1875]];
        } elseif ($n < 750000) {
            [$m, $lo, $pi] = [128, 4, [0.1174, 0.2430, 0.2493, 0.1752, 0.1027, 0.1124]];
        } else {
            [$m, $lo, $pi] = [10000, 10, [0.0882, 0.2092, 0.2483, 0.1933, 0.1208, 0.0675, 0.0727]];
        }
        $k = count($pi) - 1;
        $blocks = intdiv($n, $m);
        $v = array_fill(0, $k + 1, 0);
        for ($i = 0; $i < $blocks; $i++) {
            preg_match_all('/1+/', substr($e, $i * $m, $m), $runs);
            $longest = $runs[0] ? max(array_map('strlen', $runs[0])) : 0;
            $v[min($k, max(0, $longest - $lo))]++;
        }
        $chi2 = 0.0;
        foreach ($pi as $j => $p) {
            $chi2 += ($v[$j] - $blocks * $p) ** 2 / ($blocks * $p);
        }

        return Stats::igamc($k / 2, $chi2 / 2);
    }

    /** P(rank = r) for a random M×Q binary matrix. */
    public static function rankProbability(int $r, int $m = 32, int $q = 32): float
    {
        $product = 1.0;
        for ($i = 0; $i < $r; $i++) {
            $product *= (1 - 2 ** ($i - $q)) * (1 - 2 ** ($i - $m)) / (1 - 2 ** ($i - $r));
        }

        return 2 ** ($r * ($q + $m - $r) - $m * $q) * $product;
    }

    /** Rank over GF(2) of rows given as integers (bit 31 = first column). */
    public static function gf2Rank(array $rows, int $cols = 32): int
    {
        $rank = 0;
        $n = count($rows);
        for ($bit = $cols - 1; $bit >= 0 && $rank < $n; $bit--) {
            $pivot = null;
            for ($i = $rank; $i < $n; $i++) {
                if (($rows[$i] >> $bit) & 1) {
                    $pivot = $i;
                    break;
                }
            }
            if ($pivot === null) {
                continue;
            }
            [$rows[$rank], $rows[$pivot]] = [$rows[$pivot], $rows[$rank]];
            for ($i = 0; $i < $n; $i++) {
                if ($i !== $rank && (($rows[$i] >> $bit) & 1)) {
                    $rows[$i] ^= $rows[$rank];
                }
            }
            $rank++;
        }

        return $rank;
    }

    // 2.5
    public static function rank(string $e): ?float
    {
        $blocks = intdiv(strlen($e), 1024);
        if ($blocks < 38) {
            return null;
        }
        $p32 = self::rankProbability(32);
        $p31 = self::rankProbability(31);
        $p30 = 1 - $p32 - $p31;
        $f = [32 => 0, 31 => 0, 0 => 0];
        for ($b = 0; $b < $blocks; $b++) {
            $rows = [];
            for ($r = 0; $r < 32; $r++) {
                $rows[] = bindec(substr($e, $b * 1024 + $r * 32, 32));
            }
            $rk = self::gf2Rank($rows);
            $f[$rk >= 31 ? $rk : 0]++;
        }
        $chi2 = ($f[32] - $p32 * $blocks) ** 2 / ($p32 * $blocks)
            + ($f[31] - $p31 * $blocks) ** 2 / ($p31 * $blocks)
            + ($f[0] - $p30 * $blocks) ** 2 / ($p30 * $blocks);

        return exp(-$chi2 / 2);
    }

    // 2.6 (Discrete Fourier Transform, with the corrected variance n·0.95·0.05/4).
    // The reference code counts the DC term |X_0|; the spec's worked examples leave it out
    // ($includeDc = false reproduces them). We follow the reference code.
    public static function dft(string $e, bool $includeDc = true): float
    {
        $n = strlen($e);
        $re = [];
        for ($i = 0; $i < $n; $i++) {
            $re[] = $e[$i] === '1' ? 1.0 : -1.0;
        }
        $mod = ($n & ($n - 1)) === 0 ? self::fftModulus($re) : self::naiveDftModulus($re);
        $t = sqrt(log(1 / 0.05) * $n);
        $n0 = 0.95 * $n / 2;
        $n1 = 0;
        for ($j = $includeDc ? 0 : 1; $j < intdiv($n, 2); $j++) {
            if ($mod[$j] < $t) {
                $n1++;
            }
        }
        $d = ($n1 - $n0) / sqrt($n * 0.95 * 0.05 / 4);

        return Stats::erfc(abs($d) / M_SQRT2);
    }

    /** |X_j| for j < n/2 by iterative radix-2 FFT (n a power of two). */
    private static function fftModulus(array $re): array
    {
        $n = count($re);
        $im = array_fill(0, $n, 0.0);
        for ($i = 1, $j = 0; $i < $n; $i++) {
            $bit = $n >> 1;
            for (; $j & $bit; $bit >>= 1) {
                $j ^= $bit;
            }
            $j ^= $bit;
            if ($i < $j) {
                [$re[$i], $re[$j]] = [$re[$j], $re[$i]];
            }
        }
        for ($len = 2; $len <= $n; $len <<= 1) {
            $ang = -2 * M_PI / $len;
            $half = $len >> 1;
            $wr = [];
            $wi = [];
            for ($k = 0; $k < $half; $k++) {
                $wr[$k] = cos($ang * $k);
                $wi[$k] = sin($ang * $k);
            }
            for ($i = 0; $i < $n; $i += $len) {
                for ($k = 0; $k < $half; $k++) {
                    $a = $i + $k;
                    $b = $a + $half;
                    $tr = $re[$b] * $wr[$k] - $im[$b] * $wi[$k];
                    $ti = $re[$b] * $wi[$k] + $im[$b] * $wr[$k];
                    $re[$b] = $re[$a] - $tr;
                    $im[$b] = $im[$a] - $ti;
                    $re[$a] += $tr;
                    $im[$a] += $ti;
                }
            }
        }
        $mod = [];
        for ($j = 0; $j < $n >> 1; $j++) {
            $mod[] = sqrt($re[$j] * $re[$j] + $im[$j] * $im[$j]);
        }

        return $mod;
    }

    private static function naiveDftModulus(array $x): array
    {
        $n = count($x);
        $mod = [];
        for ($j = 0; $j < intdiv($n, 2); $j++) {
            $r = $i = 0.0;
            foreach ($x as $k => $v) {
                $r += $v * cos(2 * M_PI * $j * $k / $n);
                $i -= $v * sin(2 * M_PI * $j * $k / $n);
            }
            $mod[] = sqrt($r * $r + $i * $i);
        }

        return $mod;
    }

    /** The aperiodic (non-self-overlapping) templates of length m, as bit strings. */
    public static function aperiodicTemplates(int $m): array
    {
        $out = [];
        for ($v = 0; $v < (1 << $m); $v++) {
            $t = str_pad(decbin($v), $m, '0', STR_PAD_LEFT);
            $ok = true;
            for ($s = 1; $s < $m && $ok; $s++) {
                if (substr($t, 0, $m - $s) === substr($t, $s)) {
                    $ok = false;
                }
            }
            if ($ok) {
                $out[] = $t;
            }
        }

        return $out;
    }

    // 2.7: one p-value per template
    public static function nonOverlappingTemplates(string $e, int $m, int $blocks = 8, ?array $templates = null): array
    {
        $big = intdiv(strlen($e), $blocks);
        $mu = ($big - $m + 1) / 2 ** $m;
        $var = $big * (1 / 2 ** $m - (2 * $m - 1) / 2 ** (2 * $m));
        $parts = [];
        for ($j = 0; $j < $blocks; $j++) {
            $parts[] = substr($e, $j * $big, $big);
        }
        $out = [];
        foreach ($templates ?? self::aperiodicTemplates($m) as $t) {
            $chi2 = 0.0;
            foreach ($parts as $p) {
                $chi2 += (substr_count($p, $t) - $mu) ** 2 / $var; // substr_count = non-overlapping scan
            }
            $out[$t] = Stats::igamc($blocks / 2, $chi2 / 2);
        }

        return $out;
    }

    // 2.8 (m = 9, all-ones template, M = 1032, K = 5, corrected probabilities)
    public static function overlappingTemplate(string $e): float
    {
        $m = 9;
        $big = 1032;
        $pi = [0.364091, 0.185659, 0.139381, 0.100571, 0.0704323, 0.139865];
        $blocks = intdiv(strlen($e), $big);
        $v = array_fill(0, 6, 0);
        for ($i = 0; $i < $blocks; $i++) {
            preg_match_all('/1+/', substr($e, $i * $big, $big), $runs);
            $w = 0;
            foreach ($runs[0] as $r) {
                $w += max(0, strlen($r) - $m + 1);
            }
            $v[min(5, $w)]++;
        }
        $chi2 = 0.0;
        foreach ($pi as $j => $p) {
            $chi2 += ($v[$j] - $blocks * $p) ** 2 / ($blocks * $p);
        }

        return Stats::igamc(5 / 2, $chi2 / 2);
    }

    /** Maurer's statistic f_n (exposed for the worked example). */
    public static function universalStatistic(string $e, int $l, int $q): float
    {
        $k = intdiv(strlen($e), $l) - $q;
        $t = array_fill(0, 1 << $l, 0);
        for ($i = 1; $i <= $q; $i++) {
            $t[bindec(substr($e, ($i - 1) * $l, $l))] = $i;
        }
        $sum = 0.0;
        for ($i = $q + 1; $i <= $q + $k; $i++) {
            $b = bindec(substr($e, ($i - 1) * $l, $l));
            $sum += log($i - $t[$b], 2);
            $t[$b] = $i;
        }

        return $sum / $k;
    }

    // 2.9
    public static function universal(string $e): ?float
    {
        $n = strlen($e);
        $table = [6 => [387840, 5.2177052, 2.954], 7 => [904960, 6.1962507, 3.125], 8 => [2068480, 7.1836656, 3.238],
            9 => [4654080, 8.1764248, 3.311], 10 => [10342400, 9.1723243, 3.356]];
        $l = null;
        foreach ($table as $len => [$min]) {
            if ($n >= $min) {
                $l = $len;
            }
        }
        if ($l === null) {
            return null;
        }
        [, $expected, $variance] = $table[$l];
        $q = 10 * (1 << $l);
        $k = intdiv($n, $l) - $q;
        $fn = self::universalStatistic($e, $l, $q);
        $c = 0.7 - 0.8 / $l + (4 + 32 / $l) * $k ** (-3 / $l) / 15;
        $sigma = $c * sqrt($variance / $k);

        return Stats::erfc(abs($fn - $expected) / (M_SQRT2 * $sigma));
    }

    /** Linear complexity of a bit string (Berlekamp–Massey over GF(2), bitset in GMP). */
    public static function berlekampMassey(string $s): int
    {
        $n = strlen($s);
        $rev = gmp_init(strrev($s), 2); // bit (n-1-k) = s_k
        $c = gmp_init(1);
        $b = gmp_init(1);
        $l = 0;
        $m = -1;
        for ($k = 0; $k < $n; $k++) {
            $window = $rev >> ($n - 1 - $k); // bit i = s_{k-i}
            if (gmp_popcount($c & $window) & 1) {
                $t = $c;
                $c = $c ^ ($b << ($k - $m));
                if ($l <= $k / 2) {
                    $l = $k + 1 - $l;
                    $m = $k;
                    $b = $t;
                }
            }
        }

        return $l;
    }

    // 2.10
    public static function linearComplexity(string $e, int $m): float
    {
        $blocks = intdiv(strlen($e), $m);
        $mu = $m / 2 + (9 + (($m + 1) % 2 === 0 ? 1 : -1)) / 36 - ($m / 3 + 2 / 9) / 2 ** $m;
        $pi = [0.010417, 0.03125, 0.125, 0.5, 0.25, 0.0625, 0.020833];
        $v = array_fill(0, 7, 0);
        for ($i = 0; $i < $blocks; $i++) {
            $l = self::berlekampMassey(substr($e, $i * $m, $m));
            $t = ($m % 2 === 0 ? 1 : -1) * ($l - $mu) + 2 / 9;
            $v[match (true) {
                $t <= -2.5 => 0, $t <= -1.5 => 1, $t <= -0.5 => 2, $t <= 0.5 => 3, $t <= 1.5 => 4, $t <= 2.5 => 5, default => 6
            }]++;
        }
        $chi2 = 0.0;
        foreach ($pi as $j => $p) {
            $chi2 += ($v[$j] - $blocks * $p) ** 2 / ($blocks * $p);
        }

        return Stats::igamc(3, $chi2 / 2);
    }

    /** Counts of every circular overlapping m-bit pattern, then of m-1 … m-depth by marginalising. */
    private static function patternCounts(string $e, int $m, int $depth): array
    {
        $n = strlen($e);
        $ext = $e.substr($e, 0, $m - 1);
        $mask = (1 << $m) - 1;
        $counts = array_fill(0, 1 << $m, 0);
        $w = $m > 1 ? bindec(substr($ext, 0, $m - 1)) : 0;
        for ($i = 0; $i < $n; $i++) {
            $w = (($w << 1) | ($ext[$i + $m - 1] === '1' ? 1 : 0)) & $mask;
            $counts[$w]++;
        }
        $all = [$m => $counts];
        for ($d = 1; $d <= $depth; $d++) {
            $len = $m - $d;
            $c = $len > 0 ? array_fill(0, 1 << $len, 0) : [0 => 0];
            foreach ($counts as $p => $cnt) {
                $c[$len > 0 ? $p >> $d : 0] += $cnt;
            }
            $all[$len] = $c;
        }

        return $all;
    }

    // 2.11
    public static function serial(string $e, int $m): array
    {
        $n = strlen($e);
        $counts = self::patternCounts($e, $m, 2);
        $psi = function (int $len) use ($counts, $n) {
            if ($len <= 0) {
                return 0.0;
            }
            $s = 0.0;
            foreach ($counts[$len] as $c) {
                $s += $c * $c;
            }

            return $s * 2 ** $len / $n - $n;
        };
        $d1 = $psi($m) - $psi($m - 1);
        $d2 = $psi($m) - 2 * $psi($m - 1) + $psi($m - 2);

        return [Stats::igamc(2 ** ($m - 2), $d1 / 2), Stats::igamc(2 ** ($m - 3), $d2 / 2)];
    }

    // 2.12
    public static function approximateEntropy(string $e, int $m): float
    {
        $n = strlen($e);
        $counts = self::patternCounts($e, $m + 1, 1);
        $phi = function (int $len) use ($counts, $n) {
            $s = 0.0;
            foreach ($counts[$len] as $c) {
                if ($c > 0) {
                    $s += ($c / $n) * log($c / $n);
                }
            }

            return $s;
        };
        $apen = $phi($m) - $phi($m + 1);

        return Stats::igamc(2 ** ($m - 1), 2 * $n * (log(2) - $apen) / 2);
    }

    // 2.13
    public static function cumulativeSums(string $e, bool $backward = false): float
    {
        $n = strlen($e);
        if ($backward) {
            $e = strrev($e);
        }
        $s = 0;
        $z = 0;
        for ($i = 0; $i < $n; $i++) {
            $s += $e[$i] === '1' ? 1 : -1;
            $z = max($z, abs($s));
        }
        $sq = sqrt($n);
        $sum1 = 0.0;
        for ($k = (int) ((-$n / $z + 1) / 4); $k <= (int) (($n / $z - 1) / 4); $k++) {
            $sum1 += Stats::phi((4 * $k + 1) * $z / $sq) - Stats::phi((4 * $k - 1) * $z / $sq);
        }
        $sum2 = 0.0;
        for ($k = (int) ((-$n / $z - 3) / 4); $k <= (int) (($n / $z - 1) / 4); $k++) {
            $sum2 += Stats::phi((4 * $k + 3) * $z / $sq) - Stats::phi((4 * $k + 1) * $z / $sq);
        }

        return 1 - $sum1 + $sum2;
    }

    /** The random walk's cycles: list of [state => visits] per cycle. */
    private static function cycles(string $e): array
    {
        $cycles = [];
        $cur = [];
        $s = 0;
        $n = strlen($e);
        for ($i = 0; $i < $n; $i++) {
            $s += $e[$i] === '1' ? 1 : -1;
            if ($s === 0) {
                $cycles[] = $cur;
                $cur = [];
            } else {
                $cur[$s] = ($cur[$s] ?? 0) + 1;
            }
        }
        if ($s !== 0 || $cur) {
            $cycles[] = $cur; // the walk is closed with a final 0
        }

        return $cycles;
    }

    // 2.14: p-values for x = -4…-1, 1…4 (empty when J < max(0.005√n, 500), unless $force)
    public static function randomExcursions(string $e, bool $force = false): array
    {
        $cycles = self::cycles($e);
        $j = count($cycles);
        if (! $force && $j < max(0.005 * sqrt(strlen($e)), 500)) {
            return [];
        }
        $out = [];
        foreach ([-4, -3, -2, -1, 1, 2, 3, 4] as $x) {
            $nu = array_fill(0, 6, 0);
            foreach ($cycles as $c) {
                $nu[min(5, $c[$x] ?? 0)]++;
            }
            $a = abs($x);
            $pi = [1 - 1 / (2 * $a)];
            for ($k = 1; $k <= 4; $k++) {
                $pi[] = 1 / (4 * $x * $x) * (1 - 1 / (2 * $a)) ** ($k - 1);
            }
            $pi[] = 1 / (2 * $a) * (1 - 1 / (2 * $a)) ** 4;
            $chi2 = 0.0;
            foreach ($pi as $k => $p) {
                $chi2 += ($nu[$k] - $j * $p) ** 2 / ($j * $p);
            }
            $out[(string) $x] = Stats::igamc(5 / 2, $chi2 / 2);
        }

        return $out;
    }

    // 2.15: p-values for x = -9…-1, 1…9
    public static function randomExcursionsVariant(string $e, bool $force = false): array
    {
        $cycles = self::cycles($e);
        $j = count($cycles);
        if (! $force && $j < max(0.005 * sqrt(strlen($e)), 500)) {
            return [];
        }
        $visits = [];
        foreach ($cycles as $c) {
            foreach ($c as $state => $v) {
                $visits[$state] = ($visits[$state] ?? 0) + $v;
            }
        }
        $out = [];
        foreach (array_merge(range(-9, -1), range(1, 9)) as $x) {
            $out[(string) $x] = Stats::erfc(abs(($visits[$x] ?? 0) - $j) / sqrt(2 * $j * (4 * abs($x) - 2)));
        }

        return $out;
    }

    /**
     * NIST §4.2 assessment of one p-value stream across m sequences: proportion
     * passing (α = 0.01; minimum p̂ − 3√(p̂(1−p̂)/m)) and uniformity of the
     * p-values (10 bins, P ≥ 0.0001).
     *
     * @return array{sequences:int, passed:int, min_pass:float, proportion_ok:bool, uniformity_p:?float, uniform_ok:bool, ok:bool}
     */
    public static function assess(array $pvalues): array
    {
        $m = count($pvalues);
        $passed = count(array_filter($pvalues, fn ($p) => $p >= self::ALPHA));
        $phat = 1 - self::ALPHA;
        $min = ($phat - 3 * sqrt($phat * self::ALPHA / $m)) * $m;
        $bins = array_fill(0, 10, 0);
        foreach ($pvalues as $p) {
            $bins[min(9, (int) floor($p * 10))]++;
        }
        $uniform = $m >= 55 ? Stats::uniformChiSquare($bins)['p'] : null;

        return [
            'sequences' => $m, 'passed' => $passed, 'min_pass' => $min, 'proportion_ok' => $passed >= $min,
            'uniformity_p' => $uniform, 'uniform_ok' => $uniform === null || $uniform >= 0.0001,
            'ok' => $passed >= $min && ($uniform === null || $uniform >= 0.0001),
        ];
    }
}
