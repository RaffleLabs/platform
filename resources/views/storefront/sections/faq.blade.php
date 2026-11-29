<section class="w section faq-sec">
    <x-sf.section-head :eyebrow="$s['eyebrow']" :heading="$s['heading']" center />
    <div class="faq" data-in>
        @foreach ($s['items'] as $item)
            <details>
                <summary>{{ $item['q'] }}<span class="faq-ic"><x-sf.icon name="plus" :size="16" /></span></summary>
                <div class="faq-a">{!! nl2br(e($item['a'])) !!}</div>
            </details>
        @endforeach
    </div>
</section>
