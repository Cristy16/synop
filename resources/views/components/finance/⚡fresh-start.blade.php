<?php

use App\Actions\Finance\StartFresh;
use App\Enums\DebtDirection;
use App\Enums\DebtStatus;
use App\Models\Account;
use App\Models\Debt;
use App\Models\Transaction;
use App\Services\AccountBalances;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The "Start fresh" window (D-070), in three steps:
 *   1. what's really in each account, 2. which unpaid debts carry on, 3. confirm.
 * Any page opens it with $dispatch('start-fresh'). StartFresh does the work (rule 4).
 */
new class extends Component {
    public int $step = 1;

    /** @var array<int|string, string> the real amount per account id, as typed */
    public array $amounts = [];

    /** @var list<string> ids of unpaid debts to keep */
    public array $keep = [];

    public string $note = '';

    #[On('start-fresh')]
    public function open(): void
    {
        $this->resetValidation();
        $this->reset('step', 'note');

        // Pre-filled with Synop's numbers; all unpaid debts kept.
        $this->amounts = $this->accounts->mapWithKeys(fn (Account $account) => [
            $account->id => ($this->balances[$account->id] ?? Money::zero())->toDecimalString(),
        ])->all();
        $this->keep = $this->openDebts->map(fn (Debt $debt) => (string) $debt->id)->values()->all();

        Flux::modal('fresh-start')->show();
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
     * @return array<int, Money>
     */
    #[Computed]
    public function balances(): array
    {
        return app(AccountBalances::class)->forUser(Auth::user());
    }

    /**
     * @return Collection<int, Debt>
     */
    #[Computed]
    public function openDebts(): Collection
    {
        return Debt::with('contact')->where('status', DebtStatus::Open->value)->orderBy('started_on')->get();
    }

    /**
     * What goes into the archive, for the confirm step.
     *
     * @return array{transactions: int, paid: int, unpaid: int}
     */
    #[Computed]
    public function moving(): array
    {
        return [
            // What the user can see on the Transactions tab now.
            'transactions' => Transaction::whereNull('finance_archive_id')->count(),
            'paid' => Debt::where('status', DebtStatus::Settled->value)->count(),
            'unpaid' => $this->openDebts->whereNotIn('id', array_map('intval', $this->keep))->count(),
        ];
    }

    public function next(): void
    {
        // No unpaid debts: skip the debts step.
        $this->step = $this->step === 1 && $this->openDebts->isEmpty() ? 3 : min(3, $this->step + 1);
    }

    public function back(): void
    {
        $this->step = $this->step === 3 && $this->openDebts->isEmpty() ? 1 : max(1, $this->step - 1);
    }

    public function start(StartFresh $startFresh): void
    {
        $this->resetValidation();

        try {
            $startFresh->handle(Auth::user(), [
                'amounts' => $this->amounts,
                'keep' => $this->keep,
                'note' => trim($this->note) === '' ? null : trim($this->note),
            ]);
        } catch (ValidationException $e) {
            // Amount errors belong on step 1.
            if (collect($e->errors())->keys()->contains(fn (string $key) => str_starts_with($key, 'amounts') || $key === 'accounts' || str_starts_with($key, 'accounts.'))) {
                $this->step = 1;
            }

            throw $e;
        }

        Flux::modal('fresh-start')->close();
        $this->reset('step', 'amounts', 'keep', 'note');
        $this->dispatch('transaction-saved');
        $this->dispatch('debt-paid');

        Flux::toast(variant: 'success', text: __('Fresh start done. Your old records are in the archive.'));
    }
}; ?>

<div>
    <flux:modal name="fresh-start" class="w-full max-w-md">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Start fresh') }}</flux:heading>
                <flux:text class="mt-1 text-xs" data-test="fresh-step">{{ __('Step :step of 3', ['step' => $step]) }}</flux:text>
            </div>

            @if ($step === 1)
                <flux:text>{{ __('What\'s really in each account right now? Change any number that\'s off.') }}</flux:text>

                @forelse ($this->accounts as $account)
                    <div class="space-y-1" wire:key="amount-{{ $account->id }}">
                        <div class="flex items-baseline justify-between gap-3">
                            <flux:label :for="'real-'.$account->id">{{ $account->name }}</flux:label>
                            <flux:text class="text-xs">{{ __('Synop says :amount', ['amount' => money($this->balances[$account->id] ?? Money::zero())]) }}</flux:text>
                        </div>
                        <flux:input :id="'real-'.$account->id" wire:model="amounts.{{ $account->id }}" inputmode="decimal" data-test="real-{{ $account->id }}" />
                        <flux:error :name="'amounts.'.$account->id" />
                    </div>
                @empty
                    <flux:text class="text-sm">{{ __('No accounts yet. Only your records will be archived.') }}</flux:text>
                @endforelse
                <flux:error name="accounts" />
            @elseif ($step === 2)
                <flux:text>{{ __('Tick the unpaid debts that are still real. Unticked ones go to the archive.') }}</flux:text>

                <flux:checkbox.group wire:model.live="keep" class="space-y-2" data-test="keep-debts">
                    @foreach ($this->openDebts as $debt)
                        <flux:checkbox
                            :value="(string) $debt->id"
                            :label="$debt->direction === DebtDirection::OwedToMe
                                ? __(':name owes you :amount left', ['name' => $debt->contact->name, 'amount' => money($debt->remaining())])
                                : __('You owe :name :amount left', ['name' => $debt->contact->name, 'amount' => money($debt->remaining())])"
                            :description="$debt->description"
                            wire:key="keep-{{ $debt->id }}"
                        />
                    @endforeach
                </flux:checkbox.group>
                <flux:error name="keep" />
            @else
                @php $m = $this->moving; @endphp
                <div class="space-y-2 rounded-2xl border-2 border-line p-4 text-sm" data-test="fresh-summary">
                    <p>{{ trans_choice(':count transaction goes to the archive.|:count transactions go to the archive.', $m['transactions']) }}</p>
                    @if ($m['paid'] > 0)
                        <p>{{ trans_choice(':count paid-off debt goes too.|:count paid-off debts go too.', $m['paid']) }}</p>
                    @endif
                    @if ($m['unpaid'] > 0)
                        <p>{{ trans_choice(':count unpaid debt you unticked goes too.|:count unpaid debts you unticked go too.', $m['unpaid']) }}</p>
                    @endif
                    <p class="text-muted">{{ __('You can still read them on the Archive page, and undo this fresh start later.') }}</p>
                </div>

                <flux:input wire:model="note" :label="__('Note')" :placeholder="__('Optional, e.g. Lost track over the holidays')" maxlength="255" />
                <flux:error name="note" />
            @endif

            <div class="flex items-center justify-between gap-2 pt-2">
                @if ($step > 1)
                    <flux:button variant="ghost" wire:click="back" data-test="fresh-back">{{ __('Back') }}</flux:button>
                @else
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                @endif

                @if ($step < 3)
                    <flux:button variant="primary" wire:click="next" data-test="fresh-next">{{ __('Next') }}</flux:button>
                @else
                    <flux:button variant="danger" wire:click="start" data-test="fresh-confirm">{{ __('Start fresh') }}</flux:button>
                @endif
            </div>
        </div>
    </flux:modal>
</div>
