<x-mk.layout title="Prize Competition Website Portfolio | RaffleLabs"
    description="Competition websites RaffleLabs has launched for UK operators, from first-time founders to sites moving from another developer."
    :path="$path" :breadcrumbs="[['Portfolio', '/portfolio/']]">
    <x-mk.page-hero eyebrow="Portfolio" title="Competition sites we’ve launched" lead="Prize competition websites and custom platforms we’ve designed, built and launched, and still look after. Every client owns their site." />
    <section class="s" style="padding-top:28px;padding-bottom:0"><div class="w"><p class="mu">Want one of your own? See <a class="link" href="/custom-platforms/">custom platforms you own</a>, or start on our <a class="link" href="/platform/">pay-monthly platform</a>.</p></div></section>
    <section class="s" style="padding-top:40px">
        <div class="w g3 no-rail">
            @foreach ($content->get('portfolio') as $slug => $p)
                <a href="/portfolio/{{ $slug }}/" class="cd tile" style="overflow:hidden">
                    <x-mk.shot :slug="$slug" :name="$p['name']" />
                    <div class="pad"><h2 class="d" style="font-size:20px;font-weight:700">{{ $p['name'] }}</h2><p class="mu" style="margin-top:6px">{{ $p['summary'] }}</p>
                        <p class="link" style="margin-top:12px;font-size:14px">{{ $p['name'] }} case study →</p></div>
                </a>
            @endforeach
        </div>
    </section>
    <x-mk.testimonials lead="Every client, in their own words." />
    <x-mk.cta title="Want a competition site like these?" />
</x-mk.layout>
