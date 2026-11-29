<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * One month's money in and out, and where it went (D-069). Read-only.
 *
 * Only income and expense count: debts and transfers are neither (DATABASE §3.2).
 * By default archived transactions count too: a fresh start resets balances, not
 * what was really spent (D-070). The Transactions tab asks for CURRENT, to match its list.
 * Sums are done in SQL, in whole centavos (rule 2). Months are the user's
 * local months, read from `occurred_on` (rule 9).
 */
class MonthSummary
{
    public const TOP = 3;

    /** Every transaction, archived or not. */
    public const ALL = 'all';

    /** Only transactions since the last fresh start. */
    public const CURRENT = 'current';

    public function __construct(private TransactionList $list) {}

    /**
     * @param  string|null  $month  "2026-11"; this month when missing or invalid
     * @param  self::ALL|self::CURRENT|int  $book  or one archive's id
     * @return array{month: string, in: Money, out: Money, net: Money, top: list<array{name: string, amount: Money}>}
     */
    public function for(User $user, ?string $month = null, string|int $book = self::ALL): array
    {
        $month = $this->list->month($user, $month);
        $start = CarbonImmutable::createFromFormat('!Y-m', $month);
        $from = $start->startOfMonth()->toDateString();
        $to = $start->endOfMonth()->toDateString();

        $inMonth = fn () => Transaction::forUser($user)
            ->whereDate('occurred_on', '>=', $from)
            ->whereDate('occurred_on', '<=', $to)
            ->when($book === self::CURRENT, fn ($q) => $q->whereNull('finance_archive_id'))
            ->when(is_int($book), fn ($q) => $q->where('finance_archive_id', $book));

        $totals = $inMonth()
            ->whereIn('type', [TransactionType::Income->value, TransactionType::Expense->value])
            ->groupBy('type')
            ->selectRaw('type, sum(amount_cents) as total')
            ->toBase()
            ->pluck('total', 'type');

        $in = Money::fromCents((int) ($totals[TransactionType::Income->value] ?? 0));
        $out = Money::fromCents((int) ($totals[TransactionType::Expense->value] ?? 0));

        $byCategory = $inMonth()
            ->where('type', TransactionType::Expense->value)
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->selectRaw('category_id, sum(amount_cents) as total')
            ->orderByDesc('total')
            ->orderBy('category_id')
            ->limit(self::TOP)
            ->toBase()
            ->pluck('total', 'category_id');

        $names = TransactionCategory::forUser($user)->whereKey($byCategory->keys())->pluck('name', 'id');

        $top = [];
        foreach ($byCategory as $categoryId => $total) {
            $top[] = ['name' => (string) ($names[$categoryId] ?? __('Other')), 'amount' => Money::fromCents((int) $total)];
        }

        return ['month' => $month, 'in' => $in, 'out' => $out, 'net' => $in->subtract($out), 'top' => $top];
    }
}
