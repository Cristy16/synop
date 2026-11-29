{{--
    The heading and section cards (D-074) shared by every Finance page (D-041).
    Pages pass their own route name: the current request is Livewire's own
    URL after the first click, so it can't be read from request().

    The heading row also holds "Start fresh" and the Archive link (D-071), and
    the Start fresh window lives here once, so every Finance page can open it.
--}}
@props(['current'])

@php
    // Section cards (D-074): route => [label, icon].
    $sections = collect([
        'finance.overview' => [__('Overview'), 'home'],
        'finance.accounts' => [__('Accounts'), 'wallet'],
        'finance.transactions' => [__('Transactions'), 'arrows-right-left'],
        'finance.debts' => [__('Debts'), 'users'],
    ])->map(fn (array $tab, string $route) => ['route' => $route, 'label' => $tab[0], 'icon' => $tab[1], 'href' => route($route)])->values()->all();
@endphp

<div class="space-y-4">
    <div class="flex items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('Finance') }}</flux:heading>

        <div class="flex items-center gap-2">
            <flux:button
                size="sm"
                variant="outline"
                icon="arrow-path"
                x-on:click="Livewire.dispatch('start-fresh')"
                data-test="start-fresh-button"
            >
                {{ __('Start fresh') }}
            </flux:button>
            <a
                href="{{ route('finance.archive') }}"
                wire:navigate
                @class([
                    'inline-flex min-h-8 items-center gap-1 rounded-full px-2 text-sm underline-offset-4 hover:underline',
                    'font-black text-zinc-800 dark:text-white' => $current === 'finance.archive',
                    'font-bold text-muted' => $current !== 'finance.archive',
                ])
                @if ($current === 'finance.archive') aria-current="page" @endif
                data-test="archive-link"
            >
                <flux:icon name="archive-box" variant="micro" class="max-sm:hidden" />
                {{ __('Archive') }}
            </a>
        </div>
    </div>

    <x-section-cards :items="$sections" :current="$current" :label="__('Finance sections')" />

    <livewire:finance.fresh-start />
</div>
