<?php

namespace App\Growth;

use App\Models\Tenant\Affiliate;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;

/**
 * Influencer and affiliate links. A visitor arriving on ?ref=CODE is remembered for their visit (in the session,
 * no tracking cookie). Their orders that visit earn the affiliate commission, and so do the orders of customers
 * who signed up through the link, for window_days after signing up.
 */
class Affiliates
{
    public const SESSION = 'affiliate';

    /** A landing on ?ref=CODE: true if CODE is an active affiliate (otherwise it may be a customer's refer-a-friend code). */
    public function capture(Session $session, string $code): bool
    {
        $affiliate = Affiliate::where('code', strtoupper($code))->where('is_active', true)->first();
        if ($affiliate === null) {
            return false;
        }
        if ($session->get(self::SESSION) !== $affiliate->id) {
            $session->put(self::SESSION, $affiliate->id);
            $affiliate->increment('clicks');
        }

        return true;
    }

    /** At sign-up: the customer stays linked to the affiliate who brought them. */
    public function onSignUp(Session $session, Customer $customer): void
    {
        if ($id = $session->get(self::SESSION)) {
            $customer->forceFill(['affiliate_id' => $id])->save();
        }
    }

    /** When an order is placed: who gets the credit for it, if anyone. */
    public function attribute(Session $session, Order $order, Customer $customer): void
    {
        $id = $session->get(self::SESSION);
        if (! $id && $customer->affiliate_id) {
            $affiliate = Affiliate::find($customer->affiliate_id);
            $id = $affiliate && $customer->created_at?->gt(now()->subDays($affiliate->window_days)) ? $affiliate->id : null;
        }
        if ($id) {
            $order->forceFill(['affiliate_id' => $id])->save();
        }
    }

    /** Once an order is paid: the commission it earned. Test orders earn none. */
    public function paid(Order $order): void
    {
        if (! $order->affiliate_id || $order->gateway === 'test' || $order->affiliate_commission_pence > 0) {
            return;
        }
        $affiliate = Affiliate::find($order->affiliate_id);
        $sale = max(0, $order->subtotal_pence - $order->discount_pence);
        if ($affiliate && $sale > 0) {
            $order->forceFill(['affiliate_commission_pence' => $affiliate->commissionFor($sale)])->save();
        }
    }

    /** @return list<array<string, mixed>> */
    public function report(): array
    {
        $orders = Order::whereNotNull('affiliate_id')->whereIn('status', ['paid', 'fulfilled'])
            ->groupBy('affiliate_id')
            ->selectRaw('affiliate_id, COUNT(*) n, SUM(subtotal_pence - discount_pence - refunded_pence) sales, SUM(affiliate_commission_pence) earned')
            ->get()->keyBy('affiliate_id');
        $signups = Customer::whereNotNull('affiliate_id')->groupBy('affiliate_id')->selectRaw('affiliate_id, COUNT(*) n')->pluck('n', 'affiliate_id');
        $paid = DB::table('affiliate_payouts')->groupBy('affiliate_id')->selectRaw('affiliate_id, SUM(amount_pence) p')->pluck('p', 'affiliate_id');

        return Affiliate::orderBy('name')->get()->map(fn (Affiliate $a) => [
            'id' => $a->id, 'name' => $a->name, 'code' => $a->code, 'email' => $a->email, 'is_active' => $a->is_active,
            'commission_type' => $a->commission_type, 'commission_value' => $a->commission_value, 'window_days' => $a->window_days,
            'clicks' => $a->clicks, 'signups' => (int) ($signups[$a->id] ?? 0),
            'orders' => (int) ($orders[$a->id]->n ?? 0), 'sales_pence' => (int) ($orders[$a->id]->sales ?? 0),
            'earned_pence' => (int) ($orders[$a->id]->earned ?? 0), 'paid_pence' => (int) ($paid[$a->id] ?? 0),
        ])->all();
    }
}
