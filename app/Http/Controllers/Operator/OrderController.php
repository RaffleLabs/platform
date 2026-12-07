<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderLine;
use App\Orders\RefundOrder;
use App\Pricing\Money;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request, Operator $operator): Response
    {
        $q = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $orders = Order::with('customer:id,first_name,last_name,email')->withCount('lines')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('reference', 'like', "%{$q}%")
                ->orWhereHas('customer', fn ($c) => $c->where('email', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%"))))
            ->when(in_array($status, ['pending', 'fulfilled', 'failed', 'cancelled'], true), fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(30)->withQueryString()
            ->through(fn (Order $o) => self::row($o));

        return Inertia::render('operator/orders/index', ['orders' => $orders, 'filters' => ['q' => $q, 'status' => $status]]);
    }

    public function show(Operator $operator, Order $order): Response
    {
        $order->load('customer', 'lines.competition:id,title,verity_ref', 'lines.competition.verity');
        $amounts = app(RefundOrder::class)->amounts($order, $order->lines->pluck('id')->all());

        return Inertia::render('operator/orders/show', [
            'order' => self::row($order) + [
                'subtotal_pence' => $order->subtotal_pence,
                'credit_applied_pence' => $order->credit_applied_pence,
                'gateway' => $order->gateway,
                'gateway_reference' => $order->gateway_reference,
                'failure_reason' => $order->failure_reason,
                'card' => $order->card_last4 || $order->card_funding ? ['funding' => $order->card_funding, 'last4' => $order->card_last4] : null,
                'refund_status' => $order->refund_status,
                'refunded_pence' => $order->refunded_pence,
                'refunded_card_pence' => $order->refunded_card_pence,
                'refunded_credit_pence' => $order->refunded_credit_pence,
                'refundable' => $order->isComplete(),
                'paid_at' => LocalTime::iso($order->paid_at),
                'lines' => $order->lines->map(fn (OrderLine $l) => [
                    'id' => $l->id,
                    'competition' => $l->competition?->only('id', 'title', 'verity_ref'),
                    'quantity' => $l->quantity,
                    'total_pence' => $l->total_pence,
                    'status' => $l->status,
                    'owner_tag' => $l->owner_tag,
                    'refused_reason' => $l->refused_reason,
                    'refunded_at' => LocalTime::iso($l->refunded_at),
                    'refunded_pence' => $l->refunded_pence,
                    'refund_note' => $l->refund_note,
                    'refund_pence' => $amounts[$l->id] ?? 0,
                    'competition_open' => $l->competition?->verity?->isOpenForEntries() ?? false,
                ]),
            ],
        ]);
    }

    public function refund(Request $request, Operator $operator, Order $order, RefundOrder $refund): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['array'],
            'lines.*' => ['integer'],
            'method' => ['required', Rule::in(RefundOrder::METHODS)],
            'reason' => ['required', 'string', 'min:3', 'max:190'],
        ]);
        $done = $refund($order, array_map('intval', $data['lines'] ?? []), $data['method'], trim($data['reason']));

        $parts = array_filter([
            $done['card'] > 0 ? Money::format($done['card']).' to their card' : null,
            $done['credit'] > 0 ? Money::format($done['credit']).' as site credit' : null,
        ]);
        $tickets = $done['withdrawn'] > 0 ? ' Their tickets were cancelled and are back on sale.' : '';
        $kept = $done['kept'] > 0 ? ' The competition had closed, so the tickets stay in the draw.' : '';

        return back()->with('success', 'Refunded '.implode(' and ', $parts).'.'.$tickets.$kept.' We’ve emailed the customer.');
    }

    /** @return array<string, mixed> */
    public static function row(Order $o): array
    {
        return [
            'id' => $o->id,
            'reference' => $o->reference,
            'status' => $o->status,
            'refunded_pence' => (int) $o->refunded_pence,
            'total_pence' => $o->total_pence,
            'created_at' => LocalTime::iso($o->created_at),
            'lines_count' => $o->lines_count ?? $o->lines->count(),
            'customer' => $o->customer ? ['id' => $o->customer->id, 'name' => $o->customer->name(), 'email' => $o->customer->email] : null,
        ];
    }
}
