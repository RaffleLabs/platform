<?php

namespace RaffleLabs\Verity\Console;

use Illuminate\Console\Command;
use RaffleLabs\Verity\Engine\DrawEngine;
use RaffleLabs\Verity\Engine\EntrySnapshot;
use RaffleLabs\Verity\Engine\InstantWinAllocator;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Tools\Randomness\Nist;
use RaffleLabs\Verity\Tools\Randomness\Stats;

require_once __DIR__.'/../../tools/randomness/Nist.php';
require_once __DIR__.'/../../tools/randomness/Stats.php';

/**
 * Evidence that the engine's randomness behaves: (1) the NIST SP 800-22 battery
 * on the exact bits Picker consumes, (2) chi-square tests on simulated main draws
 * (where winners land, per pick) and on instant-win table placement. Writes
 * docs/randomness-report.md. Deterministic given --seed, so anyone can re-run it.
 */
class RandomnessReportCommand extends Command
{
    protected $signature = 'verity:randomness-report
        {--seed= : 64-hex master seed (default: random, recorded in the report)}
        {--sequences=100 : NIST sequences}
        {--bits=1048576 : bits per NIST sequence}
        {--draws=1000000 : simulated main draws}
        {--entries=1000 : entries per simulated draw}
        {--tables=1000000 : simulated instant-win tables}
        {--workers=6 : parallel processes}
        {--out= : report path (default randomness-report.md in the app root)}
        {--part= : internal: draws|tables:FROM:COUNT}';

    protected $description = 'Statistical evidence for the draw engine\'s randomness (NIST SP 800-22 + chi-square)';

    private string $seed;

    public function handle(): int
    {
        $this->seed = $this->option('seed') ?: bin2hex(random_bytes(32));
        Verity::assertSeed($this->seed);
        if ($part = $this->option('part')) {
            [$kind, $from, $count] = explode(':', $part);
            $this->line(json_encode($kind === 'draws' ? $this->drawCounts((int) $from, (int) $count) : $this->tableCounts((int) $from, (int) $count)));

            return self::SUCCESS;
        }

        $t0 = microtime(true);
        $o = fn ($k) => (int) $this->option($k);
        $dir = storage_path('framework/testing/randomness');
        @mkdir($dir, 0777, true);

        $this->info('1/3 Engine bitstream');
        $file = $dir.'/picker-bits.bin';
        $bits = $o('sequences') * $o('bits');
        $this->writeBitstream($file, $bits);

        $this->info("2/3 NIST SP 800-22 on {$o('sequences')} × {$o('bits')} bits, plus draw and table simulations ({$o('workers')} workers)");
        $nistJobs = $this->split($o('sequences'), $o('workers'));
        $drawJobs = $this->split($o('draws'), $o('workers'));
        $tableJobs = $this->split($o('tables'), max(1, intdiv($o('workers'), 2)));
        $procs = [];
        foreach ($nistJobs as [$from, $count]) {
            $procs[] = ['nist', $this->spawn([PHP_BINARY, dirname(__DIR__, 2).'/tools/randomness/sts.php', $file, (string) $o('bits'), (string) $from, (string) $count])];
        }
        foreach ($drawJobs as [$from, $count]) {
            $procs[] = ['draws', $this->spawn($this->self("draws:{$from}:{$count}"))];
        }
        foreach ($tableJobs as [$from, $count]) {
            $procs[] = ['tables', $this->spawn($this->self("tables:{$from}:{$count}"))];
        }
        $nist = [];
        $draws = null;
        $tables = null;
        foreach ($procs as [$kind, [$p, $pipes]]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            if (proc_close($p) !== 0) {
                $this->error("{$kind} worker failed: {$err}");

                return self::FAILURE;
            }
            $data = json_decode(trim(collect(explode("\n", trim($out)))->last()), true);
            if ($kind === 'nist') {
                foreach ($data as $test => $variants) {
                    foreach ($variants as $v => $ps) {
                        $nist[$test][$v] = array_merge($nist[$test][$v] ?? [], $ps);
                    }
                }
            } else {
                ${$kind} = $this->addCounts(${$kind}, $data);
            }
        }

        $this->info('3/3 Writing the report');
        $report = $this->report($nist, $draws, $tables, $bits, microtime(true) - $t0);
        $path = $this->option('out') ?: base_path('randomness-report.md');
        file_put_contents($path, $report['markdown']);
        @unlink($file);
        $this->line($report['summary']);
        $this->info('Written to '.realpath($path));

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }

    /** The exact bits Picker reads: the first 48 bits of HMAC(draw_seed, "pick|{p}|{c}"). */
    private function writeBitstream(string $file, int $bits): void
    {
        $key = Verity::hmac($this->seed, Verity::SPEC.'|draw|RANDOMNESS-REPORT|'.str_repeat('0', 64).'|'.str_repeat('0', 64));
        $fh = fopen($file, 'wb');
        $bytes = intdiv($bits + 7, 8);
        $buf = '';
        for ($i = 0, $written = 0; $written < $bytes; $i++) {
            $buf .= hex2bin(substr(Verity::hmac($key, 'pick|'.$i.'|0'), 0, 12));
            if (strlen($buf) >= 65536) {
                $take = min(strlen($buf), $bytes - $written);
                fwrite($fh, substr($buf, 0, $take));
                $written += $take;
                $buf = '';
            }
        }
        if ($written < $bytes) {
            fwrite($fh, substr($buf, 0, $bytes - $written));
        }
        fclose($fh);
    }

    /** @return array<int, list<mixed>> */
    private function split(int $total, int $workers): array
    {
        $workers = max(1, min($workers, $total));
        $per = intdiv($total, $workers);
        $jobs = [];
        for ($w = 0, $from = 0; $w < $workers; $w++) {
            $count = $w === $workers - 1 ? $total - $from : $per;
            $jobs[] = [$from, $count];
            $from += $count;
        }

        return array_filter($jobs, fn ($j) => $j[1] > 0);
    }

    /** @return list<string> */
    private function self(string $part): array
    {
        $cmd = [PHP_BINARY, $_SERVER['SCRIPT_FILENAME'] ?? base_path('artisan'), 'verity:randomness-report', '--seed='.$this->seed, '--part='.$part];
        foreach (['entries'] as $k) {
            $cmd[] = "--{$k}=".$this->option($k);
        }

        return $cmd;
    }

    /**
     * @param  list<string>  $cmd
     * @return array{resource|false, array<int, resource>}
     */
    private function spawn(array $cmd): array
    {
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());

        return [$p, $pipes];
    }

    /**
     * @param  array<mixed>|null  $into
     * @param  array<mixed>  $add
     * @return array<mixed>
     */
    private function addCounts(?array $into, array $add): array
    {
        if ($into === null) {
            return $add;
        }
        foreach ($add as $k => $v) {
            if (is_array($v)) {
                $into[$k] = $this->addCounts($into[$k] ?? null, $v);
            } else {
                $into[$k] = ($into[$k] ?? 0) + $v;
            }
        }

        return $into;
    }

    /**
     * Simulated main draws: 3 winners from N entries each, every draw with its own seed and beacon.
     *
     * @return array<string, array<int, mixed>|int>
     */
    private function drawCounts(int $from, int $count): array
    {
        $n = (int) $this->option('entries');
        $entries = [];
        for ($i = 1; $i <= $n; $i++) {
            $entries[] = ['ticket' => $i, 'owner' => EntrySnapshot::ownerTag('ORD-'.$i)];
        }
        $picks = [1 => array_fill(0, $n, 0), 2 => array_fill(0, $n, 0), 3 => array_fill(0, $n, 0)];
        $pairs = array_fill(0, 100, 0);
        $duplicates = 0;
        for ($d = $from; $d < $from + $count; $d++) {
            $seed = hash('sha256', $this->seed.'|draw-seed|'.$d);
            $beacon = hash('sha256', $this->seed.'|beacon|'.$d);
            $w = DrawEngine::run('SIM-'.$d, $seed, $entries, $beacon, 3)['winners'];
            foreach ($w as $x) {
                $picks[$x['position']][$x['ticket'] - 1]++;
            }
            $duplicates += count(array_unique(array_column($w, 'ticket'))) < 3 ? 1 : 0;
            $pairs[intdiv(($w[0]['ticket'] - 1) * 10, $n) * 10 + intdiv(($w[1]['ticket'] - 1) * 10, $n)]++;
        }

        return ['picks' => $picks, 'pairs' => $pairs, 'duplicates' => $duplicates, 'n' => $count];
    }

    /**
     * Simulated instant-win tables: 1,000 tickets, prizes 1 + 3 + 6 = 10 winning numbers each.
     *
     * @return array<string, array<int|string, mixed>|int>
     */
    private function tableCounts(int $from, int $count): array
    {
        $max = 1000;
        $prizes = [['prize' => 'top', 'quantity' => 1], ['prize' => 'mid', 'quantity' => 3], ['prize' => 'low', 'quantity' => 6]];
        $by = ['top' => array_fill(0, $max, 0), 'mid' => array_fill(0, $max, 0), 'low' => array_fill(0, $max, 0)];
        $decile = array_fill(0, 10, 0);
        $bad = 0;
        for ($t = $from; $t < $from + $count; $t++) {
            $table = InstantWinAllocator::allocate('SIM-'.$t, hash('sha256', $this->seed.'|table|'.$t), $max, $prizes);
            $bad += count(array_unique(array_column($table, 'ticket'))) === 10 ? 0 : 1;
            foreach ($table as $r) {
                $by[$r['prize']][$r['ticket'] - 1]++;
                $decile[intdiv($r['ticket'] - 1, 100)]++;
            }
        }

        return ['by' => $by, 'decile' => $decile, 'bad' => $bad, 'n' => $count];
    }

    /**
     * @param  array<string, mixed>  $nist
     * @param  array<string, mixed>  $draws
     * @param  array<string, mixed>  $tables
     * @return array<string, bool|string>
     */
    private function report(array $nist, array $draws, array $tables, int $bits, float $seconds): array
    {
        $o = fn ($k) => (int) $this->option($k);
        $rows = [];
        $templates = null;
        $failed = 0;
        $expectedFailures = 0.0;
        foreach ($nist as $test => $variants) {
            foreach ($variants as $ps) {
                $expectedFailures += self::chanceOfFailing(count($ps));
            }
            if ($test === 'NonOverlappingTemplate') {
                $assessed = array_map(fn ($ps) => Nist::assess($ps), $variants);
                $pass = count(array_filter($assessed, fn ($a) => $a['ok']));
                $worst = collect($assessed)->sortBy('passed')->first();
                $templates = [$pass, count($assessed)];
                $failed += count($assessed) - $pass;
                $chance = count($assessed) * self::chanceOfFailing($worst['sequences']);
                $ok = count($assessed) - $pass <= self::poissonBound($chance);
                $rows[] = [$test, count($assessed).' templates', $worst['sequences'], "{$pass}/".count($assessed).' templates pass (worst '.$worst['passed'].'/'.$worst['sequences'].'; '.number_format($chance, 1).' failures expected by chance)', '—', $ok];

                continue;
            }
            foreach ($variants as $v => $ps) {
                if (! $ps) {
                    $rows[] = [$test, $v ?: '—', 0, 'not applicable (too few cycles)', '—', true];

                    continue;
                }
                $a = Nist::assess($ps);
                $failed += $a['ok'] ? 0 : 1;
                $label = match (true) {
                    $v === '' => '—',
                    str_starts_with($test, 'RandomExcursions') => "x = {$v}",
                    $test === 'Serial' => ((string) $v === '1' ? '∇ψ²' : '∇²ψ²'),
                    default => (string) $v,
                };
                $rows[] = [$test, $label, $a['sequences'], "{$a['passed']}/{$a['sequences']} (min ".number_format($a['min_pass'], 2).')',
                    $a['uniformity_p'] === null ? '—' : sprintf('%.4f', $a['uniformity_p']), $a['ok']];
            }
        }

        // Battery verdict (NIST §4.2.1: with many tests some failures are expected): the number of
        // failing p-value streams must be within the 99.9% bound of what a perfect generator gives.
        $streams = collect($nist)->flatten(1)->count();
        $bound = self::poissonBound($expectedFailures);
        $nistOk = $failed <= $bound;

        $chi = [];
        foreach ([1, 2, 3] as $p) {
            $chi[] = ["Main draw: pick {$p} by ticket position", Stats::uniformChiSquare($draws['picks'][$p])];
        }
        $all = array_map(fn ($a, $b, $c) => $a + $b + $c, $draws['picks'][1], $draws['picks'][2], $draws['picks'][3]);
        $chi[] = ['Main draw: all picks by ticket position', Stats::uniformChiSquare($all)];
        $chi[] = ['Main draw: pick 1 × pick 2 (10 × 10 deciles; pick 2 is drawn without replacement, so the diagonal expects slightly fewer)', $this->pairChi($draws['pairs'], $o('entries'))];
        foreach (['top' => 'top prize (1 per table)', 'mid' => 'middle prize (3 per table)', 'low' => 'low prize (6 per table)'] as $k => $label) {
            $chi[] = ["Instant-win table: {$label} by ticket number", Stats::uniformChiSquare($tables['by'][$k])];
        }
        $chi[] = ['Instant-win table: all winning numbers by decile', Stats::uniformChiSquare($tables['decile'])];
        $chiOk = collect($chi)->every(fn ($c) => $c[1]['p'] >= 0.001) && $draws['duplicates'] === 0 && $tables['bad'] === 0;

        $yes = fn ($b) => $b ? 'PASS' : '**FAIL**';
        $md = "# Randomness report — Verity draw engine\n\n"
            .'Generated '.now('Europe/London')->format('j F Y, H:i T').' by `php artisan verity:randomness-report` ('.round($seconds / 60, 1)." min).\n\n"
            .'**Overall: '.($nistOk && $chiOk ? 'PASS' : 'FAIL')."** — NIST SP 800-22: {$yes($nistOk)} · chi-square simulations: {$yes($chiOk)}\n\n"
            ."## What was tested\n\n"
            ."Verity picks winners with rejection sampling from an HMAC-SHA256 stream (`app/Verity/Picker.php`): it reads the first 48 bits of `HMAC(draw_seed, \"pick|{position}|{counter}\")`. Instant-win tables use the same sampler keyed from the server seed (`InstantWinAllocator`). Two kinds of evidence:\n\n"
            ."1. **The raw bits** the sampler consumes, run through the full NIST SP 800-22 Rev. 1a battery (15 tests, pure-PHP implementation in `tools/randomness/`, checked against the spec's worked examples in `tests/Unit/NistTest.php`).\n"
            ."2. **The outcomes**: simulated draws and instant-win tables through the real engine (`DrawEngine::run`, `InstantWinAllocator::allocate`), with chi-square goodness-of-fit tests that every ticket is equally likely.\n\n"
            ."Reproduce exactly: `php artisan verity:randomness-report --seed={$this->seed}` (same sizes as below).\n\n"
            ."## 1. NIST SP 800-22 on the sampler's bits\n\n"
            .'- Sample: **'.number_format($bits).' bits** = '.$o('sequences').' sequences × '.number_format($o('bits'))." bits, the concatenated 48-bit values Picker reads (`pick|i|0` for i = 0, 1, 2 …) under a draw seed derived from the master seed.\n"
            ."- Parameters: NIST defaults for 1 Mbit sequences — block frequency M = 128; non-overlapping templates m = 9 (all 148 aperiodic templates), overlapping m = 9; linear complexity M = 500; serial m = 16; approximate entropy m = 10; universal L = 7, Q = 1280.\n"
            ."- Assessment (NIST §4.2): a stream passes if the proportion of sequences with p ≥ 0.01 is at least p̂ − 3√(p̂(1−p̂)/m) (p̂ = 0.99) **and** its p-values are uniform (10-bin chi-square, P ≥ 0.0001). Random excursions tests only apply to sequences with ≥ 500 cycles, so they run on fewer sequences.\n\n"
            ."- Battery verdict: there are {$streams} p-value streams (148 of them templates), so a few chance failures are expected even from a perfect generator — NIST §4.2.1 says to judge the battery as a whole. Expected chance failures: **".number_format($expectedFailures, 1)."**; allowed (99.9% Poisson bound): **{$bound}**; observed: **{$failed}** → {$yes($nistOk)}.\n\n"
            ."| Test | Variant | Sequences | Passing p ≥ 0.01 | Uniformity P | Result |\n|---|---|---:|---|---:|---|\n";
        foreach ($rows as [$t, $v, $s, $prop, $u, $ok]) {
            $md .= "| {$t} | {$v} | {$s} | {$prop} | {$u} | {$yes($ok)} |\n";
        }
        $md .= "\n## 2. Chi-square tests on outcomes\n\n"
            .'- **Main draws:** '.number_format($o('draws')).' simulated draws, each over '.number_format($o('entries')).' entries with its own seed and beacon value, 3 winners each (without replacement). Expected per ticket per pick: '.number_format($o('draws') / $o('entries')).'. Draws with a repeated winner: **'.$draws['duplicates']."**.\n"
            .'- **Instant-win tables:** '.number_format($o('tables')).' simulated tables of 1,000 tickets with 1 + 3 + 6 prizes. Tables with a repeated ticket: **'.$tables['bad']."**.\n"
            ."- Pass if p ≥ 0.001 (a family of ten tests; at 0.01 one chance failure in ten runs would be expected).\n\n"
            ."| Test | Bins | χ² | df | p | Result |\n|---|---:|---:|---:|---:|---|\n";
        foreach ($chi as [$label, $c]) {
            $md .= "| {$label} | ".($c['df'] + 1).' | '.number_format($c['chi2'], 1)." | {$c['df']} | ".sprintf('%.4f', $c['p'])." | {$yes($c['p'] >= 0.001)} |\n";
        }
        $md .= "\n## Reading this\n\n"
            ."A p-value is the chance of a result at least this uneven if the engine were perfectly fair. Under a fair engine p-values are spread evenly between 0 and 1, so a single low value is expected now and then; NIST's assessment looks at proportions and uniformity across many sequences for that reason. Nothing here can prove randomness — no test can — but a biased sampler (for example `x mod n` without rejection, or a weak generator) fails these tests quickly. For the full method see NIST SP 800-22 Rev. 1a and `docs/SECURITY.md`.\n";

        $summary = 'NIST: '.($nistOk ? 'PASS' : 'FAIL').($templates ? " (templates {$templates[0]}/{$templates[1]})" : '').' · chi-square: '.($chiOk ? 'PASS' : 'FAIL');

        return ['markdown' => $md, 'summary' => $summary, 'ok' => $nistOk && $chiOk];
    }

    /** Chance that one stream of m truly random p-values fails NIST's proportion or uniformity check. */
    public static function chanceOfFailing(int $m): float
    {
        if ($m < 1) {
            return 0.0;
        }
        $min = (0.99 - 3 * sqrt(0.99 * 0.01 / $m)) * $m;
        $maxFailures = $m - (int) ceil($min); // more than this many p < 0.01 fails
        $tail = 0.0;
        for ($k = $maxFailures + 1; $k <= $m; $k++) {
            $tail += exp(Stats::gammaln($m + 1) - Stats::gammaln($k + 1) - Stats::gammaln($m - $k + 1) + $k * log(0.01) + ($m - $k) * log(0.99));
        }

        return min(1.0, $tail + ($m >= 55 ? 0.0001 : 0.0));
    }

    /** Smallest k with P(Poisson(λ) ≤ k) ≥ 0.999. */
    public static function poissonBound(float $lambda): int
    {
        $p = exp(-$lambda);
        $cdf = $p;
        for ($k = 0; $cdf < 0.999 && $k < 10000; $k++) {
            $p *= $lambda / ($k + 1);
            $cdf += $p;
        }

        return $k;
    }

    /**
     * Pick 1 × pick 2 deciles: expected counts account for sampling without replacement.
     *
     * @param  array<int, int>  $pairs
     * @return array<string, float|int>
     */
    private function pairChi(array $pairs, int $n): array
    {
        $total = array_sum($pairs);
        $chi2 = 0.0;
        $size = $n / 10;
        foreach ($pairs as $cell => $obs) {
            $same = intdiv($cell, 10) === $cell % 10;
            $e = $total * 0.1 * ($same ? ($size - 1) / ($n - 1) : $size / ($n - 1));
            $chi2 += ($obs - $e) ** 2 / $e;
        }

        return ['chi2' => $chi2, 'df' => 99, 'p' => Stats::chiSquareP($chi2, 99)];
    }
}
