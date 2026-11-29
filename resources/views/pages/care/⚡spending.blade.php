<?php

use App\Enums\ProductType;
use App\Services\CareSummary;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Personal care spending')] class extends Component {
    /**
     * @return list<array{month: string, types: array<string, Money>, total: Money}>
     */
    #[Computed]
    public function months(): array
    {
        return app(CareSummary::class)->monthlySpending(Auth::user());
    }
}; ?>

@php
    $months = $this->months;
    $thisMonth = $months[0];
@endphp

@php
    $maxMonth = max(1, ...array_map(fn (array $row) => $row['total']->cents(), $months));
    $typeTotal = max(1, $thisMonth['total']->cents());
@endphp

<div class="mx-auto w-full max-w-3xl space-y-6">
    <x-care.tabs current="care.spending" />

    {{-- This month: the total, then each type's share (D-072) --}}
    <section class="ink-card space-y-4 p-5" data-test="this-month">
        <div>
            <flux:text class="text-sm">{{ __('This month') }}</flux:text>
            <div class="mt-1 text-4xl font-black tabular-nums">{{ money($thisMonth['total']) }}</div>
        </div>
        <div class="space-y-2">
            @foreach (ProductType::cases() as $type)
                @php $amount = $thisMonth['types'][$type->value]; @endphp
                <div class="space-y-1" data-test="type-{{ $type->value }}">
                    <div class="flex items-center justify-between gap-3 text-sm">
                        <span class="flex items-center gap-1.5"><flux:icon :name="$type->icon()" variant="micro" class="text-muted" />{{ __($type->label()) }}</span>
                        <span class="tabular-nums">{{ money($amount) }}</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-accent-soft" aria-hidden="true">
                        <div class="h-full rounded-full bg-companion" style="width: {{ $amount->isZero() ? 0 : max(4, (int) round($amount->cents() * 100 / $typeTotal)) }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- The last months as bars, this month highlighted --}}
    <section class="ink-card space-y-4 p-5" data-test="months">
        <flux:heading level="2" size="lg">{{ __('Last :count months', ['count' => count($months)]) }}</flux:heading>
        <ul class="space-y-3">
            @foreach ($months as $row)
                @php $current = $loop->first; @endphp
                <li wire:key="month-{{ $row['month'] }}" class="space-y-1" data-test="month-row" @if ($current) data-current="true" @endif>
                    <div class="flex items-baseline justify-between gap-3 text-sm">
                        <span @class(['font-bold' => $current])>{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $row['month'])->format('M Y') }}</span>
                        <span @class(['tabular-nums', 'font-black' => $current, 'font-medium' => ! $current])>{{ money($row['total']) }}</span>
                    </div>
                    <div class="h-3 overflow-hidden rounded-full bg-zinc-100 dark:bg-white/5" aria-hidden="true">
                        <div @class(['h-full rounded-full', 'bg-companion' => $current, 'bg-accent-soft' => ! $current])
                            style="width: {{ $row['total']->isZero() ? 0 : max(3, (int) round($row['total']->cents() * 100 / $maxMonth)) }}%"></div>
                    </div>
                    <div class="flex flex-wrap gap-x-3 text-xs text-muted">
                        @foreach (ProductType::cases() as $type)
                            <span>{{ __($type->label()) }} {{ money($row['types'][$type->value]) }}</span>
                        @endforeach
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    <flux:text class="text-xs">{{ __('Each product counts in the month it was bought, at the price entered for it.') }}</flux:text>
</div>
