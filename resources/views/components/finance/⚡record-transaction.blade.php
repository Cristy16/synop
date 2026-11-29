<?php

use App\Actions\Finance\DeleteTransaction;
use App\Actions\Finance\RecordTransaction;
use App\Actions\Finance\UpdateTransaction;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Services\AccountBalances;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The "Record" window for income, expenses and transfers (D-069). Any page opens it with
 *     $dispatch('record-transaction')            a new one
 *     $dispatch('edit-transaction', { id: 12 })  an existing one
 * and hears 'transaction-saved' after a save or delete. The Actions do the work (rule 4).
 */
new class extends Component {
    /** The transaction being edited; null = a new one. Locked: the browser can't swap in another id. */
    #[Locked]
    public ?int $editingId = null;

    public string $type = 'expense';
    public string $amount = '';
    public string $account_id = '';
    public string $to_account_id = '';
    public string $category_id = '';
    public string $occurred_on = '';
    public string $note = '';

    /** True after tapping the "Date" chip: shows the date field. */
    public bool $pickDate = false;

    /**
     * @return Collection<int, Account>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return Account::orderBy('name')->get();
    }

    /**
     * @return array<int, Money>
     */
    #[Computed]
    public function balances(): array
    {
        return app(AccountBalances::class)->forUser(Auth::user());
    }

    /**
     * This type's categories, the most used first, then by name.
     *
     * @return list<TransactionCategory>
     */
    #[Computed]
    public function categories(): array
    {
        $kind = TransactionType::tryFrom($this->type)?->categoryKind();

        if ($kind === null) {
            return [];
        }

        $uses = Transaction::forUser(Auth::user())
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->selectRaw('category_id, count(*) as uses')
            ->toBase()
            ->pluck('uses', 'category_id');

        return TransactionCategory::where('kind', $kind)->orderBy('name')->get()
            ->sortBy([fn ($a, $b) => ((int) ($uses[$b->id] ?? 0)) <=> ((int) ($uses[$a->id] ?? 0))])
            ->values()
            ->all();
    }

    #[On('record-transaction')]
    public function open(): void
    {
        $this->resetForm();
        $this->occurred_on = $this->today();

        // The account used last time, if it's still one of the user's (rule 10).
        $last = (int) session('finance.last_account_id', 0);
        $this->account_id = (string) ($this->accounts->contains('id', $last) ? $last : ($this->accounts->first()?->id ?? ''));

        Flux::modal('transaction-form')->show();
    }

    #[On('edit-transaction')]
    public function edit(int $id): void
    {
        // Another user's transaction isn't found: 404 (rule 11).
        $transaction = Transaction::findOrFail($id);

        $this->resetForm();

        if ($transaction->isArchived()) {
            Flux::toast(text: __('This one is in your archive, so it can\'t be changed.'));

            return;
        }

        if ($transaction->hasSource()) {
            Flux::toast(text: match ($transaction->source_type) {
                'product' => __('This one was made by a product. Change it in Personal Care.'),
                'want' => __('This one was made by a want. Change it on the Wants page.'),
                default => __('This one was made by a debt. Change it on the Debts tab.'),
            });

            return;
        }

        $this->editingId = $transaction->id;
        $this->type = $transaction->type->value;
        $this->account_id = (string) $transaction->account_id;
        $this->to_account_id = (string) ($transaction->to_account_id ?? '');
        $this->category_id = (string) ($transaction->category_id ?? '');
        $this->amount = $transaction->amount_cents->toDecimalString();
        $this->occurred_on = $transaction->occurred_on->toDateString();
        $this->note = $transaction->note ?? '';
        $this->pickDate = ! in_array($this->occurred_on, [$this->today(), $this->yesterday()], true);

        Flux::modal('transaction-form')->show();
    }

    /**
     * Expense, Income or Transfer. A category or "To" account of the old type no longer fits.
     */
    public function setType(string $type): void
    {
        $picked = TransactionType::tryFrom($type);

        if ($picked === null || ! in_array($picked, TransactionType::manual(), true) || $picked->value === $this->type) {
            return;
        }

        $this->type = $picked->value;
        $this->category_id = '';
        $this->to_account_id = '';
        unset($this->categories);
    }

    /**
     * A "When" chip: today, yesterday or pick (shows the date field). Only fills the form.
     */
    public function setDate(string $when): void
    {
        if ($when === 'pick') {
            $this->pickDate = true;
        } elseif ($when === 'today' || $when === 'yesterday') {
            $this->pickDate = false;
            $this->occurred_on = $when === 'today' ? $this->today() : $this->yesterday();
        }
    }

    public function save(RecordTransaction $recordTransaction, UpdateTransaction $updateTransaction): void
    {
        // Clear errors from an earlier try: the Actions validate, not this window.
        $this->resetValidation();

        $transfer = $this->type === TransactionType::Transfer->value;

        $input = [
            'type' => $this->type,
            'account_id' => $this->account_id,
            'to_account_id' => $transfer ? $this->to_account_id : null,
            'category_id' => $transfer ? null : $this->category_id,
            'amount' => $this->amount,
            'occurred_on' => $this->occurred_on,
            'note' => $this->note === '' ? null : $this->note,
        ];

        $adding = $this->editingId === null;

        $adding
            ? $recordTransaction->handle(Auth::user(), $input)
            : $updateTransaction->handle(Auth::user(), Transaction::findOrFail($this->editingId), $input);

        // Only reached after a valid save, so the id is the user's own account.
        session(['finance.last_account_id' => (int) $this->account_id]);

        $this->closeForm();
        Flux::toast(variant: 'success', text: $adding ? __('Transaction saved.') : __('Transaction updated.'));
    }

    public function delete(DeleteTransaction $deleteTransaction): void
    {
        $deleteTransaction->handle(Auth::user(), Transaction::findOrFail($this->editingId));

        Flux::modal('confirm-delete-transaction')->close();
        $this->closeForm();
        Flux::toast(text: __('Transaction deleted.'));
    }

    private function today(): string
    {
        return now(Auth::user()->timezone)->toDateString();
    }

    private function yesterday(): string
    {
        return now(Auth::user()->timezone)->subDay()->toDateString();
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'type', 'amount', 'account_id', 'to_account_id', 'category_id', 'occurred_on', 'note', 'pickDate');
        unset($this->categories, $this->balances, $this->accounts);
    }

    private function closeForm(): void
    {
        Flux::modal('transaction-form')->close();
        $this->resetForm();
        $this->dispatch('transaction-saved');
    }
}; ?>

@php
    $current = TransactionType::tryFrom($type) ?? TransactionType::Expense;
    $adding = $editingId === null;
    $tz = auth()->user()->timezone;
    $whenOn = match (true) {
        $pickDate => 'pick',
        $occurred_on === now($tz)->toDateString() => 'today',
        $occurred_on === now($tz)->subDay()->toDateString() => 'yesterday',
        default => 'pick',
    };

    $chip = 'inline-flex min-h-9 items-center gap-1 rounded-full border-2 px-3 text-sm font-bold transition';
    $chipOn = 'border-companion bg-companion text-ink';
    $chipOff = 'border-line text-muted hover:text-zinc-800 dark:hover:text-white';
@endphp

<div>
    <flux:modal name="transaction-form" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $adding ? __('Record') : __('Edit transaction') }}</flux:heading>

            @if ($this->accounts->isEmpty())
                <flux:callout variant="warning" icon="exclamation-triangle">
                    {{ __('Add an account first.') }}
                    <x-slot name="actions">
                        <flux:button size="sm" :href="route('finance.accounts')" wire:navigate>{{ __('Add an account') }}</flux:button>
                    </x-slot>
                </flux:callout>
            @else
                {{-- Type: three big buttons --}}
                <div class="grid grid-cols-3 gap-1 rounded-full border-2 border-line p-1" role="group" aria-label="{{ __('Type') }}">
                    @foreach (TransactionType::manual() as $option)
                        <button
                            type="button"
                            wire:click="setType('{{ $option->value }}')"
                            aria-pressed="{{ $option === $current ? 'true' : 'false' }}"
                            @class([
                                'min-h-10 rounded-full text-sm font-extrabold transition',
                                'bg-companion text-ink' => $option === $current,
                                'text-muted hover:text-zinc-800 dark:hover:text-white' => $option !== $current,
                            ])
                            data-test="set-type-{{ $option->value }}"
                        >{{ __($option->label()) }}</button>
                    @endforeach
                </div>
                <flux:error name="type" />

                {{-- Amount: big and centred --}}
                <div>
                    <label class="flex items-center justify-center gap-1 rounded-3xl border-2 border-line px-4 py-2 focus-within:border-companion">
                        <span class="text-2xl font-black text-muted">{{ auth()->user()->currency->symbol() }}</span>
                        <input
                            wire:model="amount"
                            inputmode="decimal"
                            placeholder="0.00"
                            autocomplete="off"
                            aria-label="{{ __('Amount') }}"
                            class="w-40 min-w-0 bg-transparent text-center text-3xl font-black tabular-nums outline-none placeholder:text-muted/60"
                            data-test="amount-input"
                        />
                    </label>
                    <flux:error name="amount" />
                </div>

                {{-- Category --}}
                @if ($current !== TransactionType::Transfer)
                    <div class="space-y-2">
                        <flux:label>{{ __('Category') }}</flux:label>
                        <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Category') }}">
                            @forelse ($this->categories as $option)
                                @php $on = $category_id === (string) $option->id; @endphp
                                <button type="button" wire:click="$set('category_id', '{{ $option->id }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                    @class([$chip, $chipOn => $on, $chipOff => ! $on]) data-test="category-{{ $option->id }}">{{ $option->name }}</button>
                            @empty
                                <flux:text class="text-sm">{{ __('No categories of this kind yet.') }}</flux:text>
                            @endforelse
                        </div>
                        <flux:error name="category_id" />
                    </div>
                @endif

                {{-- From / Into, and To for transfers --}}
                @foreach ($current === TransactionType::Transfer ? ['account_id' => __('From'), 'to_account_id' => __('To')] : ['account_id' => $current === TransactionType::Income ? __('Into') : __('From')] as $field => $label)
                    <div class="space-y-2">
                        <flux:label>{{ $label }}</flux:label>
                        <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ $label }}">
                            @foreach ($this->accounts as $option)
                                @continue($field === 'to_account_id' && (string) $option->id === $account_id)
                                @php $on = $this->{$field} === (string) $option->id; $balance = $this->balances[$option->id] ?? Money::zero(); @endphp
                                <button type="button" wire:click="$set('{{ $field }}', '{{ $option->id }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                    @class([$chip, $chipOn => $on, $chipOff => ! $on]) data-test="{{ $field }}-{{ $option->id }}">
                                    {{ $option->name }}
                                    <span @class(['font-medium tabular-nums opacity-75', 'text-red-600 dark:text-red-400' => $balance->isNegative() && ! $on])>{{ money($balance) }}</span>
                                </button>
                            @endforeach
                        </div>
                        <flux:error :name="$field" />
                    </div>
                @endforeach

                {{-- When --}}
                <div class="space-y-2">
                    <flux:label>{{ __('When') }}</flux:label>
                    <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('When') }}">
                        @foreach (['today' => __('Today'), 'yesterday' => __('Yesterday'), 'pick' => __('Date')] as $value => $label)
                            <button type="button" wire:click="setDate('{{ $value }}')" aria-pressed="{{ $whenOn === $value ? 'true' : 'false' }}"
                                @class([$chip, $chipOn => $whenOn === $value, $chipOff => $whenOn !== $value]) data-test="set-date-{{ $value }}">
                                @if ($value === 'pick')<flux:icon name="calendar" variant="micro" />@endif
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                    @if ($whenOn === 'pick')
                        <div class="max-w-56">
                            <flux:input wire:model="occurred_on" type="date" :aria-label="__('Date')" data-test="date-input" />
                        </div>
                    @endif
                    <flux:error name="occurred_on" />
                </div>

                <flux:input wire:model="note" :label="__('Note')" :placeholder="__('Optional')" />
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                @unless ($adding)
                    <flux:modal.trigger name="confirm-delete-transaction">
                        <flux:button variant="danger" data-test="delete-transaction-button">{{ __('Delete') }}</flux:button>
                    </flux:modal.trigger>
                @endunless

                <div class="ms-auto flex gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    @if ($this->accounts->isNotEmpty())
                        <flux:button type="submit" variant="primary" data-test="save-transaction-button">{{ __('Save') }}</flux:button>
                    @endif
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Delete confirm: a styled window, not the browser's popup (D-069) --}}
    @unless ($adding)
        <flux:modal name="confirm-delete-transaction" class="w-full max-w-sm">
            <div class="space-y-5">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('Delete this transaction?') }}</flux:heading>
                    <flux:text>{{ __('Your balances will change to leave it out.') }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Keep it') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="delete" data-test="confirm-delete-transaction">{{ __('Delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endunless
</div>
