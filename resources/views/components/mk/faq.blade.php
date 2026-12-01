@props(['faqs', 'title' => 'Frequently asked questions', 'open' => 1])
<section class="s" id="faq">
    <div class="w narrow">
        <div class="sh"><span class="pill">FAQ</span><h2 class="d">{{ $title }}</h2></div>
        <div class="faq"><div class="stack">
            @foreach ($faqs as $i => [$q, $a])
                <details class="cd" @if ($i === $open) open @endif>
                    <summary><h3>{{ \App\Marketing\MarketingContent::plain($q) }}</h3></summary>
                    <p>{{ \App\Marketing\MarketingContent::inline($a) }}</p>
                </details>
            @endforeach
        </div></div>
    </div>
</section>
