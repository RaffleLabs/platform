<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Storefront\Theme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Business details (shown in the footer, terms and postal entry page) and the site's words. */
class SiteDetailsController extends Controller
{
    private const SOCIALS = ['facebook', 'instagram', 'tiktok'];

    public function edit(Operator $operator): Response
    {
        $theme = Theme::for($operator);

        return Inertia::render('operator/settings/site', [
            'details' => [
                'name' => $operator->name,
                'legal_name' => $operator->legal_name ?? '',
                'company_number' => $operator->company_number ?? '',
                'postal_address' => $operator->postal_address ?? '',
                'contact_email' => $operator->contact_email ?? '',
                'support_phone' => $operator->support_phone ?? '',
                'tagline' => $theme->get('tagline'),
                'announcement' => $theme->get('announcement'),
                'socials' => array_merge(array_fill_keys(self::SOCIALS, ''), (array) $theme->get('socials')),
                'terms' => $operator->theme['terms'] ?? '',
                'privacy' => $operator->theme['privacy'] ?? '',
            ],
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'legal_name' => ['nullable', 'string', 'max:150'],
            'company_number' => ['nullable', 'string', 'max:20'],
            'postal_address' => ['nullable', 'string', 'max:500'],
            'contact_email' => ['required', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:30'],
            'tagline' => ['nullable', 'string', 'max:140'],
            'announcement' => ['nullable', 'string', 'max:160'],
            'socials' => ['array'],
            'socials.*' => ['nullable', 'url:https', 'max:255'],
            'terms' => ['nullable', 'string', 'max:60000'],
            'privacy' => ['nullable', 'string', 'max:60000'],
        ], ['socials.*.url' => 'Use the full https:// link to your page.']);

        $theme = (array) ($operator->theme ?? []);
        $theme['tagline'] = $data['tagline'] ?? null;
        $theme['announcement'] = $data['announcement'] ?? '';
        $theme['socials'] = array_filter(array_intersect_key($data['socials'] ?? [], array_flip(self::SOCIALS)));
        $theme['terms'] = $data['terms'] ?? null;
        $theme['privacy'] = $data['privacy'] ?? null;

        $operator->forceFill([
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?? null,
            'company_number' => $data['company_number'] ?? null,
            'postal_address' => $data['postal_address'] ?? null,
            'contact_email' => $data['contact_email'],
            'support_phone' => $data['support_phone'] ?? null,
            'theme' => $theme,
        ])->save();

        return back()->with('success', 'Saved.');
    }
}
