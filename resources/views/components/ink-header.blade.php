{{--
    <x-ink-header> ... </x-ink-header>

    An ink-coloured band with a drippy bottom edge that wobbles slowly (Phase 10).
    The slot is the header content (date, greeting, ...). Classes passed in go on
    the band, so pages can change the padding.
--}}
<div class="ink-header relative">
    <div {{ $attributes->class(['bg-ink text-paper px-5 pt-5 pb-2']) }}>
        {{ $slot }}
    </div>
    <svg class="ink-drip" viewBox="0 0 290 34" preserveAspectRatio="none" aria-hidden="true" focusable="false">
        <path d="M0 0 H290 V8 Q284 8 280 16 Q276 26 270 16 Q265 8 244 10 Q230 12 226 22 Q222 32 216 22 Q211 11 186 10 H156 Q142 10 138 20 Q134 28 128 18 Q123 10 96 10 Q76 10 72 22 Q68 33 62 22 Q57 10 34 10 Q18 10 13 18 Q8 26 0 20 Z" />
    </svg>
</div>
