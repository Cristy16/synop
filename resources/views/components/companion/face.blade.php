{{--
    Eyes + mouth for every mood. All four are drawn; CSS shows only the one
    matching data-mood on the <x-companion> wrapper, so a reaction is just an
    attribute change.
    - $eyes: list of [x, y] eye centres; $r: eye radius
    - $mouth: [x, y]; $mouthFill: 'p' (paper) or 'k' (ink); $w: mouth width scale
--}}
@php
    $mouthFill ??= 'p';
    $w ??= 1;
    $n = fn (float|int $v): float => round($v, 2);
    $stroke = $mouthFill === 'k' ? 'c-ks' : 'c-ps';
    [$mx, $my] = $mouth;
@endphp

<g class="c-face c-face-idle">
    @foreach ($eyes as [$x, $y])
        <g class="c-eye">
            <circle class="c-p" cx="{{ $x }}" cy="{{ $y }}" r="{{ $r }}" />
            <circle class="c-k" cx="{{ $n($x + $r * 0.18) }}" cy="{{ $n($y + $r * 0.12) }}" r="{{ $n($r * 0.56) }}" />
            <circle class="c-p" cx="{{ $n($x + $r * 0.02) }}" cy="{{ $n($y - $r * 0.2) }}" r="{{ $n($r * 0.2) }}" />
        </g>
    @endforeach
    <path class="{{ $stroke }} c-ln c-thin" d="M{{ $n($mx - 6 * $w) }} {{ $my }} Q{{ $n($mx - 3 * $w) }} {{ $my + 4 }} {{ $mx }} {{ $my }} Q{{ $n($mx + 3 * $w) }} {{ $my + 4 }} {{ $n($mx + 6 * $w) }} {{ $my }}" />
</g>

<g class="c-face c-face-happy">
    @foreach ($eyes as [$x, $y])
        <path class="c-ps c-ln" d="M{{ $x - $r }} {{ $y + 3 }} Q{{ $x }} {{ $y - $r }} {{ $x + $r }} {{ $y + 3 }}" />
    @endforeach
    <path class="c-{{ $mouthFill }}" d="M{{ $n($mx - 8 * $w) }} {{ $my - 1 }} Q{{ $mx }} {{ $my + 12 }} {{ $n($mx + 8 * $w) }} {{ $my - 1 }} Z" />
</g>

<g class="c-face c-face-cheer">
    @foreach ($eyes as [$x, $y])
        <path class="c-ps c-ln" d="M{{ $x - $r }} {{ $y + 3 }} Q{{ $x }} {{ $y - $r }} {{ $x + $r }} {{ $y + 3 }}" />
    @endforeach
    <path class="c-{{ $mouthFill }}" d="M{{ $n($mx - 10 * $w) }} {{ $my - 2 }} Q{{ $mx }} {{ $my + 16 }} {{ $n($mx + 10 * $w) }} {{ $my - 2 }} Z" />
    <ellipse class="c-a" cx="{{ $mx }}" cy="{{ $my + 7 }}" rx="{{ $n(4 * $w) }}" ry="2.6" />
</g>

<g class="c-face c-face-sleepy">
    @foreach ($eyes as [$x, $y])
        <path class="c-ps c-ln" d="M{{ $x - $r }} {{ $y }} Q{{ $x }} {{ $n($y + $r * 0.7) }} {{ $x + $r }} {{ $y }}" />
    @endforeach
    <ellipse class="c-{{ $mouthFill }}" cx="{{ $mx }}" cy="{{ $my + 2 }}" rx="3" ry="2.6" />
</g>
