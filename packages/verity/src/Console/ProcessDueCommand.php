<?php

namespace RaffleLabs\Verity\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RaffleLabs\Verity\Engine\Drand;
use RaffleLabs\Verity\Events\ProcessedDue;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Services\Alerts;
use RaffleLabs\Verity\Services\BeaconNotReady;
use RaffleLabs\Verity\Services\Carryovers;
use RaffleLabs\Verity\Services\DrawService;
use RaffleLabs\Verity\Services\InstantAdditions;
use RaffleLabs\Verity\Services\Publisher;
use RaffleLabs\Verity\Services\Redraws;
use RaffleLabs\Verity\Tenancy\Tenancy;

/**
 * The engine's clock, every minute: publishes scheduled drafts, closes competitions whose end time
 * has passed (or that sold out, or whose instant wins have all gone), draws them once the committed
 * drand round is out, finishes carry-overs, runs scheduled redraws, and alerts on a stuck draw. Each step
 * is safe to repeat. The host hooks in through the events it dispatches (CompetitionClosed,
 * CompetitionDrawn, WinnerDrawn, EntriesCarried, … and ProcessedDue with this run's counts).
 */
class ProcessDueCommand extends Command
{
    use RunsForEachOperator;

    public const HEARTBEAT = 'verity.process-due.last';

    protected $signature = 'verity:process-due
        {--tenant= : On a multi-operator platform, run for this operator only}';

    protected $description = 'Close finished competitions and run any draws, carry-overs and redraws that are due';

    public function handle(): int
    {
        return $this->forEachOperator(fn () => (int) $this->laravel->call([$this, 'handleForOperator']));
    }

    public function handleForOperator(DrawService $draws, Publisher $publisher, Carryovers $carryovers, Redraws $redraws): int
    {
        Cache::forever(Tenancy::cacheKey(self::HEARTBEAT), now()->getTimestamp());
        $done = ['published' => 0, 'closed' => 0, 'carried' => 0, 'void' => 0, 'drawn' => 0, 'carry_completed' => 0, 'redrawn' => 0];

        // Scheduled publishing: drafts whose publish time has come go live (prizes are already fixed in the draft).
        Competition::query()->where('status', 'draft')->whereNotNull('publish_at')->where('publish_at', '<=', now())->where('closes_at', '>', now())
            ->each(function (Competition $c) use ($publisher, &$done) {
                try {
                    $publisher->goLive($c, true);
                    $done['published']++;
                    $this->info("Published {$c->ref} (scheduled)");
                } catch (\Throwable $e) {
                    $this->line("{$c->ref}: {$e->getMessage()}");
                }
            });

        // Instant-prize additions whose round is out are sealed before anything closes (spec §17).
        try {
            if ($n = app(InstantAdditions::class)->sealDue()) {
                $done['additions_sealed'] = $n;
            }
        } catch (\Throwable $e) {
            $this->line('Sealing instant-prize additions: '.$e->getMessage());
        }

        Competition::query()->where('status', 'live')
            ->where(fn ($q) => $q->where('closes_at', '<=', now())->orWhereColumn('tickets_sold', '>=', 'max_tickets')
                // Instant-win-only competitions end early once every winning ticket has gone.
                ->orWhere(fn ($q) => $q->where('winner_count', 0)->whereNotNull('instant_table_hash')
                    ->whereNotExists(fn ($s) => $s->from('verity_instant_tickets')->whereColumn('verity_instant_tickets.competition_id', 'verity_competitions.id')
                        ->whereNotExists(fn ($t) => $t->from('verity_entries')->whereColumn('verity_entries.instant_ticket_id', 'verity_instant_tickets.id')))))
            ->each(function (Competition $c) use ($draws, &$done) {
                // One competition that can't close (or one another process just closed) mustn't stop the rest.
                try {
                    if (Carryovers::hasMinimum($c)) {
                        $c = $draws->close($c);
                        $c->status === 'carried' ? $done['carried']++ : $done['closed']++;
                        $c->status === 'carried'
                            ? $this->warn("{$c->ref} closed with {$c->entries_count} entries, under its minimum of {$c->min_entries}: carried over.")
                            : $this->info("Closed {$c->ref} ({$c->entries_count} entries)");

                        return;
                    }
                    if ($draws->voidIfEmpty($c)) {
                        $done['void']++;
                        $this->warn("{$c->ref} ended with no entries: void.");

                        return;
                    }
                    $c = $draws->close($c);
                    $done['closed']++;
                    $this->info("Closed {$c->ref} ({$c->entries_count} entries)");
                } catch (\Throwable $e) {
                    report($e);
                    $this->error("{$c->ref}: {$e->getMessage()}");
                }
            });

        $stuck = [];
        // An external draw (spec §16.2) waits for the host to record its result, not for a drand round.
        Competition::query()->where('status', 'closed')->where('draw_method', Competition::METHOD_VERITY)->each(function (Competition $c) use ($draws, &$done, &$stuck) {
            try {
                $c = $draws->draw($c);
                $done['drawn']++;
                $this->info("Drew {$c->ref}");
            } catch (BeaconNotReady $e) {
                $this->line("{$c->ref}: waiting {$e->secondsToWait}s for beacon round {$c->beacon_round}");
            } catch (\Throwable $e) {
                // e.g. drand unreachable: leave it closed and try again next minute; don't block the others.
                report($e);
                $this->error("{$c->ref}: {$e->getMessage()}");
                $due = $c->beacon_round ? Drand::roundTime((int) $c->beacon_round) : $c->closed_at?->getTimestamp();
                if ($due && now()->getTimestamp() - $due > 60 * (int) config('verity.stuck_draw_minutes', 15)) {
                    $stuck["{$c->ref} not drawn"] = $e->getMessage();
                }
            }
        });
        Alerts::track('stuck-draw', $stuck, 'A closed competition is not being drawn', 'All clear: every closed competition has been drawn');

        try {
            if ($n = $carryovers->catchUp()) {
                $done['carry_completed'] = $n;
                $this->info("{$n} carry-over(s) completed");
            }
        } catch (\Throwable $e) {
            report($e);
            $this->error("Carry-overs: {$e->getMessage()}");
        }

        // R2 redraws whose drand round is out: drawn once each; a retry finds them done.
        try {
            if ($n = $redraws->runDue()) {
                $done['redrawn'] = $n;
                $this->info("{$n} redraw(s) drawn");
            }
        } catch (\Throwable $e) {
            report($e);
            $this->error("Redraws: {$e->getMessage()}");
        }

        event(new ProcessedDue($done));

        return self::SUCCESS;
    }
}
