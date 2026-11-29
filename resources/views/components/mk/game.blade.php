@props(['id', 'ratio' => '16/10'])
{{-- A small looping preview of an instant-win mini game. Decorative only. --}}
<div class="game game-{{ $id }}" style="aspect-ratio:{{ $ratio }}" aria-hidden="true">
    @switch($id)
        @case('classic')
            <div class="g-board">@foreach (str_split('41207') as $i => $d)<span style="--i:{{ $i }}"><i>{!! implode('<br>', array_map(fn ($n) => ((int) $d + $n) % 10, range(0, 9))) !!}</i></span>@endforeach</div>
            @break
        @case('scratch')
            <div class="g-card"><b>£50</b><span class="g-foil"></span><span class="g-coin"></span></div>
            @break
        @case('slots')
            <div class="g-reels">@foreach ([0, 1, 2] as $r)<span style="--r:{{ $r }}"><i>🍒<br>⭐<br>💎<br>7<br>🍋<br>🍒</i></span>@endforeach</div>
            @break
        @case('bingo')
            <div class="g-bingo">@foreach ([7, 23, 41, 12, 'FREE', 58, 3, 36, 70] as $i => $n)<span style="--i:{{ $i }}" @class(['hit' => in_array($i, [0, 4, 8], true)])>{{ $n }}</span>@endforeach</div>
            @break
        @case('balloon-pop')
            <div class="g-balloons">@foreach (['#ff5fa2', '#b4f03c', '#60a5fa', '#fbbf24'] as $i => $c)<span style="--c:{{ $c }};--i:{{ $i }}"></span>@endforeach</div>
            @break
        @case('gems')
            <div class="g-gems">@foreach ([0, 1, 2] as $i)<span style="--i:{{ $i }}"></span>@endforeach</div>
            @break
        @case('plinko')
            <div class="g-plinko">@for ($r = 0; $r < 4; $r++)<div>@for ($c = 0; $c <= $r + 2; $c++)<i></i>@endfor</div>@endfor<b></b></div>
            @break
        @case('wheel')
            <div class="g-wheel"><span></span><em></em></div>
            @break
        @default
            <div class="g-card"><b>WIN</b></div>
    @endswitch
</div>
