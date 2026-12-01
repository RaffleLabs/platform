<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The go-live checklist for a new site, and the button that takes it live. */
class SetupController extends Controller
{
    public function show(Operator $operator): Response
    {
        return Inertia::render('operator/setup', [
            'steps' => $this->steps($operator),
            'status' => $operator->status,
            'siteUrl' => $operator->url(),
        ]);
    }

    public function goLive(Request $request, Operator $operator): RedirectResponse
    {
        $missing = collect($this->steps($operator))->where('required', true)->where('done', false);
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['go_live' => 'Finish these first: '.$missing->pluck('title')->join(', ', ' and ').'.']);
        }
        abort_if($operator->status === 'suspended', 403);
        $operator->forceFill(['status' => 'live', 'went_live_at' => $operator->went_live_at ?? now()])->save();

        return to_route('operator.overview', $operator)->with('success', 'You’re live! Your site is open to the public.');
    }

    /** @return list<array{key:string, title:string, body:string, done:bool, required:bool, href:string}> */
    private function steps(Operator $operator): array
    {
        $base = "/sites/{$operator->slug}";
        $settings = $operator->payment_settings ?? [];
        $payments = ($settings['environment'] ?? null) === 'production' && match ($operator->payment_provider) {
            'cashflows' => ! empty($settings['api_key']),
            'dna' => ! empty($settings['client_secret']) && ! empty($settings['terminal_id']),
            default => false,
        };

        return [
            ['key' => 'details', 'title' => 'Business details', 'body' => 'Your company name, postal address (for free entries) and contact email.',
                'done' => $operator->legal_name && $operator->postal_address && $operator->contact_email, 'required' => true, 'href' => "{$base}/settings/site"],
            ['key' => 'design', 'title' => 'Design your site', 'body' => 'Your brand colour, logo and fonts.',
                'done' => ! empty($operator->theme['brand']) || ! empty($operator->theme['logo_path']), 'required' => false, 'href' => "{$base}/design"],
            ['key' => 'competition', 'title' => 'Publish a competition', 'body' => 'At least one competition on sale or ready to launch.',
                'done' => Competition::whereNotNull('verity_ref')->exists(), 'required' => true, 'href' => "{$base}/competitions/create"],
            ['key' => 'payments', 'title' => 'Take payments', 'body' => 'Connect your live Cashflows or DNA Payments account.',
                'done' => $payments, 'required' => true, 'href' => "{$base}/settings/payments"],
            ['key' => 'domain', 'title' => 'Your own domain', 'body' => 'Optional: use your own web address instead of '.$operator->freeHost().'.',
                'done' => $operator->domains()->whereNotNull('verified_at')->exists(), 'required' => false, 'href' => "{$base}/settings/domains"],
        ];
    }
}
