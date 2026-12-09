<?php

namespace App\Jobs;

use App\Models\Operator;
use App\Models\Tenant\Webhook;
use App\Support\OutboundUrl;
use App\Tenancy\OperatorDatabase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1500];
    }

    /** @param array<string, mixed> $payload */
    public function __construct(public int $operatorId, public int $webhookId, public array $payload) {}

    public function handle(OperatorDatabase $databases): void
    {
        $databases->run(Operator::findOrFail($this->operatorId), function () {
            $hook = Webhook::find($this->webhookId);
            if (! $hook || ! $hook->is_active) {
                return;
            }
            $body = (string) json_encode($this->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            try {
                if (! OutboundUrl::isPublic($hook->url)) {
                    throw new RuntimeException('Not sent: the address points at a private network.');
                }
                $request = Http::timeout(10)->withoutRedirecting();
                if (($ip = OutboundUrl::pinnedIp($hook->url)) !== null) {
                    // Connect to the address we just checked, not whatever a second DNS lookup says.
                    $parts = parse_url($hook->url);
                    $request = $request->withOptions(['curl' => [CURLOPT_RESOLVE => [$parts['host'].':'.($parts['port'] ?? 443).':'.(str_contains($ip, ':') ? '['.$ip.']' : $ip)]]]);
                }
                $response = $request->withBody($body, 'application/json')->withHeaders([
                    'User-Agent' => 'RaffleLabs-Webhooks/1',
                    'X-RaffleLabs-Event' => (string) $this->payload['event'],
                    'X-RaffleLabs-Signature' => 'sha256='.hash_hmac('sha256', $body, $hook->secret),
                ])->post($hook->url);
                if (! $response->successful()) {
                    throw new RuntimeException('Answered '.$response->status());
                }
                $hook->forceFill(['last_success_at' => now()])->save();
            } catch (Throwable $e) {
                $hook->forceFill(['last_failure_at' => now(), 'last_error' => mb_substr($e->getMessage(), 0, 300)])->save();
                throw $e;
            }
        });
    }
}
