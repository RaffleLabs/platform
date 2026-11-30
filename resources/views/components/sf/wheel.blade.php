@props(['prizes', 'size' => 'full'])
@php
    // A prize wheel drawn in SVG: one segment per prize, in the operator's colours. Segment 0 starts at the top.
    $n = max(2, count($prizes));
    $step = 360 / $n;
    $pt = fn (float $deg, float $r) => [round(100 + $r * sin(deg2rad($deg)), 3), round(100 - $r * cos(deg2rad($deg)), 3)];
@endphp
<svg viewBox="0 0 200 200" class="wheel wheel-{{ $size }}" role="img" aria-label="Prize wheel">
    <g class="wheel-spin" data-wheel-rotor>
        @foreach ($prizes as $i => $p)
            @php([$x1, $y1] = $pt($i * $step - $step / 2, 96))
            @php([$x2, $y2] = $pt($i * $step + $step / 2, 96))
            @php([$tx, $ty] = $pt($i * $step, 62))
            <path d="M100 100 L{{ $x1 }} {{ $y1 }} A96 96 0 0 1 {{ $x2 }} {{ $y2 }} Z" class="wheel-seg {{ $i % 2 ? 'is-b' : 'is-a' }} @if ($p['credit_pence'] >= 100) is-big @endif" />
            @if ($size !== 'mini')
                <text x="{{ $tx }}" y="{{ $ty }}" class="wheel-label" transform="rotate({{ $i * $step }} {{ $tx }} {{ $ty }})" text-anchor="middle" dominant-baseline="middle">{{ $p['label'] }}</text>
            @endif
        @endforeach
        @for ($i = 0; $i < $n; $i++)
            @php([$bx, $by] = $pt($i * $step - $step / 2, 92))
            <circle cx="{{ $bx }}" cy="{{ $by }}" r="2.4" class="wheel-bulb" />
        @endfor
    </g>
    <circle cx="100" cy="100" r="96" class="wheel-rim" />
    <circle cx="100" cy="100" r="15" class="wheel-hub" />
    <path d="M90 0 L110 0 L100 20 Z" class="wheel-pointer" />
</svg>
