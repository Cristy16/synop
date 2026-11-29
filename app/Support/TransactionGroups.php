<?php

namespace App\Support;

use App\Enums\TransactionType;
use App\Models\Transaction;
use Carbon\CarbonImmutable;

/**
 * Splits a page of transactions into days, each with its net (D-069). Display only.
 *
 * A day's net: money in (income, debt_in) minus money out (expense, debt_out).
 * Transfers move money between your own accounts, so they count only when one
 * account is picked: + into it, − out of it.
 */
final class TransactionGroups
{
    /**
     * @param  iterable<Transaction>  $transactions  newest first
     * @param  string  $today  the user's today, Y-m-d
     * @param  string  $account  the filtered account id; '' = all accounts
     * @return list<array{date: string, label: string, net: Money, rows: list<Transaction>}>
     */
    public static function byDay(iterable $transactions, string $today, string $account = ''): array
    {
        $yesterday = CarbonImmutable::createFromFormat('!Y-m-d', $today)->subDay()->toDateString();
        $groups = [];

        foreach ($transactions as $transaction) {
            $date = $transaction->occurred_on->toDateString();

            $groups[$date] ??= [
                'date' => $date,
                'label' => match ($date) {
                    $today => __('Today'),
                    $yesterday => __('Yesterday'),
                    default => $transaction->occurred_on->format('D, M j'),
                },
                'net' => Money::zero(),
                'rows' => [],
            ];

            $groups[$date]['rows'][] = $transaction;
            $groups[$date]['net'] = $groups[$date]['net']->add(self::signed($transaction, $account));
        }

        return array_values($groups);
    }

    /**
     * What this transaction did to the money shown: + in, − out, 0 for a transfer across all accounts.
     */
    private static function signed(Transaction $transaction, string $account): Money
    {
        $amount = $transaction->amount_cents;

        return match ($transaction->type) {
            TransactionType::Income, TransactionType::DebtIn => $amount,
            TransactionType::Expense, TransactionType::DebtOut => Money::zero()->subtract($amount),
            TransactionType::Transfer => match (true) {
                $account === '' => Money::zero(),
                (string) $transaction->to_account_id === $account => $amount,
                default => Money::zero()->subtract($amount),
            },
        };
    }
}
