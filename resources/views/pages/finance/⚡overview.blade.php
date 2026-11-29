<?php

use App\Enums\DebtDirection;
use App\Models\Account;
use App\Models\Transaction;
use App\Services\AccountBalances;
use App\Services\DebtSummary;
use App\Services\MonthSummary;
use App\Support\DueDebt;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Finance')] class extends Component {
    /**
     * @return array{balance: Money, owed_to_me: Money, i_owe: Money, net: Money}
     */
    #[Computed]
    public function figures(): array
    {
        $user = Auth::user();
        $balance = app(AccountBalances::class)->total($user);
        $debts = app(DebtSummary::class)->totals($user);

        return [
            'balance' => $balance,
            'owed_to_me' => $debts['owed_to_me'],
            'i_owe' => $debts['i_owe'],
            // What you'd have if every debt were settled today (D-041).
            'net' => $balance->add($debts['owed_to_me'])->subtract($debts['i_owe']),
        ];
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
     * @return list<DueDebt>
     */
    #[Computed]
    public function dueSoon(): array
    {
        return app(DebtSummary::class)->dueSoon(Auth::user());
    }

    /**
     * This month's in, out and top spending categories (D-069).
     *
     * @return array{month: string, in: Money, out: Money, net: Money, top: list<array{name: string, amount: Money}>}
     */
    #[Computed]
    public function month(): array
    {
        return app(MonthSummary::class)->for(Auth::user());
    }

    /**
     * The last few transactions, newest first.
     *
     * @return Collection<int, Transaction>
     */
    #[Computed]
    public function recent(): Collection
    {
        // Current ones only, like the Transactions tab (D-070).
        return Transaction::with(['account', 'toAccount', 'category'])
            ->whereNull('finance_archive_id')
            ->latest('occurred_on')
            ->latest('id')
            ->limit(5)
            ->get();
    }

    #[On('debt-paid')]
    #[On('transaction-saved')]
    public function refreshAfterPayment(): void
    {
        // Re-render with the new figures.
    }
}; ?>

@php
    $f = $this->figures;
    $today = now(auth()->user()->timezone)->toDateString();
    $cards = [
        ['label' => __('Total balance'), 'value' => $f['balance'], 'hint' => __('All your accounts'), 'test' => 'balance'],
        ['label' => __('Owed to me'), 'value' => $f['owed_to_me'], 'hint' => __('Still to collect'), 'test' => 'owed-to-me'],
        ['label' => __('I owe'), 'value' => $f['i_owe'], 'hint' => __('Still to pay'), 'test' => 'i-owe'],
        ['label' => __('Net'), 'value' => $f['net'], 'hint' => __('Balance + owed to me − I owe'), 'test' => 'net'],
    ];
@endphp

<div class="mx-auto w-full max-w-5xl space-y-6 pb-24">
    <x-finance.tabs current="finance.overview" />

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($cards as $card)
            <div class="ink-card p-4" data-test="figure-{{ $card['test'] }}">
                <flux:text class="text-sm">{{ $card['label'] }}</flux:text>
                <div @class([
                    'mt-1 text-lg font-semibold tabular-nums sm:text-xl',
                    'text-red-600 dark:text-red-400' => $card['value']->isNegative(),
                ])>{{ money($card['value']) }}</div>
                <flux:text class="mt-1 text-xs">{{ $card['hint'] }}</flux:text>
            </div>
        @endforeach
    </div>

    {{-- This month: in, out, and where it went --}}
    @php $m = $this->month; $topMax = max(1, ...array_map(fn ($c) => $c['amount']->cents(), $m['top'] ?: [['amount' => Money::zero()]])); @endphp
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="ink-card space-y-4 p-4" data-test="this-month">
            <div class="flex items-baseline justify-between gap-3">
                <flux:heading level="2">{{ __('This month') }}</flux:heading>
                <flux:text class="text-xs">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $m['month'])->format('F Y') }}</flux:text>
            </div>

            <dl class="grid grid-cols-3 gap-2 text-center">
                <div>
                    <dt class="text-xs text-muted">{{ __('In') }}</dt>
                    <dd class="font-semibold tabular-nums text-green-600 dark:text-green-400" data-test="month-in">{{ money($m['in']) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">{{ __('Out') }}</dt>
                    <dd class="font-semibold tabular-nums" data-test="month-out">{{ money($m['out']) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">{{ __('Net') }}</dt>
                    <dd @class(['font-semibold tabular-nums', 'text-red-600 dark:text-red-400' => $m['net']->isNegative()]) data-test="month-net">{{ money($m['net']) }}</dd>
                </div>
            </dl>

            @if ($m['top'] !== [])
                <div class="space-y-2" data-test="top-categories">
                    <flux:text class="text-xs font-bold uppercase tracking-wide">{{ __('Top spending') }}</flux:text>
                    @foreach ($m['top'] as $category)
                        <div class="space-y-1">
                            <div class="flex justify-between gap-3 text-sm">
                                <span class="min-w-0 truncate">{{ $category['name'] }}</span>
                                <span class="tabular-nums">{{ money($category['amount']) }}</span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-accent-soft" aria-hidden="true">
                                <div class="h-full rounded-full bg-companion" style="width: {{ max(4, (int) round($category['amount']->cents() * 100 / $topMax)) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <flux:text class="text-sm">{{ __('No spending recorded this month.') }}</flux:text>
            @endif
        </section>

        <x-today.section :title="__('Recent')" icon="clock" :empty="__('Nothing recorded yet. Tap + to record.')" :link="route('finance.transactions')" :link-label="__('All transactions')">
            @if ($this->recent->isNotEmpty())
                <ul class="divide-y divide-line" data-test="recent">
                    @foreach ($this->recent as $transaction)
                        @include('partials.finance.transaction-row', ['transaction' => $transaction])
                    @endforeach
                </ul>
            @endif
        </x-today.section>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-today.section :title="__('Accounts')" icon="wallet" :empty="__('No accounts yet.')" :link="route('finance.accounts')" :link-label="__('Manage accounts')">
            @if ($this->accounts->isNotEmpty())
                <ul class="divide-y divide-line">
                    @foreach ($this->accounts as $account)
                        @php $balance = $this->balances[$account->id] ?? Money::zero(); @endphp
                        <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                            <span class="min-w-0 truncate">{{ $account->name }}</span>
                            <span @class(['tabular-nums', 'text-red-600 dark:text-red-400' => $balance->isNegative()])>{{ money($balance) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-today.section>

        <x-today.section
            :title="__('Due soon')"
            icon="calendar"
            :summary="count($this->dueSoon) > 0 ? trans_choice(':count due|:count due', count($this->dueSoon)) : null"
            :empty="__('No debts due in the next :days days.', ['days' => auth()->user()->payments_due_days])"
            :link="route('finance.debts')"
            :link-label="__('See all debts')"
        >
            @if (count($this->dueSoon) > 0)
                @include('partials.finance.due-list', ['items' => $this->dueSoon, 'today' => $today])
            @endif
        </x-today.section>
    </div>

    <livewire:finance.record-payment />
    {{-- Fresh start (D-070) --}}
    <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 pt-2 text-sm text-muted" data-test="fresh-start-links">
        <span>{{ __('Records getting messy?') }}</span>
        <button type="button" x-on:click="Livewire.dispatch('start-fresh')" class="font-bold underline hover:text-zinc-800 dark:hover:text-white" data-test="start-fresh-button">{{ __('Start fresh…') }}</button>
        <span aria-hidden="true">·</span>
        <a href="{{ route('finance.archive') }}" wire:navigate class="font-bold underline hover:text-zinc-800 dark:hover:text-white" data-test="archive-link">{{ __('Archive') }}</a>
    </div>

    <livewire:finance.fresh-start />
    <x-finance.record-button />
</div>
