{{--
    The section cards (D-074) shared by the Personal Care pages (D-045, D-046, D-047).
    Pages pass their own route name, as in Finance.
--}}
@props(['current'])

@php
    // Section cards (D-074): route => [label, icon].
    $sections = collect([
        'care.products' => [__('Products'), 'sparkles'],
        'care.routines' => [__('Routines'), 'sun'],
        'care.vitamins' => [__('Vitamins'), 'beaker'],
        'care.conflicts' => [__('Conflicts'), 'exclamation-triangle'],
        'care.spending' => [__('Spending'), 'chart-bar'],
    ])->map(fn (array $tab, string $route) => ['route' => $route, 'label' => $tab[0], 'icon' => $tab[1], 'href' => route($route)])->values()->all();
@endphp

<div class="space-y-4">
    <flux:heading size="xl" level="1">{{ __('Personal Care') }}</flux:heading>

    <x-section-cards :items="$sections" :current="$current" :label="__('Personal Care sections')" />
</div>
