<?php

namespace RaffleLabs\Verity\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\Services\BeaconNotReady;
use RaffleLabs\Verity\Services\DrawService;
use RaffleLabs\Verity\Tenancy\Tenancy;

/**
 * A live draw (spec §16.3): draws a competition the moment its committed drand round is out, instead of at the
 * next verity:process-due run (up to a minute later). Dispatched by Verity::liveDraw() with a delay to the
 * round's time. It never chooses anything: it calls the same DrawService::draw() as the scheduler, which
 * refuses unless the close is on the chain and the round verifies, and draws once. If the round isn't out yet
 * (a clock a second behind drand) or drand can't be reached, it tries again shortly; verity:process-due remains
 * the backstop.
 */
class DrawWhenReady implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 40;

    public function __construct(public string $competitionRef, public ?string $tenant = null) {}

    public function handle(DrawService $draws): void
    {
        Tenancy::run($this->tenant, function () use ($draws) {
            $c = Competition::query()->where('ref', $this->competitionRef)->first();
            if (! $c || $c->status !== 'closed' || $c->draw_method !== Competition::METHOD_VERITY) {
                return; // drawn already (by the scheduler or a status poll), or not a Verity draw
            }
            try {
                $draws->draw($c);
            } catch (BeaconNotReady $e) {
                $this->release(max(1, min(30, $e->secondsToWait)));
            } catch (\Throwable $e) {
                report($e);
                $this->release(3);
            }
        });
    }
}
