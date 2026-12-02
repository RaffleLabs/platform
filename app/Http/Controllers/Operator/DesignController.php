<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Media\Uploads;
use App\Models\Operator;
use App\Models\Tenant\Category;
use App\Storefront\Games;
use App\Storefront\Sections;
use App\Storefront\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The website builder: the storefront's look (colours, fonts, shape, layout options), its top bar, logo and the
 * home page sections, with a live preview of unsaved changes.
 */
class DesignController extends Controller
{
    /** How long a preview link works. */
    private const PREVIEW_MINUTES = 120;

    /** Keys the builder edits (text such as the tagline lives in site settings). */
    private const EDITABLE = [
        'brand', 'accent', 'background', 'cards', 'text', 'muted', 'heading_style', 'heading_italic', 'heading_upper',
        'body_font', 'corners', 'pill_buttons', 'glow', 'button_style', 'card_style', 'image_ratio', 'mobile_columns',
        'background_style', 'container', 'ticker', 'ticker_scroll', 'show_wins_today', 'mobile_bar', 'sections',
        'activity_toasts', 'selling_fast', 'motion', 'confetti', 'reveal_style', 'game_skin', 'daily_spin', 'spin_prizes', 'vip', 'vip_tiers', 'menu',
    ];

    public function edit(Operator $operator): Response
    {
        $theme = Theme::for($operator);
        $values = array_intersect_key($theme->all(), array_flip(self::EDITABLE));
        $values['ticker'] = $theme->tickerMessages();
        $disk = Storage::disk(config('platform.media_disk'));

        return Inertia::render('operator/design', [
            'theme' => $values,
            'fontDefaults' => collect(Theme::HEADINGS)->map(fn ($h) => ['italic' => $h[1], 'upper' => $h[3]]),
            'logoUrl' => $theme->logoUrl(),
            'mediaBase' => rtrim($disk->url('x'), 'x'),
            'previewUrl' => $operator->url(),
            'catalogue' => Sections::catalogue(),
            'categories' => Category::orderBy('sort_order')->get(['name', 'slug']),
            'games' => Games::forPicker(),
            'studioUrl' => 'https://'.config('platform.marketing_host').'/games/',
            'options' => [
                'heading_style' => collect(Theme::HEADINGS)->map(fn ($h, $k) => ['value' => $k, 'label' => $h[6], 'family' => $h[5]])->values(),
                'body_font' => collect(Theme::BODY_FONTS)->map(fn ($f, $k) => ['value' => $k, 'label' => $f[2], 'family' => $f[1]])->values(),
                'corners' => array_keys(Theme::CORNERS),
                ...Theme::OPTIONS,
            ],
        ]);
    }

    public function update(Request $request, Operator $operator): RedirectResponse
    {
        $request->validate([
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_logo' => ['boolean'],
        ]);
        $clean = $this->design($request, $operator);

        $theme = array_merge((array) ($operator->theme ?? []), $clean);
        $disk = Storage::disk(config('platform.media_disk'));
        if ($request->hasFile('logo') || $request->boolean('remove_logo')) {
            if (! empty($theme['logo_path'])) {
                $disk->delete($theme['logo_path']);
            }
            $theme['logo_path'] = $request->hasFile('logo') ? Uploads::image($request->file('logo'), "operators/{$operator->id}/brand", 800) : null;
        }
        $operator->forceFill(['theme' => $theme])->save();

        return back()->with('success', 'Design saved. It’s live on your site now.');
    }

    /** Stores unsaved changes for a short while and returns a link that shows the site with them. */
    public function preview(Request $request, Operator $operator): JsonResponse
    {
        $clean = $this->design($request, $operator);
        $token = Str::random(40);
        Cache::put("sf-preview:{$token}", ['operator' => $operator->id, 'theme' => $clean], now()->addMinutes(self::PREVIEW_MINUTES));

        return response()->json(['url' => $operator->url().'?sf_preview='.$token]);
    }

    /** An image for a section (a banner), uploaded straight away so the preview can show it. */
    public function media(Request $request, Operator $operator): JsonResponse
    {
        $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:4096']]);
        $path = Uploads::image($request->file('image'), "operators/{$operator->id}/sections", 2000);

        return response()->json(['path' => $path, 'url' => Storage::disk(config('platform.media_disk'))->url($path)]);
    }

    /**
     * The builder's settings, from a JSON `design` field (the builder) or plain fields, checked and cleaned.
     *
     * @return array<string, mixed>
     */
    private function design(Request $request, Operator $operator): array
    {
        $input = $request->has('design') ? json_decode((string) $request->input('design'), true) : $request->except(['logo', 'remove_logo', '_token']);
        if (! is_array($input)) {
            throw ValidationException::withMessages(['design' => 'Something went wrong reading your design. Please try again.']);
        }
        $colour = ['sometimes', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'];
        Validator::make($input, [
            'brand' => $colour, 'accent' => $colour, 'background' => $colour, 'cards' => $colour, 'text' => $colour, 'muted' => $colour,
            'heading_style' => ['sometimes', Rule::in(array_keys(Theme::HEADINGS))],
            'body_font' => ['sometimes', Rule::in(array_keys(Theme::BODY_FONTS))],
            'corners' => ['sometimes', Rule::in(array_keys(Theme::CORNERS))],
            'sections' => ['sometimes', 'array', 'max:'.Sections::MAX],
            'ticker' => ['sometimes', 'array', 'max:8'],
        ], ['*.regex' => 'Choose a colour.', 'sections.max' => 'You can have up to '.Sections::MAX.' sections.'])->validate();

        return Theme::sanitise(array_intersect_key($input, array_flip(self::EDITABLE)), $operator);
    }
}
