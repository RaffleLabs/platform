<?php

namespace Example\Host;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use RaffleLabs\Verity\Events\AlertRaised;
use RaffleLabs\Verity\Events\CompetitionClosed;
use RaffleLabs\Verity\Events\CompetitionDrawn;
use RaffleLabs\Verity\Events\InstantWinRevealed;
use RaffleLabs\Verity\Events\RedrawScheduled;
use RaffleLabs\Verity\Events\WinnerDrawn;
use RaffleLabs\Verity\Facades\Verity;

/**
 * Everything the example host adds around the engine: its own table, listeners for the engine's events
 * (where a real site would email winners, open a prize claim, page the operator), and its own public
 * verification endpoint and page.
 */
final class HostServiceProvider extends ServiceProvider
{
    /**
     * What the listeners saw, for the cycle script to print.
     *
     * @var array<int, string>
     */
    public static array $log = [];

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');

        Event::listen(CompetitionClosed::class, fn (CompetitionClosed $e) => self::$log[] = "closed {$e->competition->ref}: {$e->competition->entries_count} entries frozen, drand round {$e->competition->beacon_round} committed");
        Event::listen(CompetitionDrawn::class, fn (CompetitionDrawn $e) => self::$log[] = "drawn {$e->competition->ref}: seed revealed");
        // A real host emails the winner and opens its prize claim here; the engine never contacts anyone.
        Event::listen(WinnerDrawn::class, fn (WinnerDrawn $e) => self::$log[] = ($e->redraw ? 'redraw winner' : 'winner')." {$e->winner->owner_ref}: {$e->winner->prize_name} (place {$e->winner->position})");
        Event::listen(InstantWinRevealed::class, fn (InstantWinRevealed $e) => self::$log[] = "instant win {$e->winner->owner_ref}: {$e->winner->prize_name}");
        Event::listen(RedrawScheduled::class, fn (RedrawScheduled $e) => self::$log[] = "redraw {$e->redraw->number} scheduled on drand round {$e->redraw->beacon_round}");
        Event::listen(AlertRaised::class, fn (AlertRaised $e) => self::$log[] = "ALERT {$e->kind}: {$e->subject}");

        // The host's own public endpoint (instead of turning on the package's routes).
        Route::get('/verify/{ref}.json', fn (string $ref) => response()->json(['data' => Verity::verification($ref)]));
        Route::get('/verify/{ref}', fn (string $ref) => response(
            '<!doctype html><meta charset="utf-8"><title>Verify '.e($ref).'</title>'
            .'<script type="module" src="/vendor/verity/verify-page/verity-verify.js"></script>'
            .'<h1>Verify '.e($ref).'</h1><verity-verify src="/verify/'.e(rawurlencode($ref)).'.json"></verity-verify>'
        ));
    }
}
