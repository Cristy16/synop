<?php

use App\Actions\Finance\UndoFreshStart;
use App\Enums\DebtDirection;
use App\Models\Debt;
use App\Models\FinanceArchive;
use App\Models\Transaction;
use App\Services\MonthSummary;
use App\Services\TransactionList;
use App\Support\Money;
use App\Support\TransactionGroups;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The archive (D-070): every fresh start, what each one moved, read-only.
 * The latest one can be undone.
 */
new #[Title('Archive')] class extends Component {
    use WithPagination;

    /** The fresh start being read; 0 = the latest. Always looked up within the user's own (rule 11). */
    #[Url(as: 'id')]
    public int $archive = 0;

    #[Url]
    public string $month = '';

    /**
     * @return Collection<int, FinanceArchive>
     */
    #[Computed]
    public function archives(): Collection
    {
        return FinanceArchive::latest('started_on')->latest('id')->get();
    }

    #[Computed]
    public function selected(): ?FinanceArchive
    {
        // Another user's id isn't found: 404.
        return $this->archive > 0 ? FinanceArchive::findOrFail($this->archive) : $this->archives->first();
    }

    public function mount(): void
    {
        $this->openMonth();
    }

    public function updatedArchive(): void
    {
        $this->month = '';
        $this->openMonth();
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Transaction>|null
     */
    #[Computed]
    public function transactions(): ?LengthAwarePaginator
    {
        return $this->selected === null ? null : app(TransactionList::class)->for(Auth::user(), [
            'month' => $this->month,
            'archive' => $this->selected->id,
        ], $this->getPage());
    }

    /**
     * @return array{month: string, in: Money, out: Money, net: Money, top: list<array{name: string, amount: Money}>}|null
     */
    #[Computed]
    public function summary(): ?array
    {
        return $this->selected === null ? null : app(MonthSummary::class)->for(Auth::user(), $this->month, $this->selected->id);
    }

    /**
     * @return Collection<int, Debt>
     */
    #[Computed]
    public function debts(): Collection
    {
        return $this->selected === null
            ? new Collection
            : Debt::withArchived()->with('contact')->where('finance_archive_id', $this->selected->id)->latest('started_on')->get();
    }

    #[On('transaction-saved')]
    public function refreshAfterFreshStart(): void
    {
        // A fresh start or undo elsewhere: look again, from the latest.
        $this->reset('archive', 'month');
        unset($this->archives, $this->selected);
        $this->openMonth();
    }

    public function shiftMonth(int $by): void
    {
        $by = max(-1, min(1, $by));
        $this->month = CarbonImmutable::createFromFormat('!Y-m', app(TransactionList::class)->month(Auth::user(), $this->month))
            ->addMonthsNoOverflow($by)
            ->format('Y-m');
        $this->resetPage();
    }

    public function undo(UndoFreshStart $undoFreshStart): void
    {
        $archive = $this->selected;

        if ($archive === null) {
            return;
        }

        $undoFreshStart->handle(Auth::user(), $archive);

        Flux::modal('confirm-undo-fresh-start')->close();
        $this->reset('archive', 'month');
        unset($this->archives, $this->selected);
        $this->openMonth();

        Flux::toast(variant: 'success', text: __('Fresh start undone. Everything is back as it was.'));
    }

    /**
     * Open on the month of the archive's newest transaction.
     */
    private function openMonth(): void
    {
        if ($this->month !== '' || $this->selected === null) {
            return;
        }

        $last = Transaction::where('finance_archive_id', $this->selected->id)->max('occurred_on');
        $this->month = $last === null ? '' : substr((string) $last, 0, 7);
    }
}; ?>

@php
    $selected = $this->selected;
    $tz = auth()->user()->timezone;
@endphp

<div class="mx-auto w-full max-w-4xl space-y-6">
    <x-finance.tabs current="finance.archive" />

    <div class="space-y-1">
        <flux:heading size="lg" level="2">{{ __('Archive') }}</flux:heading>
        <flux:text>{{ __('Records from before each fresh start. They\'re kept as history and can\'t be changed.') }}</flux:text>
    </div>

    @if ($selected === null)
        <div class="ink-card pt-6" data-test="empty-state">
            <x-empty-state :message="__('No fresh starts yet. When your records drift from real life, start fresh from the Accounts tab.')" />
        </div>
    @else
        {{-- Which fresh start --}}
        @if ($this->archives->count() > 1)
            <flux:select wire:model.live="archive" :label="__('Fresh start')" data-test="archive-picker">
                @foreach ($this->archives as $option)
                    <flux:select.option :value="$option->id">{{ $option->started_on->format('M j, Y') }}{{ $option->note ? ' · '.$option->note : '' }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif

        {{-- Before → after, from the snapshot --}}
        @php $snap = $selected->snapshot; @endphp
        <section class="ink-card space-y-3 p-4" data-test="archive-summary">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <flux:heading level="3">{{ __('Fresh start on :date', ['date' => $selected->started_on->format('M j, Y')]) }}</flux:heading>
                <flux:text class="text-xs">
                    {{ trans_choice(':count transaction|:count transactions', $snap['counts']['transactions']) }} ·
                    {{ trans_choice(':count debt|:count debts', $snap['counts']['debts']) }}
                </flux:text>
            </div>
            @if ($selected->note)
                <flux:text class="text-sm italic">“{{ $selected->note }}”</flux:text>
            @endif
            <ul class="divide-y divide-line text-sm">
                @foreach ($snap['accounts'] as $row)
                    <li class="flex items-center justify-between gap-3 py-2">
                        <span class="min-w-0 truncate">{{ $row['name'] }}</span>
                        <span class="tabular-nums">
                            <span class="text-muted">{{ money(Money::fromCents($row['balance_before'])) }}</span>
                            → <span class="font-semibold">{{ money(Money::fromCents($row['real'])) }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>

            @if ($selected->isLatest())
                <div class="flex justify-end">
                    <flux:modal.trigger name="confirm-undo-fresh-start">
                        <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" data-test="undo-fresh-start">{{ __('Undo fresh start') }}</flux:button>
                    </flux:modal.trigger>
                </div>
            @endif
        </section>

        {{-- Archived transactions, a month at a time --}}
        @php
            $s = $this->summary;
            $days = TransactionGroups::byDay($this->transactions, now($tz)->toDateString());
        @endphp
        <div class="ink-card space-y-3 p-4">
            <div class="flex items-center justify-between gap-2">
                <flux:button variant="ghost" size="sm" icon="chevron-left" wire:click="shiftMonth(-1)" :aria-label="__('Previous month')" />
                <flux:heading level="3" data-test="month-label">{{ CarbonImmutable::createFromFormat('!Y-m', $s['month'])->format('F Y') }}</flux:heading>
                <flux:button variant="ghost" size="sm" icon="chevron-right" wire:click="shiftMonth(1)" :aria-label="__('Next month')" />
            </div>
            <dl class="grid grid-cols-2 gap-2 text-center">
                <div><dt class="text-xs text-muted">{{ __('In') }}</dt><dd class="font-semibold tabular-nums">{{ money($s['in']) }}</dd></div>
                <div><dt class="text-xs text-muted">{{ __('Out') }}</dt><dd class="font-semibold tabular-nums">{{ money($s['out']) }}</dd></div>
            </dl>
        </div>

        <div class="space-y-4">
            @forelse ($days as $day)
                <div class="space-y-1.5" wire:key="archive-day-{{ $day['date'] }}">
                    <h3 class="px-3 text-xs font-bold uppercase tracking-wide text-muted">{{ $day['label'] }}</h3>
                    <ul class="ink-card divide-y divide-line overflow-hidden">
                        @foreach ($day['rows'] as $transaction)
                            @include('partials.finance.transaction-row', ['transaction' => $transaction, 'showDate' => false, 'readonly' => true])
                        @endforeach
                    </ul>
                </div>
            @empty
                <flux:text class="px-3 text-sm">{{ __('No archived transactions this month.') }}</flux:text>
            @endforelse
        </div>

        @if ($this->transactions)
            <flux:pagination :paginator="$this->transactions" />
        @endif

        {{-- Archived debts --}}
        @if ($this->debts->isNotEmpty())
            <section class="space-y-2" data-test="archived-debts">
                <h3 class="px-3 text-sm font-black uppercase tracking-wide">{{ __('Debts') }}</h3>
                <ul class="ink-card divide-y divide-line overflow-hidden">
                    @foreach ($this->debts as $debt)
                        <li class="flex items-start justify-between gap-3 px-4 py-3 text-sm" wire:key="archived-debt-{{ $debt->id }}">
                            <div class="min-w-0">
                                <span class="block font-medium">
                                    {{ $debt->direction === DebtDirection::OwedToMe
                                        ? __(':name owed you', ['name' => $debt->contact->name])
                                        : __('You owed :name', ['name' => $debt->contact->name]) }}
                                </span>
                                <span class="text-xs text-muted">
                                    {{ $debt->started_on->format('M j, Y') }}@if ($debt->description) · {{ $debt->description }}@endif
                                </span>
                            </div>
                            <span class="shrink-0 text-end">
                                <span class="block tabular-nums">{{ money($debt->principal_cents) }}</span>
                                <span class="text-xs text-muted">{{ $debt->isSettled() ? __('Paid off') : __(':amount left', ['amount' => money($debt->remaining())]) }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- Undo confirm --}}
        @if ($selected->isLatest())
            <flux:modal name="confirm-undo-fresh-start" class="w-full max-w-sm">
                <div class="space-y-5">
                    <div class="space-y-2">
                        <flux:heading size="lg">{{ __('Undo this fresh start?') }}</flux:heading>
                        <flux:text>{{ __('These records come back, and your balances go back to what Synop had before. Anything you recorded since stays.') }}</flux:text>
                    </div>
                    <flux:error name="undo" />
                    <div class="flex justify-end gap-2">
                        <flux:modal.close><flux:button variant="ghost">{{ __('Keep it') }}</flux:button></flux:modal.close>
                        <flux:button variant="danger" wire:click="undo" data-test="confirm-undo-fresh-start">{{ __('Undo') }}</flux:button>
                    </div>
                </div>
            </flux:modal>
        @endif
    @endif
</div>
