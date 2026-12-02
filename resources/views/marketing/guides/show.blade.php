@php
    use App\Marketing\MarketingContent as MC;
    $site = 'https://'.config('platform.marketing_host');
    $all = $content->guides();
    $author = $content->author($guide['author']);
    $gl = new \App\Marketing\GlossaryLinker($content->glossary(), array_keys(array_filter($content->glossary(), fn ($t) => $t['guide'] === $slug)));
    $date = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('j F Y');
    $article = array_filter([
        '@type' => 'Article',
        'headline' => $guide['h1'],
        'description' => $guide['description'],
        'datePublished' => $guide['published'],
        'dateModified' => $guide['updated'],
        'inLanguage' => 'en-GB',
        'mainEntityOfPage' => $site.$path,
        'image' => $site.'/images/og/guides/'.$slug.'.png',
        'author' => $author ? array_filter(['@type' => 'Person', 'name' => $author['name'], 'description' => $author['bio'], 'jobTitle' => $author['role'], 'worksFor' => ['@id' => $site.'/#organization'], 'sameAs' => $author['profiles'] ?: null]) : ['@id' => $site.'/#organization'],
        'publisher' => ['@id' => $site.'/#organization'],
        'abstract' => MC::plain($guide['answer']),
        'citation' => $guide['sources'] ? array_map(fn ($s) => ['@type' => 'CreativeWork', 'name' => $s[0], 'url' => $s[1]], $guide['sources']) : null,
        'wordCount' => $guide['words'],
    ]);
@endphp
<x-mk.layout :title="$guide['title']" :description="$guide['description']" :path="$path" type="article" :image="'/images/og/guides/'.$slug.'.png'"
    :breadcrumbs="[['Guides', '/guides/'], [$guide['h1'], $path]]" :schema="[$article, MC::faqSchema($guide['faqs'])]">
    <section class="page-hero">
        <div class="w narrow">
            <span class="pill">Guide</span>
            <h1 class="d">{{ $guide['h1'] }}</h1>
            <p class="su byline">
                @if ($author)By <strong>{{ $author['name'] }}</strong>, {{ $author['role'] }} · @else By the RaffleLabs team · @endif
                {{ $guide['minutes'] }} min read · Updated <time datetime="{{ $guide['updated'] }}">{{ $date($guide['updated']) }}</time>
            </p>
        </div>
    </section>
    <section class="s" style="padding-top:24px">
        <div class="w narrow">
            <div class="cd pad answer"><p class="su" style="font-size:12px;text-transform:uppercase;letter-spacing:.06em">The short answer</p><p style="margin-top:6px;font-size:17px">{{ MC::inline($guide['answer']) }}</p></div>
            @if ($guide['legal'])
                <aside class="notice" role="note"><strong>Not legal advice.</strong> This guide explains the rules in general terms, from the official sources listed at the end. The law and guidance change, and how they apply depends on how you run your competitions, so take advice from a solicitor who knows gambling law before you launch.</aside>
            @endif
            <nav class="toc" aria-label="In this guide"><p class="su" style="font-size:13px">In this guide</p><ol>@foreach ($guide['sections'] as $sec)<li><a href="#{{ $sec['id'] }}">{{ $sec['h'] }}</a></li>@endforeach @if ($guide['faqs'])<li><a href="#faq">Questions</a></li>@endif @if ($guide['sources'])<li><a href="#sources">Sources</a></li>@endif</ol></nav>
            <article class="prose guide">
                @foreach ($guide['sections'] as $sec)
                    <h2 id="{{ $sec['id'] }}">{{ $sec['h'] }}</h2>
                    @foreach ($sec['p'] ?? [] as $para)<p>{{ $gl->link(MC::inline($para)) }}</p>@endforeach
                    @if (! empty($sec['steps']))
                        <ol class="steps">@foreach ($sec['steps'] as [$st, $sd])<li><strong>{{ $st }}</strong> {{ $gl->link(MC::inline($sd)) }}</li>@endforeach</ol>
                    @endif
                    @if (! empty($sec['list']))<ul>@foreach ($sec['list'] as $li)<li>{{ $gl->link(MC::inline($li)) }}</li>@endforeach</ul>@endif
                    @if (($sec['table'] ?? null) === 'fees')
                        <div style="margin-top:16px"><x-mk.fee-table caption="Monthly platform fees by number of orders" /></div>
                    @elseif (is_array($sec['table'] ?? null))
                        <div class="tbl-wrap"><table class="tbl">
                            <caption class="tbl-cap">{{ $sec['table']['caption'] }}</caption>
                            <thead><tr>@foreach ($sec['table']['head'] as $th)<th scope="col">{{ $th }}</th>@endforeach</tr></thead>
                            <tbody>@foreach ($sec['table']['rows'] as $row)<tr>@foreach ($row as $i => $cell)@if ($i === 0)<th scope="row">{{ MC::inline($cell) }}</th>@else<td>{{ MC::inline($cell) }}</td>@endif @endforeach</tr>@endforeach</tbody>
                        </table></div>
                    @endif
                    @if (! empty($sec['image']))
                        <figure class="guide-fig">
                            @if (! empty($sec['image']['name']))
                                <x-mk.img :name="$sec['image']['name']" :alt="$sec['image']['alt']" sizes="(min-width: 800px) 720px, 100vw" />
                            @else
                                <img src="{{ $sec['image']['src'] }}" alt="{{ $sec['image']['alt'] }}" width="{{ $sec['image']['width'] }}" height="{{ $sec['image']['height'] }}" loading="lazy" decoding="async">
                            @endif
                            @if (! empty($sec['image']['caption']))<figcaption>{{ $sec['image']['caption'] }}</figcaption>@endif
                        </figure>
                    @endif
                    @foreach ($sec['after'] ?? [] as $para)<p>{{ $gl->link(MC::inline($para)) }}</p>@endforeach
                    @if (! empty($sec['more']['url']))<p class="more"><strong>Full guide:</strong> <a href="{{ $sec['more']['url'] }}">{{ $sec['more']['title'] }}</a></p>@endif
                @endforeach
            </article>
            @if ($author)
                <aside class="author-box cd pad">
                    <div class="bk-host" aria-hidden="true">{{ mb_substr($author['name'], 0, 1) }}</div>
                    <div><p><strong>{{ $author['name'] }}</strong>, {{ $author['role'] }}</p><p class="mu" style="font-size:14px;margin-top:4px">{{ $author['bio'] }}</p></div>
                </aside>
            @endif
        </div>
    </section>
    @if ($guide['faqs'])<x-mk.faq :faqs="$guide['faqs']" :open="0" title="Questions people ask" />@endif
    @if ($guide['sources'])
        <section class="s" id="sources" style="scroll-margin-top:90px">
            <div class="w narrow">
                <h2 class="d" style="font-size:22px">Sources</h2>
                <ol class="sources mu">
                    @foreach ($guide['sources'] as [$name, $url, $publisher])
                        <li><a class="link" href="{{ $url }}" rel="noopener" target="_blank">{{ $name }}</a> · {{ $publisher }}</li>
                    @endforeach
                </ol>
                <p class="su" style="font-size:13px;margin-top:10px">Checked {{ $date($guide['updated']) }}.</p>
            </div>
        </section>
    @endif
    <section class="s">
        <div class="w">
            <div class="sh"><h2 class="d">Keep reading</h2></div>
            <div class="g3">
                @foreach ($guide['related'] as $rel)
                    <a href="/guides/{{ $rel }}/" class="cd pad tile"><h3 style="margin-top:0">{{ $all[$rel]['h1'] }}</h3><p class="mu">{{ $all[$rel]['description'] }}</p></a>
                @endforeach
            </div>
        </div>
    </section>
    <x-mk.cta :title="$guide['cta'][0] ?? 'Ready to talk about your competition site?'" :text="$guide['cta'][1] ?? 'Book a free 30-minute live demo. We’ll show you the platform and answer your questions.'" />
</x-mk.layout>
