<?php

namespace RaffleLabs\Verity\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Services\DrawService;

/**
 * The one exception to "terms are fixed once entries are sold": pushing a live competition's closing
 * time later (e.g. after an outage). Never earlier, always with a reason on the public audit chain.
 */
class ExtendCommand extends Command
{
    use RunsForEachOperator;

    protected $signature = 'verity:extend {competition : ref or slug} {until : new closing time, "Y-m-d H:i" in --tz} {--reason= : why (recorded publicly on the audit log)} {--tz=UTC : time zone of until}
        {--tenant= : On a multi-operator platform, run for this operator only}';

    protected $description = 'Extend a live competition\'s closing time (audited exception)';

    public function handle(): int
    {
        return $this->forEachOperator(fn () => (int) $this->laravel->call([$this, 'handleForOperator']), true);
    }

    public function handleForOperator(DrawService $draws): int
    {
        $c = Competition::query()->where('ref', $this->argument('competition'))->orWhere('slug', $this->argument('competition'))->first();
        if (! $c) {
            $this->error('No such competition.');

            return self::FAILURE;
        }
        try {
            $until = CarbonImmutable::createFromFormat('Y-m-d H:i', (string) $this->argument('until'), (string) $this->option('tz'));
        } catch (\Throwable) {
            $until = null;
        }
        if (! $until) {
            $this->error('Give the new closing time as "Y-m-d H:i".');

            return self::FAILURE;
        }
        try {
            $c = $draws->extend($c, $until, (string) $this->option('reason'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("{$c->ref} now closes ".$c->closes_at->copy()->utc()->format('Y-m-d H:i').' UTC (recorded on the audit log).');

        return self::SUCCESS;
    }
}
