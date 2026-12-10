<?php

namespace App\Orders;

use App\Customers\Wallet;
use App\Mail\OrderRefunded;
use App\Models\Tenant\Affiliate;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderLine;
use App\Payments\Gateways;
use App\Storefront\Mailer;
use App\Tenancy\CurrentOperator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Facades\Verity;

/**
 * Refunds some or all of a completed order's lines from the dashboard.
 *
 * Money: each line gets back what the customer actually paid for it (its share after any discount). With
 * "original", the card part goes back to the card and the part paid with site credit back to site credit; with
 * "credit", all of it becomes site credit. The card refund happens first: if the provider refuses, nothing changes.
 *
 * Tickets: while the competition is still open, the line's entries are withdrawn through Verity, so its numbers
 * go back on sale (INTEGRATION.md §8). Once it has closed, or if any of its instant wins were played, Verity keeps
 * them in the draw: the refund is money only, and the line says so.
 */
class RefundOrder
{
    public const METHODS = ['original', 'credit'];

    public function __construct(private Gateways $gateways, private Wallet $wallet, private Mailer $mailer, private CurrentOperator $current) {}

    /**
     * @param  list<int>  $lineIds  empty: every line not yet refunded
     * @return array{pence:int, card:int, credit:int, withdrawn:int, kept:int}
     */
    public function __invoke(Order $order, array $lineIds, string $method, string $reason, bool $notify = true): array
    {
        abort_unless(in_array($method, self::METHODS, true), 422);

        return Cache::lock('refund-order:'.$this->current->get()?->id.':'.$order->id, 60)->block(20, function () use ($order, $lineIds, $method, $reason, $notify) {
            $order = Order::with('lines.competition', 'customer')->findOrFail($order->id);
            if (! $order->isComplete()) {
                throw ValidationException::withMessages(['refund' => 'Only completed orders can be refunded.']);
            }
            $lines = $order->lines->filter(fn (OrderLine $l) => $l->refunded_at === null && in_array($l->status, ['entered', 'pending'], true)
                && ($lineIds === [] || in_array($l->id, $lineIds, true)))->values();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['refund' => 'There’s nothing left to refund on this order.']);
            }

            $amounts = $this->amounts($order, $lines->pluck('id')->all());
            $total = array_sum($amounts);
            $card = $method === 'original' ? $this->cardPart($order, $total) : 0;
            $credit = $total - $card;

            if ($card > 0) {
                $operator = $this->current->get();
                $ok = $this->gateways->forOrder($operator, (string) $order->gateway)->refund($order, $operator, $card, $reason);
                if (! $ok) {
                    throw ValidationException::withMessages(['refund' => 'The payment provider didn’t accept the refund. Try again, refund it as site credit, or refund it in your provider’s portal.']);
                }
            }

            $withdrawn = 0;
            $kept = 0;
            DB::transaction(function () use ($order, $lines, $amounts, $card, $credit, $reason, &$withdrawn, &$kept) {
                foreach ($lines as $line) {
                    $note = null;
                    $status = $line->status;
                    if ($line->status === 'entered' && $line->entry_reference) {
                        try {
                            Verity::withdrawEntries($line->hostRef(), 'Refunded: '.$reason);
                            $status = 'withdrawn';
                            $withdrawn++;
                        } catch (VerityException) {
                            $note = 'Money refunded; the tickets stay in the draw (the competition had closed or its instant wins were played).';
                            $kept++;
                        }
                    }
                    $line->forceFill(['status' => $status, 'refunded_at' => now(), 'refunded_pence' => $amounts[$line->id], 'refund_note' => $note])->save();
                }
                if ($credit > 0) {
                    $this->wallet->credit($order->customer, $credit, 'refund', $order->reference, mb_substr('Refund: '.$reason, 0, 190));
                }
                // An influencer's commission follows what the customer kept: none once it's all refunded.
                if ($order->affiliate_commission_pence > 0 && ($affiliate = Affiliate::find($order->affiliate_id))) {
                    $kept = max(0, $order->subtotal_pence - $order->discount_pence - ($order->refunded_pence + $card + $credit));
                    $order->affiliate_commission_pence = $kept > 0 ? min($order->affiliate_commission_pence, $affiliate->commissionFor($kept)) : 0;
                }
                $order->forceFill([
                    'refunded_pence' => $order->refunded_pence + $card + $credit,
                    'refunded_card_pence' => $order->refunded_card_pence + $card,
                    'refunded_credit_pence' => $order->refunded_credit_pence + $credit,
                    'refund_status' => $card > 0 ? 'refunded' : $order->refund_status,
                ])->save();
            });

            Log::info('Order refunded', ['order' => $order->reference, 'card' => $card, 'credit' => $credit, 'lines' => $lines->pluck('id')->all()]);
            if ($notify) {
                $this->mailer->send($order->customer->email, new OrderRefunded($order->fresh('lines.competition'), $lines->pluck('id')->all(), $card, $credit, $reason));
            }

            return ['pence' => $total, 'card' => $card, 'credit' => $credit, 'withdrawn' => $withdrawn, 'kept' => $kept];
        });
    }

    /**
     * What the customer paid for each line: the order's paid amount (card + credit, i.e. after discount) shared
     * across all lines by their list price, the last line taking the rounding so the shares add up exactly.
     *
     * @param  list<int>  $ids
     * @return array<int, int> line id => pence
     */
    public function amounts(Order $order, array $ids): array
    {
        $paid = $order->total_pence + $order->credit_applied_pence;
        $subtotal = max(1, (int) $order->lines->sum('total_pence'));
        $shares = [];
        $running = 0;
        $all = $order->lines->sortBy('id')->values();
        foreach ($all as $i => $line) {
            $share = $i === $all->count() - 1 ? $paid - $running : intdiv($line->total_pence * $paid, $subtotal);
            $running += $share;
            $shares[$line->id] = max(0, $share);
        }

        return array_intersect_key($shares, array_flip($ids));
    }

    /** The part of a refund that goes back to the card: the card's share, never more than is left on the card. */
    private function cardPart(Order $order, int $total): int
    {
        if (in_array($order->gateway, [null, 'credit'], true) || $order->total_pence <= 0) {
            return 0;
        }
        $paid = $order->total_pence + $order->credit_applied_pence;
        $share = (int) round($total * $order->total_pence / max(1, $paid));

        return min($share, $order->total_pence - $order->refunded_card_pence);
    }
}
