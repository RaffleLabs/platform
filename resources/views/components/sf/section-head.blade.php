@props(['eyebrow' => '', 'heading' => '', 'center' => false])
@php($words = preg_split('/\s+/', trim($heading)))
<div @class(['sh', 'is-center' => $center]) data-in>
    <div>
        @if ($eyebrow)<span class="sh-eyebrow"><x-sf.icon name="star" :size="13" />{{ $eyebrow }}</span>@endif
        @if ($heading)
            <h2 class="hf sh-title">@if (count($words) > 1){{ implode(' ', array_slice($words, 0, -1)) }} <span class="bc">{{ end($words) }}</span>@else{{ $heading }}@endif</h2>
        @endif
    </div>
    {{ $slot }}
</div>
