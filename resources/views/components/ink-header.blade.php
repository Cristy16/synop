{{--
    <x-ink-header> ... </x-ink-header>

    An ink-coloured band with a drippy bottom edge that wobbles slowly (Phase 10).
    The slot is the header content (date, greeting, ...). Classes passed in go on
    the band; pass your own padding classes to replace the default padding.
    The optional "aside" slot sits over the drip at the end (e.g. the companion).
--}}
<div class="ink-header relative">
    <div {{ $attributes->class(['bg-ink text-paper', 'px-5 pt-5 pb-2' => ! $attributes->has('class')]) }}>
        {{ $slot }}
    </div>
    <x-ink-drip />

    @isset($aside)
        <div {{ $aside->attributes->class(['absolute', 'end-5 bottom-0' => ! $aside->attributes->has('class')]) }}>{{ $aside }}</div>
    @endisset
</div>
