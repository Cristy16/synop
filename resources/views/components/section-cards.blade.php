{{--
    <x-section-cards :items="$items" :current="$current" :label="__('Finance sections')" />

    A module's sections as a row of icon cards (D-074): all visible at once, no
    sideways scrolling; the open one is filled with the companion colour.
    Each item: ['route' => 'finance.debts', 'label' => 'Debts', 'icon' => 'users', 'href' => url].
    The tiles keep data-test="tab-{route}" and aria-current, like the old pill tabs.
--}}
@props(['items', 'current', 'label'])

@php
    // Literal classes so Tailwind can see them.
    $columns = match (count($items)) {
        2 => 'grid-cols-2',
        3 => 'grid-cols-3',
        4 => 'grid-cols-4',
        default => 'grid-cols-5',
    };
@endphp

<nav class="grid {{ $columns }} gap-2" aria-label="{{ $label }}" data-test="section-cards">
    @foreach ($items as $item)
        @php $on = $item['route'] === $current; @endphp
        <a
            href="{{ $item['href'] }}"
            wire:navigate
            @if ($on) aria-current="page" @endif
            @class([
                'flex min-h-16 flex-col items-center justify-center gap-1 rounded-2xl border-2 px-1 py-2 text-center transition sm:min-h-20 sm:gap-1.5',
                'border-ink bg-companion text-ink dark:border-companion' => $on,
                'border-line bg-card text-muted hover:-translate-y-0.5 hover:text-zinc-800 dark:hover:text-white' => ! $on,
            ])
            data-test="tab-{{ $item['route'] }}"
        >
            <flux:icon :name="$item['icon']" variant="mini" class="sm:size-6" />
            <span @class(['text-[11px] leading-tight sm:text-sm', 'font-black' => $on, 'font-bold' => ! $on])>{{ $item['label'] }}</span>
        </a>
    @endforeach
</nav>
