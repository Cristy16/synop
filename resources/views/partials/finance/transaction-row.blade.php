{{--
    One transaction line, shared by the Overview's Recent list and the Transactions tab.
    Expects: $transaction; optional $account (the filtered account id, '' = all),
    which decides whether a transfer shows as money in or out; optional $showDate;
    optional $readonly (archived rows, D-070). Tapping it opens the Record window (D-069).
--}}
@php
    use App\Enums\TransactionType;

    $account ??= '';
    $readonly ??= false;
    $in = in_array($transaction->type, [TransactionType::Income, TransactionType::DebtIn], true)
        || ($transaction->type === TransactionType::Transfer && $account !== '' && (string) $transaction->to_account_id === $account);
    $sign = $transaction->type === TransactionType::Transfer && $account === '' ? '' : ($in ? '+' : '−');
@endphp

<li wire:key="transaction-{{ $transaction->id }}">
    @if ($readonly)
    <div class="flex w-full items-start gap-3 px-4 py-3">
    @else
    <button type="button" wire:click="$dispatch('edit-transaction', { id: {{ $transaction->id }} })" class="flex w-full items-start gap-3 px-4 py-3 text-start">
    @endif
        <div class="min-w-0 flex-1">
            <span class="block break-words text-sm font-bold">
                @if ($transaction->type === TransactionType::Transfer)
                    {{ $transaction->account->name }} → {{ $transaction->toAccount?->name }}
                @else
                    {{ $transaction->category?->name ?? __($transaction->type->label()) }}
                @endif
            </span>
            <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted">
                @if ($showDate ?? true)
                    <span>{{ $transaction->occurred_on->format('D, M j') }}</span>
                @endif
                @if ($transaction->type !== TransactionType::Transfer)
                    <span>@if ($showDate ?? true)· @endif{{ $transaction->account->name }}</span>
                @endif
                @if ($transaction->note)
                    <span class="break-words">· {{ $transaction->note }}</span>
                @endif
                @if ($transaction->hasSource())
                    <span class="ink-chip px-2! py-0! text-[11px]! text-muted" data-test="source-tag">{{ match ($transaction->source_type) { 'product' => __('From product'), 'want' => __('From want'), default => __('From debt') } }}</span>
                @endif
            </span>
        </div>
        <span @class([
            'shrink-0 tabular-nums text-sm font-medium',
            'text-green-600 dark:text-green-400' => $sign === '+',
        ])>{{ $sign }}{{ money($transaction->amount_cents) }}</span>
    @if ($readonly)
    </div>
    @else
    </button>
    @endif
</li>
