{{--
    The heading and tab bar shared by every Finance page (D-041).
    Pages pass their own route name: the current request is Livewire's own
    URL after the first click, so it can't be read from request().

    The heading row also holds "Start fresh" and the Archive link (D-071), and
    the Start fresh window lives here once, so every Finance page can open it.
--}}
@props(['current'])

@php
    $tabs = [
        'finance.overview' => __('Overview'),
        'finance.accounts' => __('Accounts'),
        'finance.transactions' => __('Transactions'),
        'finance.debts' => __('Debts'),
    ];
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

    <nav class="ink-tabs -mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1" aria-label="{{ __('Finance sections') }}">
        @foreach ($tabs as $route => $label)
            <flux:button
                size="sm"
                :variant="$route === $current ? 'primary' : 'ghost'"
                :href="route($route)"
                wire:navigate
                class="shrink-0"
                :aria-current="$route === $current ? 'page' : null"
                data-test="tab-{{ $route }}"
            >
                {{ $label }}
            </flux:button>
        @endforeach
    </nav>

    <livewire:finance.fresh-start />
</div>
