@props(['listing', 'size' => 'md'])
@php($a = $listing->art())
{{-- Generated prize poster for competitions without their own image. Decorative: the title is in the card text. --}}
<span class="art art-{{ $size }}" style="--a1:{{ $a['from'] }};--a2:{{ $a['glow'] }};--a3:{{ $a['to'] }}" aria-hidden="true">
    <span class="art-glow"></span>
    <span class="art-text">
        <span class="art-name">{{ \Illuminate\Support\Str::limit($a['name'], 34) }}</span>
        @if ($a['value'])<span class="art-value">{{ $a['value'] }}</span>@endif
    </span>
    <span class="art-shine"></span>
</span>
