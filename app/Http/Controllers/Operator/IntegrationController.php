<?php

namespace App\Http\Controllers\Operator;

use App\Growth\MarketingSync;
use App\Growth\Webhooks;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Webhook;
use App\Support\LocalTime;
use App\Support\OutboundUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Integrations: Klaviyo, Mailchimp and webhooks. Keys are stored encrypted and never shown again. */
class IntegrationController extends Controller
{
    public function edit(Operator $operator): Response
    {
        $i = $operator->integrations ?? [];

        return Inertia::render('operator/settings/integrations', [
            'klaviyo' => ['connected' => filled($i['klaviyo_key'] ?? null), 'list' => $i['klaviyo_list'] ?? ''],
            'mailchimp' => ['connected' => filled($i['mailchimp_key'] ?? null), 'list' => $i['mailchimp_list'] ?? ''],
            'events' => Webhooks::EVENTS,
            'webhooks' => Webhook::latest('id')->get()->map(fn (Webhook $w) => [
                'id' => $w->id, 'url' => $w->url, 'events' => $w->events, 'is_active' => $w->is_active,
                'last_success_at' => LocalTime::iso($w->last_success_at), 'last_failure_at' => LocalTime::iso($w->last_failure_at), 'last_error' => $w->last_error,
            ]),
            'newSecret' => session('webhook_secret'),
        ]);
    }

    public function connect(Request $request, Operator $operator, MarketingSync $sync): RedirectResponse
    {
        $data = $request->validate([
            'service' => ['required', Rule::in(['klaviyo', 'mailchimp'])],
            'key' => ['required', 'string', 'max:200'],
            'list' => ['required', 'string', 'max:60'],
        ]);
        if ($error = $sync->check($data['service'], trim($data['key']), trim($data['list']))) {
            throw ValidationException::withMessages(['key' => $error]);
        }
        $i = $operator->integrations ?? [];
        $i[$data['service'].'_key'] = trim($data['key']);
        $i[$data['service'].'_list'] = trim($data['list']);
        $operator->forceFill(['integrations' => $i])->save();
        Artisan::queue('marketing:sync', ['--operator' => $operator->slug]);

        return back()->with('success', ucfirst($data['service']).' connected. Your customers are being added now; only those who opted in are subscribed.');
    }

    public function disconnect(Request $request, Operator $operator): RedirectResponse
    {
        $service = $request->validate(['service' => ['required', Rule::in(['klaviyo', 'mailchimp'])]])['service'];
        $i = $operator->integrations ?? [];
        unset($i[$service.'_key'], $i[$service.'_list']);
        $operator->forceFill(['integrations' => $i ?: null])->save();

        return back()->with('success', ucfirst($service).' disconnected.');
    }

    public function storeWebhook(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url', 'max:500', 'starts_with:https://', function (string $attribute, mixed $value, \Closure $fail) {
                if (! OutboundUrl::isPublic((string) $value)) {
                    $fail('Use a public internet address. Webhooks can’t be sent to private or local networks.');
                }
            }],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(Webhooks::EVENTS))],
        ], ['url.starts_with' => 'Use an https:// address.']);
        $secret = Str::random(40);
        Webhook::create(['url' => $data['url'], 'events' => array_values($data['events']), 'secret' => $secret]);

        return back()->with('success', 'Webhook added. Copy the signing secret now: it isn’t shown again.')->with('webhook_secret', $secret);
    }

    public function destroyWebhook(Operator $operator, Webhook $webhook): RedirectResponse
    {
        $webhook->delete();

        return back()->with('success', 'Webhook removed.');
    }
}
