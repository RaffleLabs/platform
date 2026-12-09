<?php

namespace App\Storefront;

use App\Models\Operator;
use App\Models\Tenant\Customer;
use App\Models\Tenant\PushSubscription;
use App\Support\OutboundUrl;
use App\Tenancy\CurrentOperator;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Notifications to phones and computers from the installable app (Web Push, with the platform's VAPID keys).
 * People switch them on themselves from the site; we only send what they'd expect: their own wins and draw
 * results, and the operator's own announcements (closing soon, new competitions). Dead subscriptions are removed.
 */
class Push
{
    public static function configured(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    /** To one customer's devices. */
    public function toCustomer(Customer $customer, string $title, string $body, string $url): int
    {
        return $this->send(PushSubscription::where('customer_id', $customer->id)->get(), $title, $body, $url);
    }

    /**
     * To everyone who switched notifications on, except customers who mustn't get marketing right now
     * (on a break, closed or restricted).
     */
    public function toEveryone(string $title, string $body, string $url): int
    {
        $subs = PushSubscription::with('customer')->get()->filter(fn (PushSubscription $s) => $s->customer === null || $s->customer->entryBlock() === null);

        return $this->send($subs, $title, $body, $url);
    }

    /** @param iterable<PushSubscription> $subscriptions */
    private function send(iterable $subscriptions, string $title, string $body, string $url): int
    {
        if (! self::configured()) {
            return 0;
        }
        $operator = app(CurrentOperator::class)->get();
        $payload = json_encode([
            'title' => mb_substr($title, 0, 80), 'body' => mb_substr($body, 0, 200), 'url' => $url,
            'icon' => $operator ? $operator->url('/app-icon.png') : null,
        ]);
        $sent = 0;
        try {
            $push = $this->client();
            $byEndpoint = [];
            foreach ($subscriptions as $s) {
                if (! OutboundUrl::isPushEndpoint($s->endpoint)) {
                    continue; // only ever the browsers' push services
                }
                $byEndpoint[$s->endpoint] = $s;
                $push->queueNotification(Subscription::create(['endpoint' => $s->endpoint, 'publicKey' => $s->p256dh, 'authToken' => $s->auth]), $payload, ['TTL' => 3600]);
            }
            foreach ($push->flush() as $report) {
                $sub = $byEndpoint[$report->getEndpoint()] ?? null;
                if ($report->isSuccess()) {
                    $sent++;
                    $sub?->forceFill(['last_used_at' => now()])->save();
                } elseif ($report->isSubscriptionExpired()) {
                    $sub?->delete();
                }
            }
        } catch (Throwable $e) {
            Log::warning('Push notifications not sent', ['error' => $e->getMessage()]);
        }

        return $sent;
    }

    protected function client(): WebPush
    {
        return new WebPush(['VAPID' => [
            'subject' => 'mailto:'.config('platform.enquiries_to'),
            'publicKey' => config('services.webpush.public_key'),
            'privateKey' => config('services.webpush.private_key'),
        ]]);
    }
}
