<?php

use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Services\MonthSummary;
use App\Services\TransactionList;
use App\Support\Money;
use App\Support\TransactionGroups;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Transactions')] class extends Component {
    use WithPagination;

    // Filters, kept in the address bar.
    #[Url]
    public string $month = '';
    #[Url]
    public string $account = '';
    #[Url]
    public string $type = '';
    #[Url]
    public string $category = '';

    public function mount(TransactionList $list): void
    {
        $this->month = $list->month(Auth::user(), $this->month);
    }

    /**
     * Any filter change starts again from page 1.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['month', 'account', 'type', 'category'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Transaction>
     */
    #[Computed]
    public function transactions(): LengthAwarePaginator
    {
        return app(TransactionList::class)->for(Auth::user(), [
            'month' => $this->month,
            'account_id' => $this->account,
            'type' => $this->type,
            'category_id' => $this->category,
        ], $this->getPage());
    }

    /**
     * @return Collection<int, Account>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return Account::orderBy('name')->get();
    }

    /**
     * @return Collection<int, TransactionCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return TransactionCategory::orderBy('kind')->orderBy('name')->get();
    }

    /**
     * The month's in and out totals for the header (D-069).
     *
     * @return array{month: string, in: Money, out: Money, net: Money, top: list<array{name: string, amount: Money}>}
     */
    #[Computed]
    public function summary(): array
    {
        // Only current transactions, to match the list below (D-070).
        return app(MonthSummary::class)->for(Auth::user(), $this->month, MonthSummary::CURRENT);
    }

    /**
     * ‹ and › on the month switcher.
     */
    public function shiftMonth(int $by): void
    {
        $by = max(-1, min(1, $by));
        $this->month = CarbonImmutable::createFromFormat('!Y-m', app(TransactionList::class)->month(Auth::user(), $this->month))
            ->addMonthsNoOverflow($by)
            ->format('Y-m');
        $this->resetPage();
    }

    /**
     * How many of the Filter window's filters are on.
     */
    public function activeFilters(): int
    {
        return count(array_filter([$this->account, $this->type, $this->category], fn (string $value) => $value !== ''));
    }

    public function clearFilters(): void
    {
        $this->reset('account', 'type', 'category');
        $this->resetPage();
    }

    #[On('transaction-saved')]
    public function refreshList(): void
    {
        // Re-render: the Record window saved or deleted a transaction.
    }
}; ?>

@php
    $s = $this->summary;
    $monthStart = CarbonImmutable::createFromFormat('!Y-m', $s['month']);
    $isThisMonth = $s['month'] === now(auth()->user()->timezone)->format('Y-m');
    $active = $this->activeFilters();
    $days = TransactionGroups::byDay($this->transactions, now(auth()->user()->timezone)->toDateString(), $account);
@endphp

<div class="mx-auto w-full max-w-4xl space-y-6 pb-24">
    <x-finance.tabs current="finance.transactions" />

    {{-- Month switcher and its totals --}}
    <div class="ink-card space-y-3 p-4">
        <div class="flex items-center justify-between gap-2">
            <flux:button variant="ghost" size="sm" icon="chevron-left" wire:click="shiftMonth(-1)" :aria-label="__('Previous month')" data-test="prev-month" />
            <flux:heading level="2" data-test="month-label">{{ $monthStart->format('F Y') }}</flux:heading>
            <flux:button variant="ghost" size="sm" icon="chevron-right" wire:click="shiftMonth(1)" :aria-label="__('Next month')" :disabled="$isThisMonth" data-test="next-month" />
        </div>
        <dl class="grid grid-cols-2 gap-2 text-center">
            <div>
                <dt class="text-xs text-muted">{{ __('In') }}</dt>
                <dd class="font-semibold tabular-nums text-green-600 dark:text-green-400" data-test="month-in">{{ money($s['in']) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-muted">{{ __('Out') }}</dt>
                <dd class="font-semibold tabular-nums" data-test="month-out">{{ money($s['out']) }}</dd>
            </div>
        </dl>
    </div>

    {{-- Filter button, and Record on desktop --}}
    <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-1">
            <flux:modal.trigger name="transaction-filters">
                <flux:button size="sm" icon="funnel" :variant="$active > 0 ? 'primary' : 'outline'" data-test="filter-button">
                    {{ $active > 0 ? __('Filter · :count', ['count' => $active]) : __('Filter') }}
                </flux:button>
            </flux:modal.trigger>
            @if ($active > 0)
                <flux:button size="sm" variant="ghost" wire:click="clearFilters" data-test="clear-filters">{{ __('Clear') }}</flux:button>
            @endif
        </div>
        <flux:button variant="primary" icon="plus" x-on:click="Livewire.dispatch('record-transaction')" class="max-sm:hidden" data-test="add-transaction-button">{{ __('Record transaction') }}</flux:button>
    </div>

    {{-- One card per day, with the day's net --}}
    <div class="space-y-4">
        @forelse ($days as $day)
            <div class="space-y-1.5" wire:key="day-{{ $day['date'] }}" data-test="day-group">
                <h3 class="flex justify-between px-3 text-xs font-bold uppercase tracking-wide text-muted">
                    <span>{{ $day['label'] }}</span>
                    @unless ($day['net']->isZero())
                        <span @class(['tabular-nums', 'text-green-600 dark:text-green-400' => ! $day['net']->isNegative()])>
                            {{ $day['net']->isNegative() ? '−'.money(Money::zero()->subtract($day['net'])) : '+'.money($day['net']) }}
                        </span>
                    @endunless
                </h3>
                <ul class="ink-card divide-y divide-line overflow-hidden">
                    @foreach ($day['rows'] as $transaction)
                        @include('partials.finance.transaction-row', ['transaction' => $transaction, 'account' => $account, 'showDate' => false])
                    @endforeach
                </ul>
            </div>
        @empty
            <div class="ink-card pt-6" data-test="empty-state">
                <x-empty-state :message="$active > 0 ? __('No transactions for these filters.') : __('Nothing recorded this month. Tap + to record.')" />
            </div>
        @endforelse
    </div>

    <flux:pagination :paginator="$this->transactions" />

    {{-- Filter window --}}
    <flux:modal name="transaction-filters" class="w-full max-w-sm">
        <div class="space-y-5">
            <flux:heading size="lg">{{ __('Filter') }}</flux:heading>

            <flux:select wire:model.live="account" :label="__('Account')">
                <flux:select.option value="">{{ __('All accounts') }}</flux:select.option>
                @foreach ($this->accounts as $option)
                    <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="type" :label="__('Type')">
                <flux:select.option value="">{{ __('All types') }}</flux:select.option>
                @foreach (TransactionType::cases() as $option)
                    <flux:select.option :value="$option->value">{{ __($option->label()) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="category" :label="__('Category')">
                <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                @foreach ($this->categories as $option)
                    <flux:select.option :value="$option->id">{{ $option->name }} ({{ __($option->kind->label()) }})</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex justify-between gap-2">
                <flux:button variant="ghost" wire:click="clearFilters">{{ __('Clear all') }}</flux:button>
                <flux:modal.close>
                    <flux:button variant="primary">{{ __('Done') }}</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </flux:modal>

    <x-finance.record-button />
</div>
