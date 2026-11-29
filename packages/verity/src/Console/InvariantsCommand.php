<?php

namespace RaffleLabs\Verity\Console;

use Illuminate\Console\Command;
use RaffleLabs\Verity\Support\Invariants;

/**
 * Whole-database consistency checks over the engine's tables (RaffleLabs\Verity\Support\Invariants): entry
 * numbers and counts, instant-win tables, every drawn competition re-run, closes and draws against the
 * audit chain, the chain itself, and carry-overs. Nightly; recorded on the audit chain (check.run,
 * check = invariants) and alerted on failure.
 */
class InvariantsCommand extends Command
{
    use RunsForEachOperator;

    protected $signature = 'verity:invariants {--json : Print the results as JSON} {--bls : Also re-check drand signatures (about a second per draw)}
        {--tenant= : On a multi-operator platform, run for this operator only}';

    protected $description = 'Check the engine tables for broken invariants (entries, draws, redraws, carry-overs, the audit chain)';

    public function handle(): int
    {
        return $this->forEachOperator(fn () => (int) $this->laravel->call([$this, 'handleForOperator']));
    }

    public function handleForOperator(): int
    {
        $rows = Invariants::runAndRecord((bool) $this->option('bls'));
        $failing = array_filter($rows, fn ($r) => ! $r['ok']);
        if ($this->option('json')) {
            $this->line((string) json_encode(['ok' => ! $failing, 'checks' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            foreach ($rows as $r) {
                $r['ok'] ? $this->line("  ok    {$r['label']}") : $this->error("  FAIL  {$r['label']} ({$r['failures']}): {$r['detail']}");
            }
            $failing
                ? $this->error(count($failing).' of '.count($rows).' invariant checks FAILED.')
                : $this->info('All '.count($rows).' invariant checks pass.');
        }

        return $failing ? self::FAILURE : self::SUCCESS;
    }
}
