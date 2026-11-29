<section class="w section">
    <div @class(['text-block', 'is-center' => $s['align'] === 'center']) data-in>
        @if ($s['eyebrow'])<span class="sh-eyebrow"><x-sf.icon name="star" :size="13" />{{ $s['eyebrow'] }}</span>@endif
        @if ($s['heading'])<h2 class="hf sh-title">{{ $s['heading'] }}</h2>@endif
        @if ($s['body'])<div class="prose text-body">{!! nl2br(e($s['body'])) !!}</div>@endif
        @if ($s['button_label'] && $s['button_link'])
            <a href="{{ $s['button_link'] }}" class="btn" @if (str_starts_with($s['button_link'], 'https://')) rel="noopener" @endif>{{ $s['button_label'] }} <x-sf.icon name="arrow" :size="15" /></a>
        @endif
    </div>
</section>
