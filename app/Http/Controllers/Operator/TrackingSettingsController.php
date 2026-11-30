<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Storefront\Tracking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Analytics and ad pixel IDs for the storefront. Stored with the site's theme. */
class TrackingSettingsController extends Controller
{
    public function edit(Operator $operator): Response
    {
        return Inertia::render('operator/settings/tracking', [
            'tracking' => (array) (($operator->theme ?? [])['tracking'] ?? []),
            'services' => collect(Tracking::SERVICES)->map(fn ($s, $key) => ['key' => $key, 'name' => $s[0], 'example' => $s[2]])->values(),
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $input = $request->only(array_keys(Tracking::SERVICES));
        if ($bad = Tracking::invalid($input)) {
            throw ValidationException::withMessages(collect($bad)->mapWithKeys(fn ($key) => [
                $key => 'That doesn’t look like a '.Tracking::SERVICES[$key][0].' ID. It should look like '.Tracking::SERVICES[$key][2].'.',
            ])->all());
        }
        $operator->forceFill(['theme' => array_merge((array) ($operator->theme ?? []), ['tracking' => Tracking::clean($input)])])->save();

        return back()->with('success', 'Tracking saved. It starts once a visitor accepts cookies.');
    }
}
