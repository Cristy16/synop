{{-- Mood extras outside the body: sparkles (happy, cheer) and z's (sleepy). Shown by data-mood. --}}
@php
    $star = function (int $x, int $y, int $r): string {
        $a = round($r * 0.2, 2);

        return "M{$x} ".($y - $r)." Q".($x + $a).' '.($y - $a).' '.($x + $r)." {$y} Q".($x + $a).' '.($y + $a)." {$x} ".($y + $r)
            .' Q'.($x - $a).' '.($y + $a).' '.($x - $r)." {$y} Q".($x - $a).' '.($y - $a)." {$x} ".($y - $r).' Z';
    };
@endphp

<g class="c-extra c-extra-happy">
    <path class="c-a c-spark" d="{{ $star(106, 22, 7) }}" />
</g>

<g class="c-extra c-extra-cheer">
    <path class="c-a c-spark" d="{{ $star(12, 22, 8) }}" />
    <path class="c-a c-spark c-spark-2" d="{{ $star(108, 34, 7) }}" />
    <path class="c-a c-spark c-spark-3" d="{{ $star(100, 6, 5) }}" />
</g>

<g class="c-extra c-extra-sleepy">
    <text class="c-zz" x="98" y="26">z</text>
    <text class="c-zz c-zz-2" x="108" y="14">z</text>
</g>
