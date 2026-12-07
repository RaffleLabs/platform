<?php

namespace App\Growth;

use App\Jobs\SyncMarketingContact;
use App\Models\Operator;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Order;
use App\Tenancy\CurrentOperator;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Keeps the operator's Klaviyo or Mailchimp list in step with their customers: who's on it, and (Klaviyo) a
 * "Placed Order" event for each paid order, so their own flows can run. Only customers who opted in to marketing
 * and aren't on a break, closed or restricted are subscribed; anyone else is unsubscribed or suppressed.
 * Settings in operators.integrations (encrypted): klaviyo_key + klaviyo_list, mailchimp_key + mailchimp_list.
 */
class MarketingSync
{
    public function connected(Operator $operator): bool
    {
        $i = $operator->integrations ?? [];

        return filled($i['klaviyo_key'] ?? null) && filled($i['klaviyo_list'] ?? null)
            || filled($i['mailchimp_key'] ?? null) && filled($i['mailchimp_list'] ?? null);
    }

    public function queue(?Customer $customer, ?Order $order = null): void
    {
        $operator = app(CurrentOperator::class)->get();
        if ($customer === null || $operator === null || ! $this->connected($operator)) {
            return;
        }
        DB::afterCommit(fn () => SyncMarketingContact::dispatch($operator->id, $customer->id, $order?->id));
    }

    public function sync(Operator $operator, Customer $customer, ?Order $order = null): void
    {
        $i = $operator->integrations ?? [];
        $subscribed = $customer->canBeMarketedTo();
        if (filled($i['klaviyo_key'] ?? null) && filled($i['klaviyo_list'] ?? null)) {
            $this->klaviyo($i['klaviyo_key'], $i['klaviyo_list'], $customer, $subscribed, $order);
        }
        if (filled($i['mailchimp_key'] ?? null) && filled($i['mailchimp_list'] ?? null)) {
            $this->mailchimp($i['mailchimp_key'], $i['mailchimp_list'], $customer, $subscribed);
        }
    }

    /** Checks the keys work, for the settings page. Returns an error message, or null when it's fine. */
    public function check(string $service, string $key, string $list): ?string
    {
        try {
            $response = $service === 'klaviyo'
                ? $this->klaviyoClient($key)->get("https://a.klaviyo.com/api/lists/{$list}")
                : $this->mailchimpClient($key)->get($this->mailchimpBase($key)."/lists/{$list}");
        } catch (\Throwable $e) {
            return 'We couldn’t reach '.ucfirst($service).': '.$e->getMessage();
        }

        return $response->successful() ? null : ucfirst($service).' said no ('.$response->status().'). Check the key and the list or audience ID.';
    }

    private function klaviyo(string $key, string $list, Customer $customer, bool $subscribed, ?Order $order): void
    {
        $http = $this->klaviyoClient($key);
        $profile = ['type' => 'profile', 'attributes' => [
            'email' => $customer->email, 'first_name' => $customer->first_name, 'last_name' => $customer->last_name,
            'properties' => ['site_credit_pence' => $customer->credit_pence, 'joined' => $customer->created_at?->toDateString()],
        ]];
        $this->ok($http->post('https://a.klaviyo.com/api/profile-import', ['data' => $profile]), 'Klaviyo profile');
        $job = $subscribed ? 'profile-subscription-bulk-create-jobs' : 'profile-subscription-bulk-delete-jobs';
        $type = $subscribed ? 'profile-subscription-bulk-create-job' : 'profile-subscription-bulk-delete-job';
        $this->ok($http->post("https://a.klaviyo.com/api/{$job}", ['data' => ['type' => $type, 'attributes' => [
            'profiles' => ['data' => [['type' => 'profile', 'attributes' => ['email' => $customer->email] + ($subscribed
                ? ['subscriptions' => ['email' => ['marketing' => ['consent' => 'SUBSCRIBED']]]] : [])]]],
        ], 'relationships' => ['list' => ['data' => ['type' => 'list', 'id' => $list]]]]]), 'Klaviyo subscription');
        if ($order !== null) {
            $order->loadMissing('lines.competition');
            $this->ok($http->post('https://a.klaviyo.com/api/events', ['data' => ['type' => 'event', 'attributes' => [
                'properties' => ['OrderId' => $order->reference, 'Competitions' => $order->lines->map(fn ($l) => $l->competition?->title)->filter()->values()->all(),
                    'Tickets' => (int) $order->lines->sum('quantity')],
                'value' => round(($order->subtotal_pence - $order->discount_pence) / 100, 2), 'value_currency' => 'GBP',
                'unique_id' => $order->reference,
                'metric' => ['data' => ['type' => 'metric', 'attributes' => ['name' => 'Placed Order']]],
                'profile' => ['data' => ['type' => 'profile', 'attributes' => ['email' => $customer->email]]],
            ]]]), 'Klaviyo event');
        }
    }

    private function mailchimp(string $key, string $list, Customer $customer, bool $subscribed): void
    {
        $hash = md5(strtolower($customer->email));
        $response = $this->mailchimpClient($key)->put($this->mailchimpBase($key)."/lists/{$list}/members/{$hash}", [
            'email_address' => $customer->email,
            'status_if_new' => $subscribed ? 'subscribed' : 'transactional',
            'status' => $subscribed ? 'subscribed' : 'unsubscribed',
            'merge_fields' => ['FNAME' => $customer->first_name, 'LNAME' => $customer->last_name],
        ]);
        // An address Mailchimp won't accept (e.g. it was deleted on purpose) is not an error worth retrying.
        if ($response->status() !== 400) {
            $this->ok($response, 'Mailchimp member');
        }
    }

    private function klaviyoClient(string $key): PendingRequest
    {
        return Http::timeout(15)->withHeaders(['Authorization' => 'Klaviyo-API-Key '.$key, 'revision' => '2024-10-15', 'Accept' => 'application/json'])->asJson();
    }

    private function mailchimpClient(string $key): PendingRequest
    {
        return Http::timeout(15)->withBasicAuth('rafflelabs', $key)->asJson();
    }

    private function mailchimpBase(string $key): string
    {
        $dc = str_contains($key, '-') ? substr($key, strrpos($key, '-') + 1) : 'us1';
        if (! preg_match('/^[a-z]{2}\d{1,3}$/', $dc)) {
            throw new RuntimeException('That doesn’t look like a Mailchimp API key (it ends with something like -us21).');
        }

        return "https://{$dc}.api.mailchimp.com/3.0";
    }

    private function ok(Response $response, string $what): void
    {
        if (! $response->successful() && $response->status() !== 409) {
            Log::warning("{$what} not synced", ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
            throw new RuntimeException("{$what} not synced ({$response->status()}).");
        }
    }
}
