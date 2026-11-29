@props(['title', 'updated', 'path', 'description'])
<x-mk.layout :title="$title.' | RaffleLabs'" :description="$description" :path="$path" :breadcrumbs="[[$title, $path]]">
    <x-mk.page-hero :title="$title" :lead="'Last updated '.$updated" />
    <section class="s" style="padding-top:28px"><div class="w"><article class="prose">{{ $slot }}</article></div></section>
</x-mk.layout>
