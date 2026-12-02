<?php

namespace App\Http\Controllers;

use App\Docs\Docs;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** The help docs on the marketing site (/docs/ and /docs/{slug}/). See App\Docs\Docs for how pages are written. */
class DocsController extends Controller
{
    public function __construct(private Docs $docs) {}

    public function index(): View
    {
        return view('marketing.docs.index', ['docs' => $this->docs, 'path' => '/docs/']);
    }

    public function show(string $slug): View
    {
        abort_unless($this->docs->exists($slug), 404);
        [$prev, $next] = $this->docs->neighbours($slug);

        return view('marketing.docs.show', [
            'docs' => $this->docs, 'page' => $this->docs->page($slug), 'path' => "/docs/{$slug}/",
            'prev' => $prev ? $this->docs->page($prev) : null, 'next' => $next ? $this->docs->page($next) : null,
        ]);
    }

    /** The search index, loaded by the search box the first time it's used. */
    public function search(): Response
    {
        return response(json_encode($this->docs->searchIndex(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json', 'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /** The raw Markdown of a page, for "Copy page" and for AI assistants. */
    public function markdown(string $slug): Response
    {
        abort_unless($this->docs->exists($slug), 404);
        $p = $this->docs->page($slug);

        return response("# {$p['title']}\n\n{$p['markdown']}\n", 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }
}
