<?php

namespace App\Console\Commands;

use App\Billing\Invoicer;
use App\Mail\InvoiceIssued;
use App\Models\Operator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** Raises last month's invoice for every site (or the month given), and emails each one. Safe to run again. */
class RaiseInvoices extends Command
{
    protected $signature = 'billing:invoice {--month= : The month to bill, as YYYY-MM (default: last month)}';

    protected $description = 'Raise monthly RaffleLabs invoices for every site';

    public function handle(Invoicer $invoicer): int
    {
        $zone = config('platform.timezone');
        $month = $this->option('month')
            ? CarbonImmutable::createFromFormat('!Y-m', (string) $this->option('month'), $zone)
            : CarbonImmutable::now($zone)->subMonthNoOverflow()->startOfMonth();
        if ($month === false) {
            $this->error('Give the month as YYYY-MM.');

            return self::FAILURE;
        }

        $raised = 0;
        Operator::whereNotNull('went_live_at')->orWhereHas('platformFees')->each(function (Operator $operator) use ($invoicer, $month, &$raised) {
            $invoice = $invoicer->raise($operator, $month);
            if ($invoice?->wasRecentlyCreated) {
                $raised++;
                if ($operator->contact_email) {
                    Mail::to($operator->contact_email)->send(new InvoiceIssued($invoice));
                }
            }
        });
        $this->info("Raised {$raised} invoices for ".$month->format('F Y').'.');

        return self::SUCCESS;
    }
}
