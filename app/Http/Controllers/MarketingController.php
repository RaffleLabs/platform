<?php

namespace App\Http\Controllers;

use App\Docs\Docs;
use App\Mail\EnquiryReceived;
use App\Marketing\MarketingContent;
use App\Models\Enquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * rafflelabs.co.uk. Every page keeps the URL, title phrase and H1 job it ranked for before the relaunch
 * (see the SEO plan); new pages are added alongside. All content is server-rendered.
 */
class MarketingController extends Controller
{
    /** Pages that are just a view (URL path => view). */
    public const PAGES = [
        '/' => 'home', '/features/' => 'features', '/mini-games/' => 'mini-games', '/pricing/' => 'pricing',
        '/portfolio/' => 'portfolio', '/custom-platforms/' => 'custom-platforms', '/payment-gateway/' => 'payment-gateway', '/licensing/' => 'licensing',
        '/funding/' => 'funding', '/influencers/' => 'influencers', '/contact/' => 'contact', '/lets-talk/' => 'lets-talk', '/book-a-demo/' => 'book-a-demo',
        '/privacy-policy/' => 'legal.privacy', '/terms-of-use/' => 'legal.terms',
        '/complaints-policy/' => 'legal.complaints', '/platform/' => 'platform', '/verity/' => 'verity',
        '/compare/' => 'compare', '/guides/' => 'guides.index', '/glossary/' => 'glossary', '/tools/' => 'tools.index',
        '/tools/ticket-price-calculator/' => 'tools.ticket-price', '/tools/odds-calculator/' => 'tools.odds',
    ];

    public function __construct(private MarketingContent $content) {}

    public function page(Request $request): View
    {
        $path = '/'.trim($request->path(), '/');
        $path = $path === '/' ? '/' : $path.'/';
        abort_unless(isset(self::PAGES[$path]), 404);
        if ($path === '/book-a-demo/') {
            return app(DemoBookingController::class)->show($request);
        }

        return view('marketing.'.self::PAGES[$path], ['path' => $path]);
    }

    /** Every instant-win game, playable with sample results (resources/js/games-showcase.tsx). */
    public function games(): View
    {
        return view('marketing.games', ['path' => '/games/']);
    }

    public function caseStudy(string $slug): View
    {
        $study = $this->content->get("portfolio.{$slug}");
        abort_if($study === null, 404);

        return view('marketing.case-study', ['slug' => $slug, 'study' => $study, 'path' => "/portfolio/{$slug}/"]);
    }

    /** /migrate/ (the hub, RaffleX tab first) and /migrate/{provider}/: one page per provider, same tabs on each. */
    public function migrate(?string $provider = null): View
    {
        $providers = $this->content->migrations('providers');
        abort_if($provider !== null && ! isset($providers[$provider]), 404);

        return view('marketing.migrate', [
            'providers' => $providers, 'current' => $provider, 'hub' => $provider === null,
            'path' => $provider === null ? '/migrate/' : "/migrate/{$provider}/",
        ]);
    }

    public function guide(string $slug): View
    {
        $guide = $this->content->guides($slug);
        abort_if($guide === null, 404);

        return view('marketing.guides.show', ['slug' => $slug, 'guide' => $guide, 'path' => "/guides/{$slug}/"]);
    }

    public function enquire(Request $request): RedirectResponse
    {
        if (filled($request->input('nickname'))) {
            return back(); // a bot filled the hidden field
        }
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Enquiry::TYPES))],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'company' => ['nullable', 'string', 'max:120'],
            'website' => ['nullable', 'string', 'max:255'],
            'volume' => [Rule::requiredIf(in_array($request->input('type'), ['payments', 'funding'], true)), 'nullable', Rule::in($this->content->get('volumes'))],
            'message' => [Rule::requiredIf($request->input('type') === 'contact'), 'nullable', 'string', 'max:5000'],
            'page' => ['nullable', 'string', 'max:120'],
        ], ['volume.required' => 'Choose your monthly processing volume.', 'message.required' => 'Tell us a little about what you need.']);

        $enquiry = Enquiry::create($data + ['ip_address' => $request->ip()]);
        try {
            Mail::to(config('platform.enquiries_to'))->send(new EnquiryReceived($enquiry));
        } catch (\Throwable $e) {
            Log::error('Enquiry email not sent', ['enquiry' => $enquiry->id, 'error' => $e->getMessage()]);
        }

        return redirect(($data['page'] ?? '/').'#'.($data['type'] === 'contact' ? 'message' : 'enquiry'))->with('enquiry_sent', $data['type']);
    }

    public function sitemap(): Response
    {
        $urls = array_merge(
            array_keys(self::PAGES),
            ['/games/', '/migrate/', '/docs/'],
            array_map(fn ($slug) => "/docs/{$slug}/", app(Docs::class)->slugs()),
            array_map(fn ($slug) => "/migrate/{$slug}/", array_keys($this->content->migrations('providers'))),
            array_map(fn ($slug) => "/guides/{$slug}/", array_keys($this->content->guides())),
            array_map(fn ($slug) => "/portfolio/{$slug}/", array_keys($this->content->get('portfolio'))),
        );
        $modified = collect($this->content->guides())->mapWithKeys(fn ($g, $slug) => ["/guides/{$slug}/" => $g['updated']])->all();
        $xml = view('marketing.sitemap', ['urls' => $urls, 'modified' => $modified, 'base' => 'https://'.config('platform.marketing_host')])->render();

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots(): Response
    {
        $host = 'https://'.config('platform.marketing_host');
        $body = "# rafflelabs.co.uk: search engines and AI assistants are welcome.\nUser-agent: *\nAllow: /\nDisallow: /enquiries/\n\n";
        foreach (['GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'ClaudeBot', 'Claude-SearchBot', 'Google-Extended', 'Applebot-Extended'] as $bot) {
            $body .= "User-agent: {$bot}\nAllow: /\n\n";
        }

        return response($body."Sitemap: {$host}/sitemap.xml\n", 200, ['Content-Type' => 'text/plain']);
    }

    /** RSS 2.0 feed of the guides, newest first (/guides/feed.xml). */
    public function guidesFeed(): Response
    {
        $guides = collect($this->content->guides())->sortByDesc(fn ($g) => $g['published'].' '.$g['updated']);
        $xml = view('marketing.guides.feed', ['guides' => $guides, 'base' => 'https://'.config('platform.marketing_host')])->render();

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=utf-8']);
    }

    public function llms(): Response
    {
        return response(view('marketing.llms')->render(), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
