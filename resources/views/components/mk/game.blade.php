@props(['id', 'name' => ''])
{{--
    A looping clip of an instant-win game, recorded in the game studio (/games/): three sample tickets played
    through on auto-play, from the first reveal to the summary, with the game centred in a square frame.
    It shows the still until it scrolls into view, then plays muted like a GIF (marketing.ts); people who prefer
    reduced motion keep the still.
--}}
<div class="game-clip">
    <video data-clip muted loop playsinline preload="none" width="480" height="480" poster="/images/games/{{ $id }}.webp"
        aria-label="{{ $name ? $name.': a sample game, played through' : 'A sample game, played through' }}">
        <source src="/images/games/{{ $id }}.mp4" type="video/mp4">
    </video>
</div>
