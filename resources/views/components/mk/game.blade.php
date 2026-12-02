@props(['id', 'name' => ''])
{{--
    A looping clip of an instant-win game, recorded from the game's own preview mode (a sample win, then a no-win).
    It shows the still until it scrolls into view, then plays muted like a GIF (marketing.ts); people who prefer
    reduced motion keep the still.
--}}
<div class="game-clip">
    <video data-clip muted loop playsinline preload="none" width="640" height="400" poster="/images/games/{{ $id }}.webp"
        aria-label="{{ $name ? $name.': a sample game, played through' : 'A sample game, played through' }}">
        <source src="/images/games/{{ $id }}.mp4" type="video/mp4">
    </video>
</div>
