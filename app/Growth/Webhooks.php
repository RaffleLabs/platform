<?php

namespace App\Growth;

use App\Jobs\DeliverWebhook;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Models\Tenant\Webhook;
use App\Models\Tenant\Winner;
use App\Tenancy\CurrentOperator;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Webhooks: when something happens on the site, POST it as JSON to the operator's own systems (a CRM, a Zapier or
 * Make scenario, a Discord bot…). Each request is signed: X-RaffleLabs-Signature: sha256=HMAC-SHA256(secret, body).
 * Sent from the queue after the change is saved, retried for about half an hour.
 */
class Webhooks
{
    public const EVENTS = [
        'order.paid' => 'An order is paid and its tickets entered',
        'winner.created' => 'Someone wins (an instant win or a draw)',
        'customer.created' => 'Someone creates an account',
    ];

    public function fire(string $event, array $data): void
    {
        $operator = app(CurrentOperator::class)->get();
        if ($operator === null) {
            return;
        }
        try {
            $hooks = Webhook::where('is_active', true)->get()->filter(fn (Webhook $w) => in_array($event, $w->events ?? [], true));
        } catch (Throwable) {
            return;
        }
        foreach ($hooks as $hook) {
            $payload = ['event' => $event, 'site' => $operator->slug, 'sent_at' => now()->toIso8601String(), 'data' => $data];
            DB::afterCommit(fn () => DeliverWebhook::dispatch($operator->id, $hook->id, $payload));
        }
    }

    public function orderPaid(Order $order): void
    {
        $order->loadMissing('lines.competition', 'customer');
        $this->fire('order.paid', [
            'reference' => $order->reference,
            'total_pence' => $order->total_pence, 'credit_pence' => $order->credit_applied_pence, 'discount_pence' => $order->discount_pence,
            'customer' => $this->customer($order->customer),
            'lines' => $order->lines->map(fn ($l) => ['competition' => $l->competition?->title, 'competition_id' => $l->competition_id, 'quantity' => $l->quantity, 'total_pence' => $l->total_pence, 'status' => $l->status])->all(),
        ]);
    }

    public function winner(Winner $winner): void
    {
        $winner->loadMissing('competition', 'customer');
        $this->fire('winner.created', [
            'kind' => $winner->kind, 'prize' => $winner->prize_name, 'prize_value_pence' => $winner->prize_value_pence,
            'ticket' => $winner->ticket_number, 'competition' => $winner->competition?->title, 'customer' => $winner->customer ? $this->customer($winner->customer) : null,
        ]);
    }

    public function customerCreated(Customer $customer): void
    {
        $this->fire('customer.created', $this->customer($customer) + ['marketing_opt_in' => $customer->marketing_opt_in]);
    }

    /** @return array<string, mixed> */
    private function customer(?Customer $c): array
    {
        return $c ? ['id' => $c->id, 'first_name' => $c->first_name, 'last_name' => $c->last_name, 'email' => $c->email] : [];
    }
}
