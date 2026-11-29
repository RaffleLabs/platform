@props(['slug', 'name'])
@php($img = file_exists(public_path("images/portfolio/{$slug}.jpg")) ? "/images/portfolio/{$slug}.jpg" : null)
<div class="shot">@if ($img)<img src="{{ $img }}" alt="The {{ $name }} homepage, built by RaffleLabs" loading="lazy">@else{{ $name }}@endif</div>
