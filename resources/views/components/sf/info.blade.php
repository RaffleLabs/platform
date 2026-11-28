@props(['title', 'intro' => null])
<x-sf.layout :title="$title" active="help">
    <div class="w" style="max-width:820px">
        <div class="page-head stack" style="--gap:10px">
            <h1 class="hf page-title">{{ $title }}</h1>
            @if ($intro)<p class="mu" style="font-size:16px">{{ $intro }}</p>@endif
        </div>
        <article class="card panel prose">{{ $slot }}</article>
    </div>
</x-sf.layout>
