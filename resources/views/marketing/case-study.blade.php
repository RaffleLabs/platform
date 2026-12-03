@php
    use App\Marketing\MarketingContent as MC;
    $cs = $content->caseStudy($slug);
    $site = 'https://'.config('platform.marketing_host');
    $host = $study['url'] ? preg_replace('~^https?://(www\.)?~', '', rtrim($study['url'], '/')) : null;
    $img = \App\Marketing\MarketingImages::get('portfolio/'.$slug);
    $keys = array_keys($content->get('portfolio'));
    $at = array_search($slug, $keys, true);
    $more = collect(range(1, 3))->map(fn ($i) => $keys[($at + $i) % count($keys)])->unique()->reject(fn ($k) => $k === $slug);
    $schema = $cs ? [[
        '@type' => 'Article',
        '@id' => $site.$path.'#article',
        'headline' => MC::plain($study['name'].': '.$cs['headline']),
        'description' => $cs['meta'],
        'image' => $img ? $site.'/images/m/portfolio/'.$slug.'-'.max($img['widths']).'.jpg' : null,
        'datePublished' => $cs['updated'] ?? null,
        'dateModified' => $cs['updated'] ?? null,
        'inLanguage' => 'en-GB',
        'author' => ['@id' => $site.'/#organization'],
        'publisher' => ['@id' => $site.'/#organization'],
        'mainEntityOfPage' => $site.$path,
        'about' => array_filter(['@type' => 'Organization', 'name' => $study['name'], 'url' => $study['url']]),
    ]] : [];
    $schema = array_map('array_filter', $schema);
@endphp
<x-mk.layout :title="$cs['title'] ?? $study['name'].': Competition Website Case Study'"
    :description="$cs['meta'] ?? $study['name'].': '.$study['summary'].(mb_strlen($study['summary']) < 90 ? ' A competition website built by RaffleLabs.' : '')"
    :path="$path" type="article" :schema="$schema" :breadcrumbs="[['Portfolio', '/portfolio/'], [$study['name'], $path]]">
    <x-mk.page-hero eyebrow="Case study" :title="$cs ? $study['name'].': '.$cs['headline'] : $study['name']" :lead="$study['summary']">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:18px">@foreach ($study['services'] as $s)<span class="pill">{{ $s }}</span>@endforeach</div>
        @if ($study['url'])<p style="margin-top:18px"><a class="link" href="{{ $study['url'] }}" rel="noopener" target="_blank">Visit {{ $study['name'] }} →</a></p>@endif
    </x-mk.page-hero>

    @if ($cs)
        <section class="s" style="padding-top:28px">
            <div class="w">
                <dl class="cs-meta cd pad">
                    <div><dt>Client</dt><dd>{{ $study['name'] }}</dd></div>
                    <div><dt>Prizes</dt><dd>{{ $cs['sector'] }}</dd></div>
                    <div><dt>Based in</dt><dd>{{ $cs['location'] }}</dd></div>
                    <div><dt>What we did</dt><dd>{{ $cs['build'] }}</dd></div>
                    <div><dt>Draws</dt><dd>{{ $cs['draws'] }}</dd></div>
                    @if ($host)<div><dt>Live site</dt><dd><a class="link" href="{{ $study['url'] }}" rel="noopener" target="_blank">{{ $host }}</a></dd></div>@endif
                </dl>
            </div>
        </section>
    @endif

    <section class="s" style="padding-top:28px"><div class="w"><x-mk.shot :slug="$slug" :name="$study['name']" /></div></section>

    @if ($cs)
        <section class="s">
            <div class="w cs-layout">
                <article class="prose">
                    @foreach ($cs['intro'] as $p)<p>{{ MC::inline($p) }}</p>@endforeach
                    <h2>The brief</h2>
                    @foreach ($cs['brief'] as $p)<p>{{ MC::inline($p) }}</p>@endforeach
                    @foreach ($cs['sections'] as [$heading, $paras, $bullets])
                        <h2>{{ $heading }}</h2>
                        @foreach ($paras as $p)<p>{{ MC::inline($p) }}</p>@endforeach
                        @if ($bullets)<ul>@foreach ($bullets as $b)<li>{{ MC::inline($b) }}</li>@endforeach</ul>@endif
                    @endforeach
                    <h2>The result</h2>
                    @foreach ($cs['result'] as $p)<p>{{ MC::inline($p) }}</p>@endforeach
                    <p>Want something like this? We build <a href="/custom-platforms/">custom competition platforms you own outright</a>, or you can launch on our <a href="/platform/">pay-monthly platform</a>. <a href="/book-a-demo/">Book a live demo</a> and we’ll show you both.</p>
                </article>
                <aside class="cs-side">
                    <div class="cd pad">
                        <h2 class="d" style="font-size:18px">At a glance</h2>
                        <ul class="stack-s mu" style="margin-top:10px">@foreach ($cs['features'] as $f)<li class="check">{{ $f }}</li>@endforeach</ul>
                    </div>
                    <div class="cd pad">
                        <h2 class="d" style="font-size:18px">Related reading</h2>
                        <ul class="stack-s" style="margin-top:10px">@foreach ($cs['read'] as [$label, $href])<li><a class="link" href="{{ $href }}">{{ $label }}</a></li>@endforeach</ul>
                    </div>
                    @if ($cs['sources'])
                        <div class="cd pad">
                            <h2 class="d" style="font-size:18px">Useful links</h2>
                            <ul class="stack-s" style="margin-top:10px">@foreach ($cs['sources'] as [$label, $href])<li><a class="link" href="{{ $href }}" rel="noopener" target="_blank">{{ $label }} ↗</a></li>@endforeach</ul>
                        </div>
                    @endif
                </aside>
            </div>
        </section>
    @elseif ($study['challenge'] || $study['built'] || $study['result'])
        <section class="s">
            <div class="w g3 cs-facts no-rail">
                @if ($study['challenge'])<div class="cd pad"><h2 class="d" style="font-size:20px">The challenge</h2><p class="mu" style="margin-top:8px">{{ $study['challenge'] }}</p></div>@endif
                @if ($study['built'])<div class="cd pad"><h2 class="d" style="font-size:20px">What we built</h2><ul class="stack-s mu" style="margin-top:8px">@foreach ($study['built'] as $b)<li class="check">{{ $b }}</li>@endforeach</ul></div>@endif
                @if ($study['result'])<div class="cd pad"><h2 class="d" style="font-size:20px">The result</h2><p class="mu" style="margin-top:8px">{{ $study['result'] }}</p></div>@endif
            </div>
        </section>
    @endif
    <x-mk.testimonials :only="[$slug]" :title="'What '.$study['name'].' says'" />
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">More of our work</h2></div>
            <div class="g3">
                @foreach ($more as $other)
                    @php($p = $content->get('portfolio')[$other])
                    <a href="/portfolio/{{ $other }}/" class="cd pad tile"><h3 style="margin-top:0">{{ $p['name'] }}</h3><p class="mu">{{ $p['summary'] }}</p><p class="link" style="margin-top:10px;font-size:14px">{{ $p['name'] }} case study →</p></a>
                @endforeach
            </div>
            <p style="text-align:center;margin-top:18px"><a class="link" href="/portfolio/">See all our work →</a></p>
        </div>
    </section>
    <x-mk.cta :title="'Want a site like '.$study['name'].'?'" />
</x-mk.layout>
