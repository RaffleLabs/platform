@if ($s['image'])
<section class="w section">
    @php($src = \Illuminate\Support\Facades\Storage::disk(config('platform.media_disk'))->url($s['image']))
    @if ($s['link'])
        <a href="{{ $s['link'] }}" class="banner" data-in @if (str_starts_with($s['link'], 'https://')) rel="noopener" @endif><img src="{{ $src }}" alt="{{ $s['alt'] }}" loading="lazy"></a>
    @else
        <div class="banner" data-in><img src="{{ $src }}" alt="{{ $s['alt'] }}" loading="lazy"></div>
    @endif
</section>
@endif
