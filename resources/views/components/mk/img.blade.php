{{--
    A responsive image made by `php artisan marketing:images` (see App\Console\Commands\MakeMarketingImages).
    <x-mk.img name="portfolio/vaultnine" alt="The VaultNine homepage" sizes="(min-width: 1100px) 1040px, 100vw" />
    Add :priority="true" for the one image at the top of a page, so it loads first instead of lazily.
    Renders nothing if the image hasn't been made yet, so a page never shows a broken image.
--}}
@props(['name', 'alt', 'sizes' => '100vw', 'priority' => false, 'base' => '/images/m'])
@php
    $img = \App\Marketing\MarketingImages::get($name);
@endphp
@if ($img)
    @php
        $set = fn (string $ext) => collect($img['widths'])->map(fn ($w) => "{$base}/{$name}-{$w}.{$ext} {$w}w")->implode(', ');
        $fallback = collect($img['widths'])->first(fn ($w) => $w >= 960) ?? last($img['widths']);
        $height = (int) round($img['height'] * last($img['widths']) / $img['width']);
    @endphp
    <picture>
        @foreach (array_diff($img['formats'], ['jpg']) as $ext)
            <source type="image/{{ $ext }}" srcset="{{ $set($ext) }}" sizes="{{ $sizes }}">
        @endforeach
        <img src="{{ $base }}/{{ $name }}-{{ $fallback }}.jpg" srcset="{{ $set('jpg') }}" sizes="{{ $sizes }}" alt="{{ $alt }}"
            width="{{ last($img['widths']) }}" height="{{ $height }}"
            @if ($priority) fetchpriority="high" @else loading="lazy" @endif decoding="async" {{ $attributes }}>
    </picture>
@endif
