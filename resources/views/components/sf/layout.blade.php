@props(['title' => null, 'description' => null, 'active' => null, 'stickyBar' => null])
@php
    $pageTitle = $title ? $title.' | '.$operator->name : $operator->name.' | '.$theme->get('tagline');
    $nav = $theme->menu();
    $tracking = (array) $theme->get('tracking');
    $ticker = $theme->tickerMessages();
    $logo = $theme->logoUrl();
@endphp
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $description ?? $theme->get('tagline') }}">
    <meta name="theme-color" content="{{ $theme->get('background') }}">
    @if ($operator->status !== 'live' || $previewing)<meta name="robots" content="noindex, nofollow">@endif
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:site_name" content="{{ $operator->name }}">
    <meta property="og:type" content="website">
    <link rel="canonical" href="{{ $operator->url(request()->path() === '/' ? '' : request()->path()) }}">
    <link rel="icon" href="{{ $logo ?? '/favicon.svg' }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/app-icon.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $operator->name }}">
    @if (\App\Storefront\Push::configured())<meta name="push-key" content="{{ config('services.webpush.public_key') }}">@endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ $theme->fontsUrl() }}">
    {{-- Entrance animations only run with JavaScript; if the script never loads, show everything after a moment. --}}
    <script>document.documentElement.classList.add('js');setTimeout(function(){if(window.sfReady)return;document.querySelectorAll('[data-in]').forEach(function(e){e.classList.add('in')})},2500)</script>
    @vite(['resources/css/storefront.css', 'resources/js/storefront.ts'])
    @stack('head')
    {{ $head ?? '' }}
</head>
<body>
<div class="sf" style="{{ $theme->cssVariables() }}" {!! $theme->dataAttributes() !!} @if ($theme->get('mobile_bar')) data-mobile-bar @endif
     @if ($previewing) data-preview-from="{{ config('platform.app_host') }}" data-preview-token="{{ $previewToken }}" data-site-name="{{ $operator->name }}" @endif>
    <a href="#main" class="sr-only">Skip to content</a>
    @if ($previewing)
        <div class="announce" role="region" aria-label="Site notice" style="background:#111;color:#fff">Design preview: only you can see this</div>
    @elseif ($operator->status === 'onboarding')
        <div class="announce" role="region" aria-label="Site notice" style="background:#111;color:#fff">Preview: this site isn’t live yet.</div>
    @endif
    @if ($operator->payment_provider === 'test')
        <div class="announce" role="region" aria-label="Site notice" style="background:#f59e0b;color:#111">Test mode: payments are simulated and no money is taken.</div>
    @endif

    @if ($ticker)
        <div @class(['ticker', 'is-scrolling' => $theme->get('ticker_scroll') && (count($ticker) > 1 || mb_strlen($ticker[0]) > 40)]) role="region" aria-label="Announcements">
            <div class="ticker-track">
                @foreach ($theme->get('ticker_scroll') ? [0, 1] : [0] as $copy)
                    <div class="ticker-set" @if ($copy) aria-hidden="true" @endif>
                        @foreach ($ticker as $msg)<span><x-sf.icon name="star" :size="12" />{{ $msg }}</span>@endforeach
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <header class="hd">
        <div class="w hd-row">
            <button type="button" class="hd-icon hide-lg" data-drawer-open aria-controls="drawer" aria-expanded="false" aria-label="Menu"><x-sf.icon name="menu" :size="20" /></button>
            <a href="{{ url('/') }}" class="brand" aria-label="{{ $operator->name }} home">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $operator->name }}">
                @else
                    <span class="brand-mark"><x-sf.icon name="ticket" :size="20" :stroke="1.8" /></span>
                    <span class="hf brand-name">{{ $operator->name }}</span>
                @endif
            </a>
            <nav class="hd-nav show-lg" aria-label="Main">
                @foreach ($nav as $item)
                    <a href="{{ $item['href'] }}" @class(['on' => $active === $item['key']]) @if ($active === $item['key']) aria-current="page" @endif @if ($item['external']) target="_blank" rel="noopener" @endif>{{ $item['label'] }}</a>
                @endforeach
            </nav>
            <div class="hd-actions">
                @if ($winsToday)
                    <a href="{{ url('/winners') }}" class="hd-pill show-lg"><span class="dot live"></span><b>{{ number_format($winsToday) }}</b> {{ $winsToday === 1 ? 'win' : 'wins' }} today</a>
                @endif
                @if ($customer)
                    <a href="{{ url('/account') }}" class="hd-ghost show-md"><x-sf.icon name="user" :size="16" />{{ $customer->first_name }}</a>
                @else
                    <a href="{{ url('/login') }}" class="hd-ghost show-md">Log in</a>
                    <a href="{{ url('/register') }}" class="btn btn-sm hd-join">Sign up <x-sf.icon name="star" :size="13" /></a>
                @endif
                <a href="{{ url('/basket') }}" class="hd-icon" aria-label="Basket, {{ $basketCount }} {{ $basketCount === 1 ? 'item' : 'items' }}">
                    <x-sf.icon name="cart" :size="18" />
                    @if ($basketCount)<span class="badge-count">{{ $basketCount }}</span>@endif
                </a>
            </div>
        </div>
        <div class="hd-progress" aria-hidden="true"><i data-scroll-progress></i></div>
    </header>

    <div class="drawer" id="drawer" hidden>
        <div class="drawer-scrim" data-drawer-close></div>
        <nav class="drawer-panel" aria-label="Menu">
            <div class="row between" style="margin-bottom:18px">
                <a href="{{ url('/') }}" class="brand">@if ($logo)<img src="{{ $logo }}" alt="{{ $operator->name }}">@else<span class="hf brand-name">{{ $operator->name }}</span>@endif</a>
                <button type="button" class="hd-icon" data-drawer-close aria-label="Close menu"><x-sf.icon name="x" :size="20" /></button>
            </div>
            <a href="{{ url('/') }}" @class(['on' => $active === 'home'])><x-sf.icon name="home" :size="18" />Home</a>
            @foreach ($nav as $item)
                <a href="{{ $item['href'] }}" @class(['on' => $active === $item['key']]) @if ($item['external']) target="_blank" rel="noopener" @endif><x-sf.icon :name="['competitions' => 'grid', 'spin' => 'wheel', 'results' => 'shield', 'winners' => 'trophy', 'help' => 'pointer', 'faq' => 'mail'][$item['key']] ?? 'star'" :size="18" />{{ $item['label'] }}</a>
            @endforeach
            <a href="{{ url('/postal-entry') }}"><x-sf.icon name="mail" :size="18" />Free postal entry</a>
            <div class="drawer-foot">
                @if ($customer)
                    <a href="{{ url('/account') }}" class="btn btn-block">My account</a>
                @else
                    <a href="{{ url('/register') }}" class="btn btn-block">Sign up free</a>
                    <a href="{{ url('/login') }}" class="ghost btn-block" style="margin-top:8px">Log in</a>
                @endif
            </div>
        </nav>
    </div>

    <main id="main">
        @if (session('error'))
            <div class="w" style="margin-top:20px"><div class="notice bad" role="alert">{{ session('error') }}</div></div>
        @endif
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
                        @if ($logo)
                            <img src="{{ $logo }}" alt="{{ $operator->name }}">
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
                <div><b>Play</b><ul><li><a class="mu" href="{{ url('/competitions') }}">All competitions</a></li><li><a class="mu" href="{{ url('/competitions?instant=1') }}">Instant wins</a></li><li><a class="mu" href="{{ url('/results') }}">Draws &amp; results</a></li><li><a class="mu" href="{{ url('/winners') }}">Winners</a></li>@if (\App\Models\Tenant\MembershipPlan::where('is_active', true)->exists())<li><a class="mu" href="{{ url('/members') }}">Members’ club</a></li>@endif</ul></div>
                <div><b>Help</b><ul><li><a class="mu" href="{{ url('/how-it-works') }}">How it works</a></li><li><a class="mu" href="{{ url('/postal-entry') }}">Free postal entry</a></li><li><a class="mu" href="{{ url('/faq') }}">FAQs</a></li>@if ($operator->contact_email)<li><a class="mu" href="mailto:{{ $operator->contact_email }}">Contact us</a></li>@endif</ul></div>
                <div><b>Legal</b><ul><li><a class="mu" href="{{ url('/terms') }}">Terms &amp; conditions</a></li><li><a class="mu" href="{{ url('/privacy') }}">Privacy policy</a></li><li><a class="mu" href="{{ url('/responsible-play') }}">Responsible play</a></li><li><a class="mu" href="{{ url('/player-protection') }}">Our commitments</a></li><li><a class="mu" href="{{ url('/complaints') }}">Complaints</a></li>@if ($tracking)<li><button type="button" class="mu link-btn" data-consent-open>Cookie settings</button></li>@endif</ul></div>
            </div>
            <div class="footer-base mu">
                <span>© {{ now()->year }} {{ $operator->legal_name ?? $operator->name }}@if ($operator->company_number) · Company no. {{ $operator->company_number }}@endif @if ($operator->postal_address) · {{ preg_replace('/\s*\R\s*/', ', ', trim($operator->postal_address)) }}@endif</span>
                <span>Powered by <a href="https://rafflelabs.co.uk" style="color:var(--tx);font-weight:700">RaffleLabs</a></span>
            </div>
        </div>
    </footer>

    {{ $stickyBar ?? '' }}

    @if ($tracking && ! $previewing)
        <script type="application/json" id="sf-tracking">@json($tracking)</script>
        <div class="consent" data-consent hidden role="dialog" aria-label="Cookies" aria-live="polite">
            <p><b>Cookies.</b> We’d like to use cookies to measure our ads and how the site is used. <a class="link" href="{{ url('/privacy') }}">Privacy policy</a></p>
            <div class="row" style="--gap:8px">
                <button type="button" class="ghost btn-sm" data-consent-choice="no">Reject</button>
                <button type="button" class="btn btn-sm" data-consent-choice="yes">Accept</button>
            </div>
        </div>
    @endif

    @if ($theme->get('activity_toasts') && ! $previewing)
        <div class="toasts" data-activity="{{ url('/activity') }}" role="region" aria-live="polite" aria-label="Recent activity"></div>
    @endif

    @if ($theme->get('mobile_bar'))
        <nav class="tabbar hide-lg" aria-label="Quick links">
            <a href="{{ url('/') }}" @class(['on' => $active === 'home'])><x-sf.icon name="home" :size="20" /><span>Home</span></a>
            <a href="{{ url('/competitions') }}" @class(['on' => $active === 'competitions'])><x-sf.icon name="grid" :size="20" /><span>Comps</span></a>
            <a href="{{ url('/winners') }}" @class(['on' => in_array($active, ['winners', 'results'], true)])><x-sf.icon name="trophy" :size="20" /><span>Winners</span></a>
            <a href="{{ url('/basket') }}" @class(['on' => $active === 'basket'])><span class="tabbar-ic"><x-sf.icon name="cart" :size="20" />@if ($basketCount)<span class="badge-count">{{ $basketCount }}</span>@endif</span><span>Basket</span></a>
            <a href="{{ url($customer ? '/account' : '/login') }}" @class(['on' => $active === 'account'])><x-sf.icon name="user" :size="20" /><span>{{ $customer ? 'Account' : 'Log in' }}</span></a>
        </nav>
    @endif
</div>
</body>
</html>
