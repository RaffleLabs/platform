@props(['slug', 'name'])
{{-- A site screenshot: from the image pipeline (resources/images/marketing/portfolio/{slug}.jpg) once supplied, otherwise the site's name. --}}
@if (\App\Marketing\MarketingImages::get("portfolio/{$slug}"))
    <div class="shot shot-img"><x-mk.img :name="'portfolio/'.$slug" :alt="'The '.$name.' homepage, built by RaffleLabs'" sizes="(min-width: 1140px) 1080px, 100vw" /></div>
@else
    <div class="shot">{{ $name }}</div>
@endif
