<?php

namespace App\Http\Controllers\Admin;

use App\Billing\BillingCard;
use App\Billing\ChargeInvoices;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Every operator's invoices: what's owed, what's been collected, and payments to chase or record by hand. */
class BillingController extends Controller
{
    public const FILTERS = ['outstanding', 'paid', 'void', 'all'];

    public function index(Request $request, BillingCard $card): Response
    {
        $filter = in_array($request->query('status'), self::FILTERS, true) ? $request->query('status') : 'outstanding';
        $monthStart = now()->setTimezone(config('platform.timezone'))->startOfMonth()->utc();

        $invoices = Invoice::with('operator:id,name,slug,billing_card_last4,billing_card_job')
            ->when($filter === 'outstanding', fn ($q) => $q->whereIn('status', ['due', 'failed'])->where('total_pence', '>', 0))
            ->when(in_array($filter, ['paid', 'void'], true), fn ($q) => $q->where('status', $filter))
            ->latest('period_start')->latest('id')->paginate(30)->withQueryString()
            ->through(fn (Invoice $i) => [
                'id' => $i->id, 'number' => $i->number, 'period' => $i->period_start->format('F Y'),
                'operator' => ['name' => $i->operator->name, 'slug' => $i->operator->slug],
                'has_card' => $i->operator->billing_card_job !== null, 'card_last4' => $i->operator->billing_card_last4,
                'monthly_pence' => $i->monthly_pence, 'orders_count' => $i->orders_count, 'order_fees_pence' => $i->order_fees_pence,
                'total_pence' => $i->total_pence, 'status' => $i->status, 'attempts' => $i->attempts, 'last_error' => $i->last_error,
                'paid_at' => LocalTime::iso($i->paid_at), 'paid_by' => $i->paid_by, 'next_attempt_at' => LocalTime::iso($i->next_attempt_at),
            ]);

        return Inertia::render('admin/billing', [
            'invoices' => $invoices,
            'filter' => $filter,
            'filters' => self::FILTERS,
            'totals' => [
                'outstanding_pence' => (int) Invoice::whereIn('status', ['due', 'failed'])->sum('total_pence'),
                'failed' => Invoice::where('status', 'failed')->count(),
                'collected_this_month_pence' => (int) Invoice::where('status', 'paid')->where('paid_at', '>=', $monthStart)->sum('total_pence'),
            ],
            'cardsReady' => $card->configured(),
        ]);
    }

    /** Record a payment made another way (bank transfer), cancel an invoice, or try the card again now. */
    public function update(Request $request, Invoice $invoice, ChargeInvoices $charge): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['paid', 'void', 'retry'])]])['action'];
        if ($invoice->status === 'paid' && $action !== 'void') {
            return back()->withErrors(['action' => "{$invoice->number} is already paid."]);
        }

        match ($action) {
            'paid' => $invoice->forceFill(['status' => 'paid', 'paid_at' => now(), 'paid_by' => 'manual', 'next_attempt_at' => null, 'last_error' => null])->save(),
            'void' => $invoice->forceFill(['status' => 'void', 'next_attempt_at' => null])->save(),
            'retry' => $invoice->forceFill(['status' => 'due', 'next_attempt_at' => now(), 'payment_job' => null, 'payment_reference' => null])->save(),
        };
        if ($action === 'retry') {
            $charge->run($invoice->fresh('operator'));
        }

        return back()->with('success', match ($action) {
            'paid' => "{$invoice->number} marked as paid.",
            'void' => "{$invoice->number} cancelled.",
            default => 'Tried the card again: '.(['paid' => 'paid.', 'failed' => 'it failed.'][$invoice->fresh()->status] ?? 'still processing.'),
        });
    }
}
