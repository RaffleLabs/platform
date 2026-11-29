<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schedule as Scheduler;
use RaffleLabs\Verity\Facades\Verity;

// Verity's scheduled commands (close, draw, redraw, audit-chain checks, anchors), each run for every
// operator in turn (App\Tenancy\VerityPlatform). verity:process-due must run every minute.
Verity::schedule(app(Schedule::class));

// Unpaid orders: a last check with the payment provider, then cancel and return reserved credit.
Scheduler::command('orders:expire')->everyFiveMinutes()->withoutOverlapping();
