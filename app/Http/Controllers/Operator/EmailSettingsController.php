<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Storefront\Emails;
use App\Storefront\Trustpilot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Emails: which automatic emails customers get (App\Storefront\Emails). */
class EmailSettingsController extends Controller
{
    public function edit(Operator $operator): Response
    {
        return Inertia::render('operator/settings/emails', [
            'kinds' => collect(Emails::KINDS)->map(fn ($k, $key) => ['key' => $key, 'name' => $k[0], 'description' => $k[1]])->values(),
            'settings' => Emails::settings($operator),
            'trustpilot' => Trustpilot::settings($operator),
            'trustpilotWhen' => Trustpilot::WHEN,
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate([
            'trustpilot_bcc' => ['nullable', 'email', 'max:255'],
            'trustpilot_when' => ['nullable', Rule::in(array_keys(Trustpilot::WHEN))],
        ], ['trustpilot_bcc.email' => 'Paste the address Trustpilot gave you, e.g. yoursite+abc123@invite.trustpilot.com.']);
        $operator->forceFill(['emails' => collect(Emails::KINDS)->mapWithKeys(fn ($k, $key) => [$key => $request->boolean($key)])->all() + [
            'trustpilot_bcc' => trim((string) ($data['trustpilot_bcc'] ?? '')),
            'trustpilot_when' => $data['trustpilot_when'] ?? 'off',
        ]])->save();

        return back()->with('success', 'Email settings saved.');
    }
}
