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
    // The three smaller figures under the balance (D-071).
    $smaller = [
        ['label' => __('Owed to me'), 'value' => $f['owed_to_me'], 'test' => 'owed-to-me'],
        ['label' => __('I owe'), 'value' => $f['i_owe'], 'test' => 'i-owe'],
        ['label' => __('Net'), 'value' => $f['net'], 'test' => 'net', 'hint' => __('Balance + owed to me − I owe')],
    ];
@endphp

<div class="mx-auto w-full max-w-5xl space-y-6 pb-24">
    <x-finance.tabs current="finance.overview" />

    {{-- The balance first, big; the rest under it --}}
    <section class="ink-card p-5 sm:p-6">
        <div data-test="figure-balance">
            <flux:text class="text-sm">{{ __('Total balance') }}</flux:text>
            <div @class([
                'mt-1 text-4xl font-black tabular-nums sm:text-5xl',
                'text-red-600 dark:text-red-400' => $f['balance']->isNegative(),
            ])>{{ money($f['balance']) }}</div>
            <flux:text class="mt-1 text-xs">{{ __('All your accounts') }}</flux:text>
        </div>

        <dl class="mt-5 grid grid-cols-3 gap-3 border-t border-line pt-4">
            @foreach ($smaller as $figure)
                <div data-test="figure-{{ $figure['test'] }}" @isset($figure['hint']) title="{{ $figure['hint'] }}" @endisset>
                    <dt class="text-xs text-muted">{{ $figure['label'] }}</dt>
                    <dd @class([
                        'mt-0.5 font-bold tabular-nums sm:text-lg',
                        'text-red-600 dark:text-red-400' => $figure['value']->isNegative(),
                    ])>{{ money($figure['value']) }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    {{-- Two columns that stack independently, so no card stretches to match its neighbour:
         summaries on the left (this month, accounts), lists on the right (recent, due soon). --}}
    @php
        $m = $this->month;
        $topMax = max(1, ...array_map(fn ($c) => $c['amount']->cents(), $m['top'] ?: [['amount' => Money::zero()]]));
        $monthFigures = [
            ['label' => __('In'), 'value' => $m['in'], 'test' => 'month-in', 'green' => true],
            ['label' => __('Out'), 'value' => $m['out'], 'test' => 'month-out', 'green' => false],
            ['label' => __('Net'), 'value' => $m['net'], 'test' => 'month-net', 'green' => false],
        ];
    @endphp
    <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
        <div class="space-y-4">
            <x-today.section
                :title="__('This month')"
                icon="chart-bar"
                :summary="\Carbon\CarbonImmutable::createFromFormat('!Y-m', $m['month'])->format('F Y')"
                data-test="this-month"
            >
                <div class="space-y-4 px-4 pt-1 pb-4">
                    <dl class="grid grid-cols-3 gap-3">
                        @foreach ($monthFigures as $figure)
                            <div>
                                <dt class="text-xs text-muted">{{ $figure['label'] }}</dt>
                                <dd @class([
                                    'mt-0.5 font-bold tabular-nums sm:text-lg',
                                    'text-green-600 dark:text-green-400' => $figure['green'] && ! $figure['value']->isZero(),
                                    'text-red-600 dark:text-red-400' => $figure['value']->isNegative(),
                                ]) data-test="{{ $figure['test'] }}">{{ money($figure['value']) }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    @if ($m['top'] !== [])
                        <div class="space-y-2.5 border-t border-line pt-4" data-test="top-categories">
                            <p class="ink-eyebrow">{{ __('Top spending') }}</p>
                            @foreach ($m['top'] as $category)
                                <div class="space-y-1">
                                    <div class="flex justify-between gap-3 text-sm">
                                        <span class="min-w-0 truncate font-bold">{{ $category['name'] }}</span>
                                        <span class="font-medium tabular-nums">{{ money($category['amount']) }}</span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-accent-soft" aria-hidden="true">
                                        <div class="h-full rounded-full bg-companion" style="width: {{ max(4, (int) round($category['amount']->cents() * 100 / $topMax)) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <flux:text class="border-t border-line pt-4 text-sm">{{ __('No spending recorded this month.') }}</flux:text>
                    @endif
                </div>
            </x-today.section>

            <x-today.section :title="__('Accounts')" icon="wallet" :empty="__('No accounts yet.')" :link="route('finance.accounts')" :link-label="__('Manage accounts')">
                @if ($this->accounts->isNotEmpty())
                    <ul class="divide-y divide-line">
                        @foreach ($this->accounts as $account)
                            @php $balance = $this->balances[$account->id] ?? Money::zero(); @endphp
                            <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                <span class="min-w-0 truncate font-bold">{{ $account->name }}</span>
                                <span @class(['shrink-0 font-medium tabular-nums', 'text-red-600 dark:text-red-400' => $balance->isNegative()])>{{ money($balance) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-today.section>
        </div>

        <div class="space-y-4">
            <x-today.section :title="__('Recent')" icon="clock" :empty="__('Nothing recorded yet. Tap + to record.')" :link="route('finance.transactions')" :link-label="__('All transactions')">
                @if ($this->recent->isNotEmpty())
                    <ul class="divide-y divide-line" data-test="recent">
                        @foreach ($this->recent as $transaction)
                            @include('partials.finance.transaction-row', ['transaction' => $transaction])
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
    </div>

    <livewire:finance.record-payment />
    <x-finance.record-button />
</div>
