{{--
    <x-empty-state :message="__('Nothing here yet.')" />

    The companion in a small paper circle over a short message (Phase 10).
    The circle keeps the ink companion visible on dark cards. It doesn't react
    to ticks; only the main companions do. Extra content goes in the slot.
--}}
@props(['message'])

<div {{ $attributes->class('flex flex-col items-center gap-2 px-4 pt-2 pb-6 text-center') }}>
    <span class="grid size-16 place-items-center rounded-full border-2 border-ink bg-paper dark:border-paper">
        <x-companion size="sm" :reacts="false" />
    </span>
    <p class="text-sm text-muted">{{ $message }}</p>
    {{ $slot }}
</div>
