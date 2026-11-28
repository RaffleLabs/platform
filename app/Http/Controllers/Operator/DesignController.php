<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Storefront\Theme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The site builder: the storefront's colours, type, shape and logo, with a live preview. */
class DesignController extends Controller
{
    public function edit(Operator $operator): Response
    {
        $theme = Theme::for($operator);

        return Inertia::render('operator/design', [
            'theme' => array_intersect_key($theme->all(), array_flip(Theme::VISUAL)),
            'defaults' => array_intersect_key(Theme::DEFAULTS, array_flip(Theme::VISUAL)),
            'logoUrl' => $theme->logoUrl(),
            'previewUrl' => $operator->url(),
            'options' => [
                'heading_style' => array_keys(Theme::HEADINGS),
                'body_font' => array_keys(Theme::BODY_FONTS),
                'corners' => array_keys(Theme::CORNERS),
            ],
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $colour = ['required', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'];
        $data = $request->validate([
            'brand' => $colour, 'background' => $colour, 'cards' => $colour, 'text' => $colour, 'muted' => $colour,
            'heading_style' => ['required', Rule::in(array_keys(Theme::HEADINGS))],
            'body_font' => ['required', Rule::in(array_keys(Theme::BODY_FONTS))],
            'corners' => ['required', Rule::in(array_keys(Theme::CORNERS))],
            'pill_buttons' => ['boolean'],
            'glow' => ['boolean'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'remove_logo' => ['boolean'],
        ], ['*.regex' => 'Choose a colour.']);

        $theme = (array) ($operator->theme ?? []);
        $theme = array_merge($theme, Theme::sanitise($data));
        $disk = Storage::disk(config('platform.media_disk'));
        if ($request->hasFile('logo') || $request->boolean('remove_logo')) {
            if (! empty($theme['logo_path'])) {
                $disk->delete($theme['logo_path']);
            }
            $theme['logo_path'] = $request->hasFile('logo') ? $request->file('logo')->store("operators/{$operator->id}/brand", config('platform.media_disk')) : null;
        }
        $operator->forceFill(['theme' => $theme])->save();

        return back()->with('success', 'Design saved. It’s live on your site now.');
    }
}
