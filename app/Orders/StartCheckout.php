<?php

namespace App\Orders;

use App\Customers\Wallet;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Pricing\Money;
use App\Storefront\Basket;
use App\Support\LocalTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RaffleLabs\Verity\Facades\Verity;

/**
 * Turns the basket into a pending order: checks every competition can still take the entries (before any
 * money is taken, INTEGRATION.md §8), prices it, and reserves any site credit used.
 */
class StartCheckout
{
    public function __construct(private Wallet $wallet, private DiscountCalculator $discounts) {}

    /** @throws ValidationException with a message per basket line that can't be bought */
    public function __invoke(Customer $customer, Basket $basket, bool $useCredit, ?string $ip = null): Order
    {
        $lines = $basket->lines();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['basket' => 'Your basket is empty.']);
        }

        if ($customer->isTakingABreak()) {
            throw ValidationException::withMessages(['basket' => 'You’re taking a break until '.LocalTime::human($customer->excluded_until).', so you can’t enter until then.']);
        }

        $errors = [];
        foreach ($lines as $line) {
            $c = $line['competition'];
            $v = $c->verity;
            if ($v === null || ! $v->isOpenForEntries()) {
                $errors["line.{$c->id}"] = "{$c->title} has closed.";

                continue;
            }
            if ($line['quantity'] > $v->remainingTickets()) {
                $errors["line.{$c->id}"] = $v->remainingTickets() === 0
                    ? "{$c->title} has sold out."
                    : "Only {$v->remainingTickets()} tickets left for {$c->title}.";

                continue;
            }
            if ($v->max_per_person) {
                $already = count(Verity::entriesFor($v, $customer->ownerRef()));
                $left = max(0, (int) $v->max_per_person - $already);
                if ($line['quantity'] > $left) {
                    $errors["line.{$c->id}"] = $left === 0
                        ? "You’ve reached the {$v->max_per_person}-ticket limit for {$c->title}."
                        : "You can buy {$left} more ".($left === 1 ? 'ticket' : 'tickets')." for {$c->title} (limit {$v->max_per_person} per person).";
                }
            }
            if ($c->ticket_allocation === 'chosen' && count($line['numbers']) > 0 && count($line['numbers']) !== $line['quantity']) {
                $errors["line.{$c->id}"] = "Pick {$line['quantity']} numbers for {$c->title}, or choose lucky dip.";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $subtotal = (int) $lines->sum('total_pence');
        $code = $this->discounts->find($basket->discountCode());
        $discount = $code ? $this->discounts->amount($code, $lines, $customer) : 0;

        if ($customer->limit_change_after !== null && $customer->limit_change_after->isPast()) {
            $customer->forceFill(['monthly_limit_pence' => $customer->pending_limit_pence, 'pending_limit_pence' => null, 'limit_change_after' => null])->save();
        }
        if ($customer->monthly_limit_pence !== null) {
            $left = max(0, $customer->monthly_limit_pence - $customer->spentThisMonth());
            if ($subtotal - $discount > $left) {
                throw ValidationException::withMessages(['basket' => 'This would take you over your monthly spending limit of '
                    .Money::format($customer->monthly_limit_pence).'. You have '.Money::format($left).' left this month.']);
            }
        }

        return DB::transaction(function () use ($customer, $lines, $useCredit, $ip, $subtotal, $code, $discount) {
            $due = $subtotal - $discount;
            $credit = $useCredit ? min($customer->refresh()->credit_pence, $due) : 0;

            $order = Order::create([
                'reference' => $this->reference(),
                'customer_id' => $customer->id,
                'subtotal_pence' => $subtotal,
                'discount_code_id' => $code?->id,
                'discount_pence' => $discount,
                'credit_applied_pence' => $credit,
                'total_pence' => $due - $credit,
                'ip_address' => $ip,
            ]);
            foreach ($lines as $line) {
                $order->lines()->create([
                    'competition_id' => $line['competition']->id,
                    'quantity' => $line['quantity'],
                    'unit_price_pence' => $line['unit_price_pence'],
                    'total_pence' => $line['total_pence'],
                    'numbers' => $line['numbers'] ?: null,
                ]);
            }
            if ($credit > 0) {
                $this->wallet->debit($customer, $credit, 'order', $order->reference, 'Used at checkout');
            }

            return $order->load('lines.competition');
        });
    }

    private function reference(): string
    {
        do {
            $ref = strtoupper(Str::random(3)).'-'.random_int(100000, 999999);
        } while (Order::where('reference', $ref)->exists());

        return $ref;
    }
}
