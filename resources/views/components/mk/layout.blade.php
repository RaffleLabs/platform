@props(['title', 'description', 'path' => '/', 'schema' => [], 'breadcrumbs' => []])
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
    ]], $schema);
    if ($breadcrumbs) {
        $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => collect([['Home', '/'], ...$breadcrumbs])->values()->map(fn ($b, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'name' => $b[0], 'item' => $site.$b[1],
        ])->all()];
    }
    $menus = [
        'Web Development' => [['Features', '/features/'], ['Instant wins', '/features/#instant-wins'], ['Wallets & site credit', '/features/#site-credit'], ['Admin & analytics', '/features/#admin'], ['Hosting & support', '/features/#hosting-support'], ['Mini Games', '/mini-games/'], ['Pricing', '/pricing/'], ['Portfolio', '/portfolio/'], ['Verifiable draws', '/verity/']],
        'Platform' => [['Pay-monthly platform', '/platform/'], ['Pay-monthly pricing', '/pricing/#monthly'], ['Move from RaffleX', '/migrate-from-rafflex/'], ['Start your site', 'https://'.config('platform.app_host').'/get-started']],
    ];
    $links = [['Payment Gateway', '/payment-gateway/'], ['RMG Licensing', '/licensing/'], ['Funding', '/funding/'], ['Contact', '/contact/']];
@endphp
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="RaffleLabs">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:locale" content="en_GB">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#09090b">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Inter+Tight:wght@600;700;800&display=swap">
    @vite(['resources/css/marketing.css', 'resources/js/marketing.ts'])
    <script type="application/ld+json">{!! \App\Marketing\MarketingContent::jsonLd($graph) !!}</script>
</head>
<body>
<a href="#main" class="sr-only">Skip to content</a>
<header class="top">
    <div class="w">
        <a href="/" class="logo" aria-label="RaffleLabs home"><span class="logo-mark"><svg width="18" height="18" viewBox="0 0 32 32" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="M5 7a2 2 0 0 0-2 2v4a3 3 0 0 1 0 6v4a2 2 0 0 0 2 2h22a2 2 0 0 0 2-2v-4a3 3 0 0 1 0-6V9a2 2 0 0 0-2-2H5Zm15 3.5a1 1 0 1 0-2 0v1a1 1 0 1 0 2 0v-1Zm0 5a1 1 0 1 0-2 0v1a1 1 0 1 0 2 0v-1Zm0 5a1 1 0 1 0-2 0v1a1 1 0 1 0 2 0v-1Z"/></svg></span><span class="d">RaffleLabs</span></a>
        <nav aria-label="Main">
            <ul class="menu">
                @foreach ($menus as $label => $items)
                    <li><span tabindex="0">{{ $label }}</span>
                        <div class="sub"><ul>@foreach ($items as [$t, $href])<li><a href="{{ $href }}">{{ $t }}</a></li>@endforeach</ul></div>
                    </li>
                @endforeach
                @foreach ($links as [$t, $href])
                    <li><a href="{{ $href }}" @if ($path === $href) aria-current="page" @endif>{{ $t }}</a></li>
                @endforeach
            </ul>
        </nav>
        <div class="top-actions">
            <a href="https://{{ config('platform.app_host') }}/login" class="btn hide-sm" style="min-height:36px;font-size:14px">Sign in</a>
            <a href="/book-a-demo/" class="btn btn-lime" style="min-height:36px;font-size:14px"><span class="hide-xs">Book a live demo</span><span class="show-xs">Book a demo</span></a>
            <button type="button" class="btn burger" style="min-height:36px;padding:0 10px" data-burger aria-controls="mobile-menu" aria-expanded="false" aria-label="Menu"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
        </div>
    </div>
    <nav id="mobile-menu" class="mobile" hidden aria-label="Mobile">
        @foreach ($menus as $label => $items)
            <p class="group">{{ $label }}</p>
            @foreach ($items as [$t, $href])<a href="{{ $href }}">{{ $t }}</a>@endforeach
        @endforeach
        <p class="group">More</p>
        @foreach ($links as [$t, $href])<a href="{{ $href }}">{{ $t }}</a>@endforeach
    </nav>
</header>

<main id="main">{{ $slot }}</main>

<footer class="foot">
    <div class="w">
        <div class="foot-cols">
            <div style="grid-column:span 1">
                <a href="/" class="logo"><span class="logo-mark"><svg width="16" height="16" viewBox="0 0 32 32" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="M5 7a2 2 0 0 0-2 2v4a3 3 0 0 1 0 6v4a2 2 0 0 0 2 2h22a2 2 0 0 0 2-2v-4a3 3 0 0 1 0-6V9a2 2 0 0 0-2-2H5Zm15 3.5a1 1 0 1 0-2 0v1a1 1 0 1 0 2 0v-1Zm0 5a1 1 0 1 0-2 0v1a1 1 0 1 0 2 0v-1Zm0 5a1 1 0 1 0-2 0v1a1 1 0 1 0 2 0v-1Z"/></svg></span><span class="d">RaffleLabs</span></a>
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
            <div><h2>Legal</h2><ul>
                <li><a href="/privacy-policy/">Privacy Policy</a></li><li><a href="/terms-of-use/">Terms of Use</a></li><li><a href="/complaints-policy/">Complaints Policy</a></li><li><a href="/privacy-policy/#cookies">Cookie Settings</a></li>
            </ul></div>
        </div>
        <div class="foot-base">
            <span>© {{ now()->year }} RaffleLabs is a trading name of {{ $company['legal_name'] }}, registered in England &amp; Wales, company no. {{ $company['company_number'] }}. Registered office: {{ $company['address'] }}.</span>
            <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a>
        </div>
    </div>
</footer>
</body>
</html>
