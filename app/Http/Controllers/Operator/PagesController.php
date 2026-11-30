<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Page;
use App\Storefront\InfoPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** The storefront's info pages: standard wording, or the operator's own (Markdown). */
class PagesController extends Controller
{
    public function index(Operator $operator): Response
    {
        $saved = Page::whereNotNull('body')->where('body', '!=', '')->pluck('updated_at', 'slug');
        $base = $operator->url();

        return Inertia::render('operator/pages/index', [
            'pages' => collect(InfoPages::PAGES)->map(fn ($p, $slug) => [
                'slug' => $slug, 'title' => $p[0], 'about' => $p[2],
                'custom' => $saved->has($slug) || (in_array($slug, ['terms', 'privacy'], true) && trim((string) (($operator->theme ?? [])[$slug] ?? '')) !== ''),
                'updated_at' => ($at = $saved->get($slug)) ? Carbon::parse($at)->toIso8601String() : null,
                'url' => rtrim($base, '/').'/'.$slug,
            ])->values(),
        ]);
    }

    public function edit(Operator $operator, string $page): Response
    {
        abort_unless(isset(InfoPages::PAGES[$page]), 404);

        return Inertia::render('operator/pages/edit', [
            'page' => [
                'slug' => $page, 'title' => InfoPages::PAGES[$page][0], 'about' => InfoPages::PAGES[$page][2],
                'body' => InfoPages::custom($page, $operator),
                'standard' => InfoPages::standardMarkdown($page, $operator),
                'url' => $operator->url($page),
            ],
        ]);
    }

    public function update(Request $request, Operator $operator, string $page): RedirectResponse
    {
        abort_unless(isset(InfoPages::PAGES[$page]), 404);
        $data = $request->validate(['body' => ['nullable', 'string', 'max:60000']]);
        $body = trim((string) ($data['body'] ?? ''));

        if ($body === '') {
            Page::where('slug', $page)->delete();
        } else {
            Page::updateOrCreate(['slug' => $page], ['body' => $body]);
        }
        // Terms and privacy used to live in the theme; the pages table takes over.
        if (in_array($page, ['terms', 'privacy'], true) && array_key_exists($page, (array) $operator->theme)) {
            $theme = (array) $operator->theme;
            unset($theme[$page]);
            $operator->forceFill(['theme' => $theme])->save();
        }

        return back()->with('success', $body === '' ? 'Back to the standard wording.' : 'Page saved. It’s live on your site now.');
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:60000']]);

        return response()->json(['html' => InfoPages::html((string) ($data['body'] ?? ''))]);
    }
}
