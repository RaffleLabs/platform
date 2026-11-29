@props(['title' => null, 'description' => null, 'active' => null])
@php
    $pageTitle = $title ? $title.' | '.$operator->name : $operator->name.' | '.$theme->get('tagline');
    $nav = [
        'home' => ['Home', url('/')],
        'competitions' => ['Competitions', url('/competitions')],
        'results' => ['Draws & results', url('/results')],
        'winners' => ['Winners', url('/winners')],
        'help' => ['How it works', url('/how-it-works')],
    ];
@endphp
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $description ?? $theme->get('tagline') }}">
    <meta name="theme-color" content="{{ $theme->get('background') }}">
    @if ($operator->status !== 'live' || $previewing)<meta name="robots" content="noindex, nofollow">@endif
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:site_name" content="{{ $operator->name }}">
    <meta property="og:type" content="website">
    <link rel="canonical" href="{{ $operator->url(request()->path() === '/' ? '' : request()->path()) }}">
    <link rel="icon" href="{{ $theme->logoUrl() ?? '/favicon.svg' }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ $theme->fontsUrl() }}">
    {{-- Entrance animations only run with JavaScript; if the script never loads, show everything after a moment. --}}
    <script>document.documentElement.classList.add('js');setTimeout(function(){if(window.sfReady)return;document.querySelectorAll('[data-in]').forEach(function(e){e.classList.add('in')})},2500)</script>
    @vite(['resources/css/storefront.css', 'resources/js/storefront.ts'])
    {{ $head ?? '' }}
</head>
<body>
<div class="sf" style="{{ $theme->cssVariables() }}" @if ($previewing) data-preview-from="{{ config('platform.app_host') }}" data-site-name="{{ $operator->name }}" @endif>
    <a href="#main" class="sr-only">Skip to content</a>
    @if ($previewing)
        <div class="announce" style="background:#111;color:#fff">Design preview</div>
    @elseif ($operator->status === 'onboarding')
        <div class="announce" style="background:#111;color:#fff">Preview: this site isn’t live yet.</div>
    @endif
    @if ($operator->payment_provider === 'test')
        <div class="announce" style="background:#f59e0b;color:#111">Test mode: payments are simulated and no money is taken.</div>
    @elseif ($theme->get('announcement'))
        <div class="announce">{{ $theme->get('announcement') }}</div>
    @endif

    <header class="sf-header">
        <div class="w">
            <button type="button" class="ghost icon-btn hide-lg" data-menu-toggle aria-controls="mobile-nav" aria-expanded="false" aria-label="Menu"><x-sf.icon name="menu" /></button>
            <a href="{{ url('/') }}" class="brand" aria-label="{{ $operator->name }} home">
                @if ($theme->logoUrl())
                    <img src="{{ $theme->logoUrl() }}" alt="{{ $operator->name }}">
                @else
                    <span class="brand-mark"><x-sf.icon name="ticket" :size="20" :stroke="1.8" /></span>
                    <span class="hf brand-name">{{ $operator->name }}</span>
                @endif
            </a>
            <nav class="seg sf-nav" aria-label="Main">
                @foreach ($nav as $key => [$label, $href])
                    <a href="{{ $href }}" @class(['on' => $active === $key]) @if ($active === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <div class="sf-actions">
                <a href="{{ url('/basket') }}" class="ghost icon-btn" style="position:relative" aria-label="Basket, {{ $basketCount }} {{ $basketCount === 1 ? 'item' : 'items' }}">
                    <x-sf.icon name="cart" :size="17" />
                    @if ($basketCount)<span class="badge-count">{{ $basketCount }}</span>@endif
                </a>
                @if ($customer)
                    <a href="{{ url('/account') }}" class="ghost"><x-sf.icon name="user" :size="16" /><span class="hide-sm">{{ $customer->first_name }}</span></a>
                @else
                    <a href="{{ url('/login') }}" class="ghost hide-sm">Sign in</a>
                    <a href="{{ url('/register') }}" class="btn btn-sm">Join</a>
                @endif
            </div>
        </div>
        <nav id="mobile-nav" class="mobile-nav hide-lg" hidden aria-label="Mobile">
            @foreach ($nav as $key => [$label, $href])
                <a href="{{ $href }}" @if ($active === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            @unless ($customer)<a href="{{ url('/login') }}">Sign in</a>@endunless
        </nav>
    </header>

    <main id="main">
        @if (session('status'))
            <div class="w" style="margin-top:20px"><div class="notice ok" role="status">{{ session('status') }}</div></div>
        @endif
        {{ $slot }}
    </main>

    <footer class="sf-footer">
        <div class="w">
            <div class="trust">
                <div><x-sf.icon name="shield" :size="20" :stroke="1.8" /><span><b>Draws verified by Verity</b><br><span class="mu">Check any result yourself</span></span></div>
                <div><x-sf.icon name="mail" :size="20" :stroke="1.8" /><span><b>Free postal entry</b><br><span class="mu">On every competition</span></span></div>
                <div><x-sf.icon name="lock" :size="20" :stroke="1.8" /><span><b>Secure payments</b><br><span class="mu">Card details never touch this site</span></span></div>
                <div><x-sf.icon name="user" :size="20" :stroke="1.8" /><span><b>18+ UK residents</b><br><span class="mu">Play responsibly</span></span></div>
            </div>
            <div class="footer-cols">
                <div class="stack" style="--gap:12px">
                    <a href="{{ url('/') }}" class="brand">
                    @if ($theme->logoUrl())
                        <img src="{{ $theme->logoUrl() }}" alt="{{ $operator->name }}">
                    @else
                        <span class="brand-mark"><x-sf.icon name="ticket" :size="18" :stroke="1.8" /></span><span class="hf brand-name">{{ $operator->name }}</span>
                    @endif
                </a>
                    <p class="mu" style="max-width:280px">{{ $theme->get('tagline') }}</p>
                    @if ($socials = array_filter((array) $theme->get('socials')))
                        <div class="row" style="--gap:8px">
                            @foreach ($socials as $network => $link)
                                <a href="{{ $link }}" class="ghost icon-btn" rel="noopener" target="_blank" aria-label="{{ ucfirst($network) }}"><x-sf.icon :name="$network" :size="15" /></a>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div><b>Play</b><ul><li><a class="mu" href="{{ url('/competitions') }}">All competitions</a></li><li><a class="mu" href="{{ url('/competitions?instant=1') }}">Instant wins</a></li><li><a class="mu" href="{{ url('/results') }}">Draws &amp; results</a></li><li><a class="mu" href="{{ url('/winners') }}">Winners</a></li></ul></div>
                <div><b>Help</b><ul><li><a class="mu" href="{{ url('/how-it-works') }}">How it works</a></li><li><a class="mu" href="{{ url('/postal-entry') }}">Free postal entry</a></li><li><a class="mu" href="{{ url('/faq') }}">FAQs</a></li>@if ($operator->contact_email)<li><a class="mu" href="mailto:{{ $operator->contact_email }}">Contact us</a></li>@endif</ul></div>
                <div><b>Legal</b><ul><li><a class="mu" href="{{ url('/terms') }}">Terms &amp; conditions</a></li><li><a class="mu" href="{{ url('/privacy') }}">Privacy policy</a></li><li><a class="mu" href="{{ url('/responsible-play') }}">Responsible play</a></li></ul></div>
            </div>
            <div class="footer-base mu">
                <span>© {{ now()->year }} {{ $operator->legal_name ?? $operator->name }}@if ($operator->company_number) · Company no. {{ $operator->company_number }}@endif @if ($operator->postal_address) · {{ preg_replace('/\s*\R\s*/', ', ', trim($operator->postal_address)) }}@endif</span>
                <span>Powered by <a href="https://rafflelabs.co.uk" style="color:var(--tx);font-weight:700">RaffleLabs</a></span>
            </div>
        </div>
    </footer>
</div>
</body>
</html>
