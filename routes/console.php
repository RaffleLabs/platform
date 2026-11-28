<?php

use Illuminate\Console\Scheduling\Schedule;
use RaffleLabs\Verity\Facades\Verity;

// Verity's scheduled commands (close, draw, redraw, audit-chain checks, anchors), each run for every
// operator in turn (App\Tenancy\VerityPlatform). verity:process-due must run every minute.
Verity::schedule(app(Schedule::class));
