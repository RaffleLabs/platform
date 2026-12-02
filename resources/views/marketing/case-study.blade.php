<x-mk.layout :title="$study['name'].': Competition Website Case Study'"
    :description="$study['name'].': '.$study['summary'].(mb_strlen($study['summary']) < 90 ? ' A competition website built by RaffleLabs.' : '')" :path="$path" :breadcrumbs="[['Portfolio', '/portfolio/'], [$study['name'], $path]]">
    <x-mk.page-hero eyebrow="Case study" :title="$study['name']" :lead="$study['summary']">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:18px">@foreach ($study['services'] as $s)<span class="pill">{{ $s }}</span>@endforeach</div>
        @if ($study['url'])<p style="margin-top:18px"><a class="link" href="{{ $study['url'] }}" rel="noopener" target="_blank">Visit {{ $study['name'] }} →</a></p>@endif
    </x-mk.page-hero>
    <section class="s" style="padding-top:36px"><div class="w"><x-mk.shot :slug="$slug" :name="$study['name']" /></div></section>
    @if ($study['challenge'] || $study['built'] || $study['result'])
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
                @foreach (collect($content->get('portfolio'))->except($slug)->take(3) as $other => $p)
                    <a href="/portfolio/{{ $other }}/" class="cd pad tile"><h3 style="margin-top:0">{{ $p['name'] }}</h3><p class="mu">{{ $p['summary'] }}</p><p class="link" style="margin-top:10px;font-size:14px">{{ $p['name'] }} case study →</p></a>
                @endforeach
            </div>
            <p style="text-align:center;margin-top:18px"><a class="link" href="/portfolio/">See all our work →</a></p>
        </div>
    </section>
    <x-mk.cta :title="'Want a site like '.$study['name'].'?'" />
</x-mk.layout>
