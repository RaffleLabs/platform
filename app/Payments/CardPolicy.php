<?php

namespace App\Payments;

use App\Models\Operator;
use App\Models\Tenant\CompetitionPrize;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Payments\Cards\CardDetails;
use App\Pricing\Money;

/**
 * The credit card rules from the Voluntary Code of Good Practice for Prize Draw Operators (DCMS, 2025):
 *  - no credit card payments at all for instant-win competitions;
 *  - no more than £250 a month on credit cards per player (per customer account, whichever card they use).
 * Checked after the card has authorised the payment and before any money is taken (ConfirmPayment), so a
 * refused payment is cancelled, not charged. Operators can turn the rules off in their payment settings.
 * When the card type can't be found out, the payment is allowed and recorded as unknown.
 */
class CardPolicy
{
    public function applies(Operator $operator): bool
    {
        return (bool) (($operator->payment_settings ?? [])['card_rules'] ?? true);
    }

    /** Null when the payment may go ahead, otherwise the reason it can't (shown to the customer). */
    public function refusal(Operator $operator, Order $order, CardDetails $card): ?string
    {
        if (! $this->applies($operator) || ! $card->isCredit()) {
            return null;
        }
        if ($this->hasInstantWins($order)) {
            return 'Credit cards can’t be used for competitions with instant wins. Please pay with a debit card.';
        }
        $limit = $this->monthlyLimit();
        $spent = $this->creditSpentThisMonth($order->customer()->firstOrFail(), $order);
        if ($spent + $order->total_pence > $limit) {
            $left = max(0, $limit - $spent);

            return 'You can spend up to '.Money::format($limit).' a month by credit card'
                .($left > 0 ? ' and have '.Money::format($left).' left this month' : ', and you’ve reached that this month')
                .'. Please pay with a debit card.';
        }

        return null;
    }

    public function hasInstantWins(Order $order): bool
    {
        $ids = $order->lines()->pluck('competition_id');

        return CompetitionPrize::whereIn('competition_id', $ids)->where('kind', CompetitionPrize::INSTANT)->exists();
    }

    public function monthlyLimit(): int
    {
        return (int) config('payments.credit_card_monthly_limit_pence', 25000);
    }

    /** What the customer has paid by credit card this calendar month (UK time), not counting this order. */
    public function creditSpentThisMonth(Customer $customer, ?Order $except = null): int
    {
        $start = now()->setTimezone(config('platform.timezone'))->startOfMonth()->utc();

        return (int) Order::where('customer_id', $customer->id)
            ->whereIn('card_funding', ['credit', 'charge'])
            ->where('status', 'fulfilled')->whereNotNull('paid_at')->where('paid_at', '>=', $start)
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->sum('total_pence');
    }
}
