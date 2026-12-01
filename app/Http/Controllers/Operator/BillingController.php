<?php

namespace App\Http\Controllers\Operator;

use App\Billing\BillingCard;
use App\Billing\ChargeInvoices;
use App\Billing\Invoicer;
use App\Billing\Terms;
use App\Http\Controllers\Controller;
use App\Marketing\MarketingContent;
use App\Models\Invoice;
use App\Models\Operator;
use App\Models\PlatformSetting;
use App\Payments\PaymentFailed;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/** What the operator owes RaffleLabs: this month so far, past invoices, and the card they pay with. Owners only. */
class BillingController extends Controller
{
    public function show(Operator $operator, Invoicer $invoicer, BillingCard $card): Response
    {
        $now = CarbonImmutable::now(config('platform.timezone'));
        $terms = Terms::for($operator);

        return Inertia::render('operator/billing', [
            'terms' => ['plan' => $operator->plan?->name, 'monthly_pence' => $terms->monthlyPence, 'per_order_pence' => $terms->perOrderPence],
            'live' => $operator->went_live_at !== null,
            'month' => ['label' => $now->format('F Y'), 'next_bill' => $now->addMonthNoOverflow()->startOfMonth()->format('j F')] + $invoicer->amounts($operator, $now->startOfMonth(), $now),
            'card' => $operator->billing_card_job ? ['last4' => $operator->billing_card_last4, 'added_at' => LocalTime::iso($operator->billing_card_added_at)] : null,
            'cardsReady' => $card->configured(),
            'invoices' => $operator->invoices()->latest('period_start')->limit(36)->get()->map(fn (Invoice $i) => [
                'id' => $i->id, 'number' => $i->number, 'period' => $i->period_start->format('F Y'),
                'total_pence' => $i->total_pence, 'orders_count' => $i->orders_count, 'status' => $i->status,
                'paid_at' => LocalTime::iso($i->paid_at), 'last_error' => $i->isOutstanding() ? $i->last_error : null,
            ]),
        ]);
    }

    /** Sends the owner to Cashflows to save a card (with 3-D Secure). */
    public function addCard(Request $request, Operator $operator, BillingCard $card): RedirectResponse
    {
        abort_unless($card->configured(), 404);
        try {
            $url = $card->start($operator, url("/sites/{$operator->slug}/billing/card"), $request->user()->email);
        } catch (PaymentFailed $e) {
            return back()->withErrors(['card' => $e->getMessage()]);
        }

        return redirect()->away($url);
    }

    /** Back from Cashflows: save the card if it was verified, then try any unpaid invoices with it. */
    public function cardReturn(Operator $operator, BillingCard $card, ChargeInvoices $charge): RedirectResponse
    {
        if (! $card->configured() || ! $card->complete($operator)) {
            return to_route('operator.billing', $operator)->withErrors(['card' => 'Your card wasn’t saved. Please try again, or use a different card.']);
        }
        $operator->invoices()->whereIn('status', ['due', 'failed'])->where('total_pence', '>', 0)
            ->update(['next_attempt_at' => now(), 'payment_job' => null, 'payment_reference' => null]);
        $operator->invoices()->whereIn('status', ['due', 'failed'])->where('total_pence', '>', 0)->get()->each(fn (Invoice $i) => $charge->run($i));

        return to_route('operator.billing', $operator)->with('success', 'Card saved. We’ll take your monthly bill from it.');
    }

    public function invoice(Operator $operator, Invoice $invoice, MarketingContent $content): View
    {
        abort_unless($invoice->operator_id === $operator->id, 404);

        return view('billing.invoice', ['invoice' => $invoice, 'operator' => $operator, 'company' => $content->get('company'),
            'vatInclusive' => (bool) PlatformSetting::get('prices_include_vat', true)]);
    }
}
