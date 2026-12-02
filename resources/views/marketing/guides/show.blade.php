@php
    use App\Marketing\MarketingContent as MC;
    $site = 'https://'.config('platform.marketing_host');
    $all = $content->guides();
    $date = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('j F Y');
    $article = [
        '@type' => 'Article',
        'headline' => $guide['h1'],
        'description' => $guide['description'],
        'datePublished' => $guide['published'],
        'dateModified' => $guide['updated'],
        'inLanguage' => 'en-GB',
        'mainEntityOfPage' => $site.$path,
        'author' => ['@id' => $site.'/#organization'],
        'publisher' => ['@id' => $site.'/#organization'],
        'abstract' => MC::plain($guide['answer']),
    ];
@endphp
<x-mk.layout :title="$guide['title']" :description="$guide['description']" :path="$path" type="article" :image="'/images/og/guides/'.$slug.'.png'"
    :breadcrumbs="[['Guides', '/guides/'], [$guide['h1'], $path]]" :schema="[$article, MC::faqSchema($guide['faqs'])]">
    <section class="page-hero">
        <div class="w narrow">
            <span class="pill">Guide</span>
            <h1 class="d">{{ $guide['h1'] }}</h1>
            <p class="su" style="margin-top:12px;font-size:14px">By the RaffleLabs team · {{ $guide['minutes'] }} min read · Updated <time datetime="{{ $guide['updated'] }}">{{ $date($guide['updated']) }}</time></p>
        </div>
    </section>
    <section class="s" style="padding-top:24px">
        <div class="w narrow">
            <div class="cd pad answer"><p class="su" style="font-size:12px;text-transform:uppercase;letter-spacing:.06em">The short answer</p><p style="margin-top:6px;font-size:17px">{{ MC::inline($guide['answer']) }}</p></div>
            <nav class="toc" aria-label="In this guide"><p class="su" style="font-size:13px">In this guide</p><ol>@foreach ($guide['sections'] as $i => $sec)<li><a href="#s{{ $i + 1 }}">{{ $sec['h'] }}</a></li>@endforeach<li><a href="#faq">Questions</a></li></ol></nav>
            <article class="prose guide">
                @foreach ($guide['sections'] as $i => $sec)
                    <h2 id="s{{ $i + 1 }}">{{ $sec['h'] }}</h2>
                    @foreach ($sec['p'] ?? [] as $para)<p>{{ MC::inline($para) }}</p>@endforeach
                    @if (! empty($sec['list']))<ul>@foreach ($sec['list'] as $li)<li>{{ MC::inline($li) }}</li>@endforeach</ul>@endif
                    @if (($sec['table'] ?? null) === 'fees')<div style="margin-top:16px"><x-mk.fee-table caption="Monthly platform fees by number of orders" /></div>@endif
                @endforeach
            </article>
        </div>
    </section>
    <x-mk.faq :faqs="$guide['faqs']" :open="0" title="Questions people ask" />
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Keep reading</h2></div>
            <div class="g3">
                @foreach ($guide['related'] as $slug)
                    <a href="/guides/{{ $slug }}/" class="cd pad tile"><h3 style="margin-top:0">{{ $all[$slug]['h1'] }}</h3><p class="mu">{{ $all[$slug]['description'] }}</p></a>
                @endforeach
                <a href="/migrate/" class="cd pad tile"><h3 style="margin-top:0">Moving to RaffleLabs</h3><p class="mu">Switch from RaffleX, CompEngine, WordPress, Nera Marketing or Zap, with your customers and domain moved for you.</p></a>
            </div>
        </div>
    </section>
    <x-mk.cta />
</x-mk.layout>
