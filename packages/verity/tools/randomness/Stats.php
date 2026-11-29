<?php

namespace RaffleLabs\Verity\Tools\Randomness;

/**
 * Special functions for the randomness tests (no dependencies).
 * igamc = regularised upper incomplete gamma Q(a, x), as in the NIST STS (cephes).
 */
final class Stats
{
    public static function gammaln(float $x): float
    {
        // Lanczos approximation (g = 7, n = 9), ~1e-15 relative.
        static $c = [0.99999999999980993, 676.5203681218851, -1259.1392167224028, 771.32342877765313,
            -176.61502916214059, 12.507343278686905, -0.13857109526572012, 9.9843695780195716e-6, 1.5056327351493116e-7];
        if ($x < 0.5) {
            return log(M_PI / abs(sin(M_PI * $x))) - self::gammaln(1 - $x);
        }
        $x -= 1;
        $a = $c[0];
        $t = $x + 7.5;
        for ($i = 1; $i < 9; $i++) {
            $a += $c[$i] / ($x + $i);
        }

        return 0.5 * log(2 * M_PI) + ($x + 0.5) * log($t) - $t + log($a);
    }

    /** Q(a, x) = Γ(a, x) / Γ(a). */
    public static function igamc(float $a, float $x): float
    {
        if ($x <= 0 || $a <= 0) {
            return 1.0;
        }
        if ($x < $a + 1) {
            return max(0.0, 1.0 - self::series($a, $x));
        }

        return self::fraction($a, $x);
    }

    private static function series(float $a, float $x): float
    {
        $ap = $a;
        $sum = $del = 1.0 / $a;
        for ($n = 0; $n < 1000000; $n++) {
            $ap += 1;
            $del *= $x / $ap;
            $sum += $del;
            if (abs($del) < abs($sum) * 1e-16) {
                break;
            }
        }

        return $sum * exp(-$x + $a * log($x) - self::gammaln($a));
    }

    private static function fraction(float $a, float $x): float
    {
        $tiny = 1e-300;
        $b = $x + 1 - $a;
        $c = 1 / $tiny;
        $d = 1 / $b;
        $h = $d;
        for ($i = 1; $i < 1000000; $i++) {
            $an = -$i * ($i - $a);
            $b += 2;
            $d = $an * $d + $b;
            if (abs($d) < $tiny) {
                $d = $tiny;
            }
            $c = $b + $an / $c;
            if (abs($c) < $tiny) {
                $c = $tiny;
            }
            $d = 1 / $d;
            $del = $d * $c;
            $h *= $del;
            if (abs($del - 1) < 1e-16) {
                break;
            }
        }

        return exp(-$x + $a * log($x) - self::gammaln($a)) * $h;
    }

    public static function erfc(float $x): float
    {
        return $x >= 0 ? self::igamc(0.5, $x * $x) : 2 - self::igamc(0.5, $x * $x);
    }

    /** Standard normal CDF. */
    public static function phi(float $z): float
    {
        return 0.5 * self::erfc(-$z / M_SQRT2);
    }

    /** Upper-tail p-value of a chi-square statistic. */
    public static function chiSquareP(float $chi2, int $df): float
    {
        return self::igamc($df / 2, $chi2 / 2);
    }

    /**
     * Pearson chi-square goodness of fit against equal expected counts.
     *
     * @param  array<int, int>  $counts
     * @return array{chi2: float, df: int, p: float}
     */
    public static function uniformChiSquare(array $counts): array
    {
        $k = count($counts);
        $e = array_sum($counts) / $k;
        $chi2 = 0.0;
        foreach ($counts as $o) {
            $chi2 += ($o - $e) ** 2 / $e;
        }

        return ['chi2' => $chi2, 'df' => $k - 1, 'p' => self::chiSquareP($chi2, $k - 1)];
    }
}
