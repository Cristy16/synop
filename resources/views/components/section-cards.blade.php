{{--
    <x-section-cards :items="$items" :current="$current" :label="__('Finance sections')" />

    A module's sections as a row of icon cards (D-074): all visible at once, no
    sideways scrolling; the open one is filled with the companion colour.
    Each item: ['route' => 'finance.debts', 'label' => 'Debts', 'icon' => 'users', 'href' => url].
    The tiles keep data-test="tab-{route}" and aria-current, like the old pill tabs.
--}}
@props(['items', 'current', 'label'])

@php
    // Literal classes so Tailwind can see them. Each card is at most 8rem wide, so cards are
    // the same size in every module and on every page, whatever the page's width.
    $columns = match (count($items)) {
        2 => 'grid-cols-[repeat(2,minmax(0,8rem))]',
        3 => 'grid-cols-[repeat(3,minmax(0,8rem))]',
        4 => 'grid-cols-[repeat(4,minmax(0,8rem))]',
        default => 'grid-cols-[repeat(5,minmax(0,8rem))]',
    };
@endphp

<nav class="grid {{ $columns }} gap-2" aria-label="{{ $label }}" data-test="section-cards">
    @foreach ($items as $item)
        @php $on = $item['route'] === $current; @endphp
        <a
            href="{{ $item['href'] }}"
            wire:navigate
            @if ($on) aria-current="page" @endif
            {{-- Fixed height and one font weight, so every card is the same size whichever is open.
                 No tap highlight and no hover lift, so a tap doesn't flash. --}}
            @class([
                'flex h-16 min-w-0 flex-col items-center justify-center gap-1 rounded-2xl border-2 px-1 text-center transition-colors duration-150 [-webkit-tap-highlight-color:transparent] sm:h-20 sm:gap-1.5',
                'border-ink bg-companion text-ink dark:border-companion' => $on,
                'border-line bg-card text-muted active:bg-line/40 hover:text-zinc-800 dark:hover:text-white' => ! $on,
            ])
            title="{{ $item['label'] }}"
            data-test="tab-{{ $item['route'] }}"
        >
            <flux:icon :name="$item['icon']" variant="mini" class="shrink-0 sm:size-6" />
            <span class="block w-full truncate text-[11px] font-bold leading-tight sm:text-sm">{{ $item['label'] }}</span>
        </a>
    @endforeach
</nav>
