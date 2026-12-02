@php($guides = $content->guides())
<x-mk.layout title="Guides for Prize Competition Businesses | RaffleLabs"
    description="Plain-English guides for UK prize competition businesses: starting up, the licence question, free entry, payments, Meta approval, costs, marketing and the Voluntary Code."
    :path="$path" :breadcrumbs="[['Guides', '/guides/']]"
    :schema="[['@type' => 'CollectionPage', 'name' => 'RaffleLabs guides', 'hasPart' => collect($guides)->map(fn ($g, $slug) => ['@type' => 'Article', 'headline' => $g['h1'], 'url' => 'https://'.config('platform.marketing_host').'/guides/'.$slug.'/'])->values()->all()]]">
    <x-mk.page-hero eyebrow="Guides" title="Guides for competition businesses"
        lead="Straight answers on starting, running and growing a UK prize competition website, from the team that builds them." />
    <section class="s" style="padding-top:32px">
        <div class="w">
            <div class="g2">
                @foreach ($guides as $slug => $g)
                    <a href="/guides/{{ $slug }}/" class="cd pad tile">
                        <p class="su" style="font-size:13px">{{ $g['minutes'] }} min read · Updated {{ \Illuminate\Support\Carbon::parse($g['updated'])->format('j F Y') }}</p>
                        <h2 class="d" style="font-size:22px;margin-top:8px">{{ $g['h1'] }}</h2>
                        <p class="mu" style="margin-top:6px">{{ $g['description'] }}</p>
                        <p class="link" style="margin-top:10px;font-size:14px">Read the guide →</p>
                    </a>
                @endforeach
                <a href="/compare/" class="cd pad tile">
                    <p class="su" style="font-size:13px">Comparison</p>
                    <h2 class="d" style="font-size:22px;margin-top:8px">Competition website platforms compared</h2>
                    <p class="mu" style="margin-top:6px">RaffleLabs, RaffleX, CompEngine, Nera Marketing, Zap and WordPress side by side.</p>
                    <p class="link" style="margin-top:10px;font-size:14px">See the comparison →</p>
                </a>
            </div>
        </div>
    </section>
    <x-mk.cta />
</x-mk.layout>
