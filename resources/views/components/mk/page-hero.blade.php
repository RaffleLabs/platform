@props(['eyebrow' => null, 'title', 'lead' => null])
<section class="page-hero">
    <div class="w">
        @if ($eyebrow)<span class="pill">{{ $eyebrow }}</span>@endif
        <h1 class="d">{{ $title }}</h1>
        @if ($lead)<p class="lead mu">{{ $lead }}</p>@endif
        {{ $slot }}
    </div>
</section>
