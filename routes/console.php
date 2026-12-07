<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schedule as Scheduler;
use RaffleLabs\Verity\Facades\Verity;

// Verity's scheduled commands (close, draw, redraw, audit-chain checks, anchors), each run for every
// operator in turn (App\Tenancy\VerityPlatform). verity:process-due must run every minute.
Verity::schedule(app(Schedule::class));

// Unpaid orders: a last check with the payment provider, then cancel and return reserved credit.
Scheduler::command('orders:expire')->everyFiveMinutes()->withoutOverlapping();

// RaffleLabs billing: last month's invoices on the 1st, then payment from saved cards (retried every hour).
Scheduler::command('billing:invoice')->monthlyOn(1, '06:10')->timezone('Europe/London')->withoutOverlapping();
Scheduler::command('billing:charge')->hourly()->withoutOverlapping();

// Encrypted off-server backups of every database (BACKUP_KEY, config/backups.php).
Scheduler::command('backups:run')->dailyAt('02:40')->timezone('Europe/London')->withoutOverlapping()->when(fn () => filled(config('backups.key')));

// Draw results, closing-soon and basket reminder emails to customers (App\Storefront\Emails).
Scheduler::command('emails:customers')->everyTenMinutes()->withoutOverlapping(30);

// Klaviyo / Mailchimp: customers whose details or consent changed today (App\Growth\MarketingSync).
Scheduler::command('marketing:sync --changed')->dailyAt('03:20')->timezone('Europe/London')->withoutOverlapping();

// Members' club monthly payments and credit (App\Growth\Membership).
Scheduler::command('memberships:renew')->hourlyAt(25)->withoutOverlapping(50);
