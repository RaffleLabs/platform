<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Order;
use App\Models\Tenant\OrderLine;
use App\Support\LocalTime;
use Illuminate\Http\Request;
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
        $order->load('customer', 'lines.competition:id,title,verity_ref');

        return Inertia::render('operator/orders/show', [
            'order' => self::row($order) + [
                'subtotal_pence' => $order->subtotal_pence,
                'credit_applied_pence' => $order->credit_applied_pence,
                'gateway' => $order->gateway,
                'gateway_reference' => $order->gateway_reference,
                'failure_reason' => $order->failure_reason,
                'card' => $order->card_last4 || $order->card_funding ? ['funding' => $order->card_funding, 'last4' => $order->card_last4] : null,
                'refund_status' => $order->refund_status,
                'paid_at' => LocalTime::iso($order->paid_at),
                'lines' => $order->lines->map(fn (OrderLine $l) => [
                    'id' => $l->id,
                    'competition' => $l->competition?->only('id', 'title', 'verity_ref'),
                    'quantity' => $l->quantity,
                    'total_pence' => $l->total_pence,
                    'status' => $l->status,
                    'owner_tag' => $l->owner_tag,
                    'refused_reason' => $l->refused_reason,
                ]),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    public static function row(Order $o): array
    {
        return [
            'id' => $o->id,
            'reference' => $o->reference,
            'status' => $o->status,
            'total_pence' => $o->total_pence,
            'created_at' => LocalTime::iso($o->created_at),
            'lines_count' => $o->lines_count ?? $o->lines->count(),
            'customer' => $o->customer ? ['id' => $o->customer->id, 'name' => $o->customer->name(), 'email' => $o->customer->email] : null,
        ];
    }
}
