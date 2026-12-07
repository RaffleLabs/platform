<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Storefront\Emails;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $operator->forceFill(['emails' => collect(Emails::KINDS)->mapWithKeys(fn ($k, $key) => [$key => $request->boolean($key)])->all()])->save();

        return back()->with('success', 'Email settings saved.');
    }
}
