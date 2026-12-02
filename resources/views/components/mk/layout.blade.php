@props(['title', 'description', 'path' => '/', 'schema' => [], 'breadcrumbs' => [], 'type' => 'website', 'image' => '/images/og/rafflelabs.png', 'robots' => 'index, follow, max-image-preview:large, max-snippet:-1'])
@php
    $company = $content->get('company');
    $site = 'https://'.config('platform.marketing_host');
    $canonical = $site.$path;
    $graph = array_merge([[
        '@type' => 'Organization',
        '@id' => $site.'/#organization',
        'name' => 'RaffleLabs',
        'legalName' => $company['legal_name'],
        'url' => $site.'/',
        'email' => $company['email'],
        'description' => $company['definition'],
        'logo' => $site.'/images/rafflelabs-logo.png',
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => '75 Pinders Road', 'addressLocality' => 'Hastings', 'postalCode' => 'TN35 5HE', 'addressCountry' => 'GB'],
        'identifier' => ['@type' => 'PropertyValue', 'propertyID' => 'Companies House', 'value' => $company['company_number']],
        'areaServed' => 'GB',
    ] + array_filter([
        // Set COMPANY_PHONE and COMPANY_PROFILES (comma-separated profile URLs) in the environment to add these.
        'telephone' => config('platform.company_phone'),
        'sameAs' => config('platform.company_profiles') ?: null,
    ]), [
        '@type' => 'WebSite',
        '@id' => $site.'/#website',
        'name' => 'RaffleLabs',
        'url' => $site.'/',
        'inLanguage' => 'en-GB',
        'publisher' => ['@id' => $site.'/#organization'],
    ]], $schema);
    $description = \App\Marketing\MarketingContent::plain($description);
    if (! str_starts_with($image, 'http') && ! is_file(public_path(ltrim($image, '/')))) {
        $image = '/images/og/rafflelabs.png'; // a page's own sharing image hasn't been drawn yet
    }
    $imageUrl = str_starts_with($image, 'http') ? $image : $site.$image;
    $analytics = \App\Marketing\Analytics::config();
    $nav = $content->get('nav');
    $app = 'https://'.config('platform.app_host');
    $href = fn (string $h) => str_starts_with($h, 'app:') ? $app.substr($h, 4) : $h;
    $section = str_starts_with($path, '/guides/') ? 'Resources' : collect($nav)->search(fn ($menu) => collect($menu['columns'])->flatMap(fn ($c) => $c[1])->contains(fn ($i) => strtok($i[1], '#') === $path));
    if ($breadcrumbs) {
        $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => collect([['Home', '/'], ...$breadcrumbs])->values()->map(fn ($b, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'name' => $b[0], 'item' => $site.$b[1],
        ])->all()];
    }
@endphp
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    @unless (str_contains($robots, 'noindex'))<link rel="canonical" href="{{ $canonical }}">@endunless
    <link rel="alternate" type="application/rss+xml" title="RaffleLabs guides" href="/guides/feed.xml">
    <meta name="robots" content="{{ $robots }}">
    <meta property="og:type" content="{{ $type }}">
    <meta property="og:site_name" content="RaffleLabs">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:locale" content="en_GB">
    <meta property="og:image" content="{{ $imageUrl }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="RaffleLabs: prize competition websites">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta name="twitter:image" content="{{ $imageUrl }}">
    <meta name="theme-color" content="#09090b">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @if (config('platform.google_site_verification'))<meta name="google-site-verification" content="{{ config('platform.google_site_verification') }}">@endif
    @if ($analytics)<script>window.rlAnalytics={!! json_encode($analytics, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) !!};</script>@endif
    <link rel="preload" href="/fonts/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/inter-tight-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <script>document.documentElement.classList.add('js');setTimeout(function(){if(window.mkReady)return;document.querySelectorAll('[data-in]').forEach(function(e){e.classList.add('in')})},2500)</script>
    @vite(['resources/css/marketing.css', 'resources/js/marketing.ts'])
    @stack('head')
    <script type="application/ld+json">{!! \App\Marketing\MarketingContent::jsonLd($graph) !!}</script>
</head>
<body @if (session('enquiry_sent')) data-enquiry-sent="{{ session('enquiry_sent') }}" @endif>
<a href="#main" class="sr-only">Skip to content</a>
<header class="top">
    <div class="w">
        <a href="/" class="logo" aria-label="RaffleLabs home"><img src="/images/rafflelabs-logo-white.svg" alt="RaffleLabs" width="120" height="22"></a>
        <nav aria-label="Main">
            <ul class="menu">
                @foreach ($nav as $label => $menu)
                    @php($id = 'mega-'.\Illuminate\Support\Str::slug($label))
                    <li class="mega-item" data-mega>
                        <button type="button" class="mega-trigger" aria-expanded="false" aria-controls="{{ $id }}" @if ($section === $label) data-current @endif>{{ $label }}<x-mk.icon name="chevron" :size="14" class="chev" /></button>
                        <div class="mega" id="{{ $id }}">
                            <div class="w mega-grid">
                                @foreach ($menu['columns'] as [$heading, $items])
                                    <div class="mega-col">
                                        <p class="mega-h">{{ $heading }}</p>
                                        <ul>
                                            @foreach ($items as [$t, $h, $d, $ico])
                                                <li><a href="{{ $href($h) }}" class="mega-link" @if ($h === $path) aria-current="page" @endif><span class="mega-ico"><x-mk.icon :name="$ico" /></span><span><span class="mega-t">{{ $t }}</span><span class="mega-d">{{ $d }}</span></span></a></li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endforeach
                                @php([$eyebrow, $ft, $fd, $fh, $fcta] = $menu['feature'])
                                <a href="{{ $href($fh) }}" class="mega-feature">
                                    <span class="pill">{{ $eyebrow }}</span>
                                    <span class="mega-ft d">{{ $ft }}</span>
                                    <span class="mega-fd">{{ $fd }}</span>
                                    <span class="mega-fcta">{{ $fcta }} <x-mk.icon name="arrow" :size="16" /></span>
                                </a>
                            </div>
                        </div>
                    </li>
                @endforeach
                <li><a href="/pricing/" class="menu-link" @if ($path === '/pricing/') aria-current="page" @endif>Pricing</a></li>
            </ul>
        </nav>
        <div class="top-actions">
            <a href="https://{{ config('platform.app_host') }}/login" class="btn hide-sm" style="min-height:36px;font-size:14px">Sign in</a>
            <a href="/book-a-demo/" class="btn btn-lime" style="min-height:36px;font-size:14px"><span class="hide-xs">Book a live demo</span><span class="show-xs">Book a demo</span></a>
            <button type="button" class="btn burger" style="min-height:36px;padding:0 10px" data-burger aria-controls="mobile-menu" aria-expanded="false" aria-label="Menu"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
        </div>
    </div>
    <nav id="mobile-menu" class="mobile" hidden aria-label="Mobile">
        @foreach ($nav as $label => $menu)
            <details class="m-group" @if ($section === $label) open @endif>
                <summary>{{ $label }}<x-mk.icon name="chevron" :size="16" /></summary>
                @foreach ($menu['columns'] as [$heading, $items])
                    <p class="group">{{ $heading }}</p>
                    @foreach ($items as [$t, $h, $d, $ico])<a href="{{ $href($h) }}">{{ $t }}</a>@endforeach
                @endforeach
            </details>
        @endforeach
        <a href="/pricing/" class="m-top">Pricing</a>
        <a href="{{ $app }}/login" class="m-top">Sign in</a>
    </nav>
</header>

<main id="main">
    @if ($breadcrumbs)
        {{-- The same trail as the BreadcrumbList schema above. --}}
        <nav class="crumbs" aria-label="Breadcrumb">
            <ol class="w">
                @foreach ([['Home', '/'], ...$breadcrumbs] as [$crumb, $url])
                    @if ($loop->last)<li><span aria-current="page">{{ $crumb }}</span></li>@else<li><a href="{{ $url }}">{{ $crumb }}</a></li>@endif
                @endforeach
            </ol>
        </nav>
    @endif
    {{ $slot }}
</main>

<footer class="foot">
    <div class="w">
        <div class="foot-cols">
            <div style="grid-column:span 1">
                <a href="/" class="logo" aria-label="RaffleLabs home"><img src="/images/rafflelabs-logo-white.svg" alt="RaffleLabs" width="120" height="22"></a>
                <p class="mu" style="margin-top:12px;max-width:280px">{{ $company['definition'] }}</p>
            </div>
            <div><h2>Services</h2><ul>
                <li><a href="/pricing/">Pricing</a></li><li><a href="/portfolio/">Portfolio</a></li><li><a href="/platform/">Pay-monthly platform</a></li>
                <li><a href="/payment-gateway/">Payment Gateway</a></li><li><a href="/licensing/">RMG Licensing</a></li><li><a href="/funding/">Funding</a></li>
                <li><a href="/influencers/">For Influencers</a></li><li><a href="/features/#hosting-support">Hosting &amp; Support</a></li>
            </ul></div>
            <div><h2>Development Features</h2><ul>
                <li><a href="/features/#instant-wins">Instant Wins</a></li><li><a href="/mini-games/">Mini Games</a></li><li><a href="/features/#site-credit">Player Wallets &amp; Site Credit</a></li>
                <li><a href="/features/#payments">Secure Payment Gateway</a></li><li><a href="/features/#analytics">Built-in Analytics</a></li><li><a href="/features/#play-safe">Play-Safe Limits</a></li><li><a href="/verity/">Verifiable Draws</a></li>
            </ul></div>
            <div><h2>Migrate to RaffleLabs</h2><ul>
                <li><a href="/migrate/">How migration works</a></li><li><a href="/migrate/rafflex/">From RaffleX</a></li><li><a href="/migrate/compengine/">From CompEngine</a></li>
                <li><a href="/migrate/wordpress/">From WordPress</a></li><li><a href="/migrate/nera-marketing/">From Nera Marketing</a></li><li><a href="/migrate/zap/">From Zap</a></li><li><a href="/compare/">Compare platforms</a></li>
            </ul></div>
            <div><h2>Guides</h2><ul>
                <li><a href="/guides/start-a-competition-website/">Start a competition business</a></li><li><a href="/guides/licence-for-prize-competitions/">Do you need a licence?</a></li><li><a href="/guides/free-entry-route-and-skill-questions/">Free entry rules</a></li><li><a href="/guides/cost-to-start-a-competition-business/">Start-up costs and profit</a></li><li><a href="/guides/competition-website-cost/">Competition website costs</a></li><li><a href="/guides/payment-gateways-for-competition-websites/">Payment gateways</a></li><li><a href="/guides/meta-rmg-approval/">Meta approval</a></li><li><a href="/guides/marketing-a-competition-site/">Your first 90 days</a></li>
                <li><a href="/guides/prize-draw-voluntary-code/">The Voluntary Code</a></li><li><a href="/guides/wordpress-vs-competition-platform/">WordPress vs a platform</a></li><li><a href="/tools/ticket-price-calculator/">Ticket price calculator</a></li><li><a href="/tools/odds-calculator/">Odds calculator</a></li><li><a href="/glossary/">Glossary</a></li><li><a href="/guides/">All guides</a></li>
            </ul></div>
            <div><h2>Legal</h2><ul>
                <li><a href="/privacy-policy/">Privacy Policy</a></li><li><a href="/terms-of-use/">Terms of Use</a></li><li><a href="/complaints-policy/">Complaints Policy</a></li><li><a href="/privacy-policy/#cookies" @if ($analytics) data-cookie-settings @endif>Cookie Settings</a></li>
            </ul></div>
        </div>
        <div class="foot-base">
            <span>© {{ now()->year }} RaffleLabs is a trading name of {{ $company['legal_name'] }}, registered in England &amp; Wales, company no. {{ $company['company_number'] }}. Registered office: {{ $company['address'] }}.</span>
            <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a>
        </div>
    </div>
</footer>
@if ($analytics)
    <div class="cookie-panel" data-cookie-panel hidden role="dialog" aria-labelledby="cookie-title" aria-live="polite">
        <p id="cookie-title" class="cookie-t">Cookie settings</p>
        <p class="cookie-d">We’d like to count visits and which pages and buttons people use, so we can improve this site. It’s anonymous: no advertising, and nothing that identifies you. <a class="link" href="/privacy-policy/#cookies">More about this</a></p>
        <div class="cookie-actions">
            <button type="button" class="btn" data-cookie-choice="off">{{ $analytics['consent'] === 'optin' ? 'No thanks' : 'Turn off statistics' }}</button>
            <button type="button" class="btn btn-lime" data-cookie-choice="on">{{ $analytics['consent'] === 'optin' ? 'Allow statistics' : 'Keep statistics on' }}</button>
        </div>
    </div>
@endif
    {{-- Anything already on screen when the page first paints shows straight away (no fade), so it never holds back the largest paint or shifts. --}}
    <script>(function(){var h=window.innerHeight;document.querySelectorAll('[data-in]').forEach(function(e){if(e.getBoundingClientRect().top<h)e.classList.add('in','now')})})()</script>
</body>
</html>
