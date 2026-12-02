@php
    use App\Marketing\MarketingContent as MC;
    $terms = $content->glossary();
    $guides = $content->guides();
    $site = 'https://'.config('platform.marketing_host');
    $set = [
        '@type' => 'DefinedTermSet',
        '@id' => $site.'/glossary/#terms',
        'name' => 'Prize competition glossary',
        'description' => 'Plain-English definitions of the terms used in UK prize competitions, free draws and raffles.',
        'url' => $site.'/glossary/',
        'hasDefinedTerm' => collect($terms)->map(fn ($t, $slug) => [
            '@type' => 'DefinedTerm',
            'name' => $t['term'],
            'description' => $t['definition'],
            'url' => $site.'/glossary/#'.$slug,
            'inDefinedTermSet' => $site.'/glossary/#terms',
        ])->values()->all(),
    ];
    $letters = collect($terms)->groupBy(fn ($t) => mb_strtoupper(mb_substr($t['term'], 0, 1)), true);
@endphp
<x-mk.layout title="Prize Competition Glossary: Raffles, Draws and the Rules | RaffleLabs"
    description="Plain-English definitions for UK prize competitions: free draws, lotteries, free entry routes, skill questions, instant wins, the Voluntary Code and more."
    :path="$path" :schema="[$set]" :breadcrumbs="[['Glossary', '/glossary/']]">
    <x-mk.page-hero eyebrow="Glossary" title="Prize competition glossary"
        lead="The words used in UK prize competitions, free draws and raffles, in plain English. Each one links to the guide that explains it in full." />
    <section class="s" style="padding-top:28px">
        <div class="w" style="max-width:860px">
            <nav class="gloss-az" aria-label="Jump to a letter">@foreach ($letters as $letter => $_)<a href="#letter-{{ strtolower($letter) }}">{{ $letter }}</a>@endforeach</nav>
            <p class="mu" style="margin-top:18px">RaffleLabs builds pay-monthly websites for UK prize competition and raffle businesses. These definitions summarise the law and guidance in general terms and aren’t legal advice; the <a class="link" href="/guides/">guides</a> give the detail and their sources.</p>
            @foreach ($letters as $letter => $group)
                <h2 class="d gloss-letter" id="letter-{{ strtolower($letter) }}">{{ $letter }}</h2>
                <dl class="gloss-list">
                    @foreach ($group as $slug => $t)
                        <div id="{{ $slug }}">
                            <dt>{{ $t['term'] }}</dt>
                            <dd>{{ $t['definition'] }}@if (isset($guides[$t['guide']])) <a class="link" href="/guides/{{ $t['guide'] }}/">{{ $guides[$t['guide']]['h1'] }}</a>@endif</dd>
                        </div>
                    @endforeach
                </dl>
            @endforeach
        </div>
    </section>
    <x-mk.cta />
</x-mk.layout>
