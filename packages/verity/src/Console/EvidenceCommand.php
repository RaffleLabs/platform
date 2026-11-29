<?php

namespace RaffleLabs\Verity\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RaffleLabs\Verity\Engine\DrawEngine;
use RaffleLabs\Verity\Engine\EntrySnapshot;
use RaffleLabs\Verity\Engine\HmacDrbg;
use RaffleLabs\Verity\Engine\InstantWinAllocator;
use RaffleLabs\Verity\Engine\Picker;
use RaffleLabs\Verity\Engine\Sampler;
use RaffleLabs\Verity\Engine\Verity;
use RaffleLabs\Verity\Engine\VerityTwo;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Services\EntryAllocator;

/**
 * Applied randomness evidence: runs the real selection code many times with fixed,
 * published seeds and streams the raw outcomes to CSV, for
 * tools/verity-evidence/applied_stats.py (scripts/verity-evidence.sh, stage applied).
 * Local / testing only: it is a test harness, and pickNumbers runs against a private
 * in-memory SQLite database, never the app's.
 *
 * Seeds follow docs/verity/test-vectors.json: draw d of test {label} uses
 *   server_seed = SHA-256("verity-evidence|seed|{label}|{d}")
 *   beacon      = SHA-256("verity-evidence|beacon|{label}|{d}")
 * and the entry list i = 0 .. N-1: ticket i + 1, owner owner_tag("ORD-" + i).
 *
 * Main draws: the first --check draws of every case go through the full
 * VerityTwo::run / DrawEngine::run and must equal the fast path used for the rest,
 * which is the same code minus re-hashing the (unchanged) entry list each draw:
 * VERITY-2 drawSeedMaterial -> HmacDrbg -> Sampler::firstK; VERITY-1 the draw-seed
 * HMAC -> Picker::sample with the shrinking pool. A mismatch stops the command.
 */
class EvidenceCommand extends Command
{
    protected $signature = 'verity:evidence
        {test : single | multi | instant | allocation | shapes}
        {--spec=VERITY-2 : VERITY-2 or VERITY-1 (single, multi, instant)}
        {--n=* : entry counts (single, multi)}
        {--k=1 : winners per draw (multi; the last ones are the redraw sequence)}
        {--draws=100000 : draws, tables or purchases per case}
        {--check=2000 : draws per case also run through the full engine entry point}
        {--case= : instant: table shape a|b; allocation: scenario sparse|dense|sets-sparse|sets-dense}
        {--out= : CSV file (default stdout)}';

    protected $description = 'Applied randomness evidence: run the real draw / instant-table / allocation code with published seeds and write the outcomes as CSV (local and testing only)';

    /** Instant-win table shapes: max tickets and prize tiers (slot order). */
    public const INSTANT_SHAPES = [
        'a' => ['max' => 1000, 'prizes' => [['prize' => 'P1', 'quantity' => 1], ['prize' => 'P2', 'quantity' => 4], ['prize' => 'P3', 'quantity' => 20], ['prize' => 'P4', 'quantity' => 75]]],
        'b' => ['max' => 50, 'prizes' => [['prize' => 'A', 'quantity' => 5], ['prize' => 'B', 'quantity' => 15], ['prize' => 'C', 'quantity' => 30]]],
    ];

    /** pickNumbers scenarios: max tickets, sold count, tickets per purchase. */
    public const ALLOCATION = [
        'sparse' => ['max' => 1000, 'sold' => 300, 'quantity' => 5],
        'dense' => ['max' => 1000, 'sold' => 800, 'quantity' => 10],
        'sets-sparse' => ['max' => 40, 'sold' => 8, 'quantity' => 3],
        'sets-dense' => ['max' => 12, 'sold' => 4, 'quantity' => 3],
    ];

    /** @var resource|null */
    private $fh;

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('verity:evidence only runs in local or testing environments.');

            return self::FAILURE;
        }
        // A full engine run at N = 999,999 holds the entry list twice (about 1 GB).
        ini_set('memory_limit', '2G');
        $out = $this->option('out');
        $this->fh = $out ? fopen($out, 'wb') : STDOUT;
        $draws = (int) $this->option('draws');

        $ok = match ($this->argument('test')) {
            'single' => $this->draws($draws, 1),
            'multi' => $this->draws($draws, (int) $this->option('k')),
            'instant' => $this->instant($draws),
            'allocation' => $this->allocation($draws),
            'shapes' => (bool) fwrite($this->fh, json_encode(self::INSTANT_SHAPES, JSON_PRETTY_PRINT)."\n"),
            default => null,
        };
        if ($out) {
            fclose($this->fh);
        }
        if ($ok === null) {
            $this->error('Unknown test.');

            return self::FAILURE;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private static function seed(string $label, int $d): string
    {
        return hash('sha256', 'verity-evidence|seed|'.$label.'|'.$d);
    }

    private static function beacon(string $label, int $d): string
    {
        return hash('sha256', 'verity-evidence|beacon|'.$label.'|'.$d);
    }

    /** @return list<array{ticket: int, owner: string}> */
    private static function entries(int $n): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = ['ticket' => $i + 1, 'owner' => EntrySnapshot::ownerTag('ORD-'.$i)];
        }

        return $out;
    }

    /** Main draws: one CSV row per draw with the winners' indices into the ticket-sorted entry list (position order). */
    private function draws(int $draws, int $k): bool
    {
        $spec = $this->option('spec');
        $check = (int) $this->option('check');
        $ns = array_map('intval', $this->option('n'));
        $cols = ['spec', 'n', 'k', 'draw'];
        for ($p = 1; $p <= $k; $p++) {
            $cols[] = 'w'.$p;
        }
        if ($k === 1) {
            $cols[] = 'discarded';
        }
        fwrite($this->fh, implode(',', $cols)."\n");

        foreach ($ns as $n) {
            $label = "{$spec}|n{$n}|k{$k}";
            $ref = 'VTY-EVIDENCE-'.$n;
            $entries = self::entries($n);
            $hash = $spec === VerityTwo::SPEC ? VerityTwo::entriesHash($ref, $entries) : EntrySnapshot::hash($ref, $entries);
            // A full run re-hashes all N entries, so large N gets fewer full checks (at least 10).
            $checks = min($check, max(10, intdiv(4_000_000, $n)));
            $started = microtime(true);
            $buffer = '';
            for ($d = 0; $d < $draws; $d++) {
                $seed = self::seed($label, $d);
                $beacon = self::beacon($label, $d);
                [$idx, $discarded] = $spec === VerityTwo::SPEC
                    ? self::fastTwo($ref, $seed, $beacon, $hash, $n, $k)
                    : self::fastOne($ref, $seed, $beacon, $hash, $n, $k);
                if ($d < $checks) {
                    $full = $spec === VerityTwo::SPEC
                        ? VerityTwo::run($ref, $seed, $entries, $beacon, $k)
                        : DrawEngine::run($ref, $seed, $entries, $beacon, $k);
                    // VERITY-1 reports the index into the shrinking pool; the ticket is the same either way.
                    if (array_map(fn ($w) => $w['ticket'] - 1, $full['winners']) !== $idx) {
                        $this->error("Fast path differs from the engine: {$label} draw {$d}");

                        return false;
                    }
                }
                $buffer .= $spec.','.$n.','.$k.','.$d.','.implode(',', $idx).($k === 1 ? ','.$discarded : '')."\n";
                if (strlen($buffer) > 1 << 16) {
                    fwrite($this->fh, $buffer);
                    $buffer = '';
                }
            }
            fwrite($this->fh, $buffer);
            $this->components->info(sprintf('%s N=%d k=%d: %d draws in %.1fs (first %d checked against the full engine)', $spec, $n, $k, $draws, microtime(true) - $started, min($checks, $draws)));
        }

        return true;
    }

    /**
     * VERITY-2 main draw after the entries hash: exactly VerityTwo::run's selection.
     *
     * @return list<int|list<mixed>>
     */
    private static function fastTwo(string $ref, string $seed, string $beacon, string $entriesHash, int $n, int $k): array
    {
        [$entropy, $nonce, $personalisation] = VerityTwo::drawSeedMaterial($ref, $seed, $beacon, $entriesHash);
        $picks = Sampler::firstK(new HmacDrbg($entropy, $nonce, $personalisation), $n, $k);

        return [array_column($picks, 'value'), $picks[0]['discarded'] ?? 0];
    }

    /**
     * VERITY-1 main draw after the entries hash: DrawEngine::run's selection, as original indices.
     *
     * @return list<mixed>
     */
    private static function fastOne(string $ref, string $seed, string $beacon, string $entriesHash, int $n, int $k): array
    {
        $drawSeed = Verity::hmac($seed, Verity::SPEC.'|draw|'.$ref.'|'.$entriesHash.'|'.$beacon);
        $pool = $k === 1 ? null : range(0, $n - 1);
        $idx = [];
        $counter = 0;
        for ($p = 1; $p <= $k; $p++) {
            $s = Picker::sample($drawSeed, 'pick|'.$p, $n - $p + 1);
            if ($pool === null) {
                $idx[] = $s['value'];
            } else {
                $idx[] = $pool[$s['value']];
                array_splice($pool, $s['value'], 1);
            }
            $counter = $p === 1 ? $s['counter'] : $counter;
        }

        return [$idx, $counter];
    }

    /** Instant-win tables: one row per table, the ticket number of each slot (slot order). */
    private function instant(int $tables): bool
    {
        $spec = $this->option('spec');
        $shapeKey = $this->option('case') ?: 'a';
        $shape = self::INSTANT_SHAPES[$shapeKey];
        $slots = array_sum(array_column($shape['prizes'], 'quantity'));
        $cols = ['spec', 'shape', 'table'];
        for ($s = 1; $s <= $slots; $s++) {
            $cols[] = 's'.$s;
        }
        fwrite($this->fh, implode(',', $cols)."\n");
        $started = microtime(true);
        $buffer = '';
        for ($t = 0; $t < $tables; $t++) {
            $ref = 'VTY-EVIDENCE-IW-'.$t;
            $seed = self::seed("{$spec}|instant|{$shapeKey}", $t);
            $table = $spec === VerityTwo::SPEC
                ? VerityTwo::allocate($ref, $seed, $shape['max'], $shape['prizes'])
                : InstantWinAllocator::allocate($ref, $seed, $shape['max'], $shape['prizes']);
            $bySlot = [];
            foreach ($table as $row) {
                $bySlot[$row['slot']] = $row['ticket'];
            }
            ksort($bySlot);
            if (count($bySlot) !== $slots || count(array_unique($bySlot)) !== $slots) {
                $this->error("Table {$t}: wrong number of distinct prize tickets.");

                return false;
            }
            $buffer .= $spec.','.$shapeKey.','.$t.','.implode(',', $bySlot)."\n";
            if (strlen($buffer) > 1 << 16) {
                fwrite($this->fh, $buffer);
                $buffer = '';
            }
        }
        fwrite($this->fh, $buffer);
        $this->components->info(sprintf('%s instant shape %s: %d tables in %.1fs', $spec, $shapeKey, $tables, microtime(true) - $started));

        return true;
    }

    /**
     * EntryAllocator::pickNumbers against a private in-memory database: a competition
     * with a fixed set of sold numbers; one row per purchase with the numbers picked.
     * pickNumbers uses the OS CSPRNG (Random\Randomizer), so this part is not seeded.
     */
    private function allocation(int $purchases): bool
    {
        $key = $this->option('case') ?: 'sparse';
        $sc = self::ALLOCATION[$key];
        config(['database.connections.verity_evidence' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        config(['database.default' => 'verity_evidence']);
        DB::purge('verity_evidence');
        Schema::create('verity_entries', function ($t) {
            $t->id();
            $t->unsignedBigInteger('competition_id');
            $t->unsignedInteger('number');
            $t->unique(['competition_id', 'number']);
        });
        // The sold numbers: the first `sold` values of a published shuffle of 1 .. max.
        $drbg = new HmacDrbg(hash('sha256', 'verity-evidence|allocation|'.$key, true), '', 'sold numbers');
        $sold = array_map(fn ($s) => $s['value'] + 1, Sampler::firstK($drbg, $sc['max'], $sc['sold']));
        sort($sold);
        foreach (array_chunk($sold, 400) as $chunk) {
            DB::table('verity_entries')->insert(array_map(fn ($n) => ['competition_id' => 1, 'number' => $n], $chunk));
        }
        $competition = new Competition;
        $competition->id = 1;
        $competition->max_tickets = $sc['max'];
        $competition->tickets_sold = $sc['sold'];

        fwrite($this->fh, '# scenario '.$key.' max '.$sc['max'].' sold '.implode(' ', $sold)."\n");
        $cols = ['scenario', 'purchase'];
        for ($q = 1; $q <= $sc['quantity']; $q++) {
            $cols[] = 'n'.$q;
        }
        fwrite($this->fh, implode(',', $cols)."\n");
        $service = app(EntryAllocator::class);
        $soldSet = array_flip($sold);
        $started = microtime(true);
        $buffer = '';
        for ($p = 0; $p < $purchases; $p++) {
            $picked = $service->pickNumbers($competition, $sc['quantity']);
            if (count($picked) !== $sc['quantity'] || count(array_unique($picked)) !== count($picked)) {
                $this->error("Purchase {$p}: wrong count or a repeated number.");

                return false;
            }
            foreach ($picked as $n) {
                if (isset($soldSet[$n]) || $n < 1 || $n > $sc['max']) {
                    $this->error("Purchase {$p}: picked {$n}, which is sold or out of range.");

                    return false;
                }
            }
            $buffer .= $key.','.$p.','.implode(',', $picked)."\n";
            if (strlen($buffer) > 1 << 16) {
                fwrite($this->fh, $buffer);
                $buffer = '';
            }
        }
        fwrite($this->fh, $buffer);
        $this->components->info(sprintf('allocation %s: %d purchases in %.1fs', $key, $purchases, microtime(true) - $started));

        return true;
    }
}
