<?php

use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Services\TransactionList;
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

    #[On('transaction-saved')]
    public function refreshList(): void
    {
        // Re-render: the Record window saved or deleted a transaction.
    }
}; ?>

<div class="mx-auto w-full max-w-4xl space-y-6">
    <x-finance.tabs current="finance.transactions" />

    {{-- Filters --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <flux:input wire:model.live="month" type="month" :label="__('Month')" />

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
    </div>

    <div class="flex justify-end max-sm:hidden">
        <flux:button variant="primary" icon="plus" x-on:click="Livewire.dispatch('record-transaction')" data-test="add-transaction-button">{{ __('Record transaction') }}</flux:button>
    </div>

    {{-- List --}}
    <ul class="ink-card divide-y divide-line overflow-hidden">
        @forelse ($this->transactions as $transaction)
            @php
                $in = in_array($transaction->type, [TransactionType::Income, TransactionType::DebtIn], true)
                    || ($transaction->type === TransactionType::Transfer && $this->account !== '' && (string) $transaction->to_account_id === $this->account);
                $sign = $transaction->type === TransactionType::Transfer && $this->account === '' ? '' : ($in ? '+' : '−');
            @endphp
            <li wire:key="transaction-{{ $transaction->id }}">
                <button type="button" wire:click="$dispatch('edit-transaction', { id: {{ $transaction->id }} })" class="flex w-full items-start gap-3 px-4 py-3 text-start">
                    <div class="min-w-0 flex-1">
                        <span class="block break-words text-sm font-medium">
                            @if ($transaction->type === TransactionType::Transfer)
                                {{ $transaction->account->name }} → {{ $transaction->toAccount?->name }}
                            @else
                                {{ $transaction->category?->name ?? __($transaction->type->label()) }}
                            @endif
                        </span>
                        <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted">
                            <span>{{ $transaction->occurred_on->format('D, M j') }}</span>
                            @if ($transaction->type !== TransactionType::Transfer)
                                <span>· {{ $transaction->account->name }}</span>
                            @endif
                            @if ($transaction->note)
                                <span class="break-words">· {{ $transaction->note }}</span>
                            @endif
                            @if ($transaction->hasSource())
                                <flux:badge size="sm" color="blue">{{ match ($transaction->source_type) { 'product' => __('From product'), 'want' => __('From want'), default => __('From debt') } }}</flux:badge>
                            @endif
                        </span>
                    </div>
                    <span @class([
                        'shrink-0 tabular-nums text-sm font-medium',
                        'text-green-600 dark:text-green-400' => $sign === '+',
                    ])>{{ $sign }}{{ money($transaction->amount_cents) }}</span>
                </button>
            </li>
        @empty
            <li class="pt-6" data-test="empty-state">
                <x-empty-state :message="__('No transactions for these filters.')" />
            </li>
        @endforelse
    </ul>

    <flux:pagination :paginator="$this->transactions" />

    <x-finance.record-button />
</div>
