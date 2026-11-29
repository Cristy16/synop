<?php

namespace App\Actions\Finance;

use App\Enums\DebtStatus;
use App\Models\Account;
use App\Models\Debt;
use App\Models\FinanceArchive;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountBalances;
use App\Services\DebtSummary;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Fresh start (D-070): when records have drifted from real life, move them into
 * an archive and begin again from what's really in each account.
 *
 * - Every current transaction (deleted ones too) is stamped with the new archive.
 * - Paid-off debts, and unpaid ones the user didn't keep, are archived, with their
 *   tasks removed (DebtBookkeeping owns debt tasks, D-041; undo brings them back).
 * - Each account's opening balance becomes the real amount typed (never below zero),
 *   so its balance is that amount plus whatever is recorded from now on.
 *
 * All in one database transaction (rule 12). UndoFreshStart reverses the latest one.
 */
class StartFresh
{
    public function __construct(
        private AccountBalances $balances,
        private DebtSummary $debts,
        private DebtBookkeeping $books,
    ) {}

    /**
     * `amounts`: the real amount per account id, as text (blank = keep Synop's number).
     * `keep`: ids of unpaid debts that carry on.
     *
     * @param  array{amounts?: array<int|string, string|null>, keep?: list<int|string>, note?: string|null}  $input
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $input): FinanceArchive
    {
        $amounts = is_array($input['amounts'] ?? null) ? $input['amounts'] : [];

        $validated = Validator::make([
            'amounts' => $amounts,
            'accounts' => array_map('intval', array_keys($amounts)),
            'keep' => $input['keep'] ?? [],
            'note' => $input['note'] ?? null,
        ], [
            // Each amount is text, checked before parsing.
            'amounts' => ['array'],
            'amounts.*' => ['nullable', 'string', 'max:20'],
            // Only the user's own records (rule 10).
            'accounts' => ['array'],
            'accounts.*' => ['integer', Rule::exists('accounts', 'id')->where('user_id', $user->id)->whereNull('deleted_at')],
            'keep' => ['array'],
            'keep.*' => ['integer', Rule::exists('debts', 'id')->where('user_id', $user->id)
                ->where('status', DebtStatus::Open->value)->whereNull('finance_archive_id')->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'accounts.*.exists' => __('One of these accounts isn\'t yours.'),
            'keep.*.exists' => __('One of these debts can\'t be kept.'),
        ])->validate();

        // Parse every amount before touching anything (rule 13).
        $real = [];
        foreach ($amounts as $accountId => $text) {
            $text = trim((string) $text);
            if ($text !== '') {
                try {
                    $real[(int) $accountId] = Money::parse($text);
                } catch (InvalidArgumentException) {
                    throw ValidationException::withMessages(["amounts.{$accountId}" => __('Enter an amount like 1,500.00.')]);
                }
            }
        }

        $keep = array_map('intval', $validated['keep']);

        return DB::transaction(function () use ($user, $real, $keep, $validated) {
            $accounts = Account::forUser($user)->orderBy('id')->lockForUpdate()->get();
            $before = $this->balances->forUser($user);
            $debtTotals = $this->debts->totals($user);

            $rows = [];
            $totals = ['balance_before' => 0, 'real' => 0, 'owed_to_me' => $debtTotals['owed_to_me']->cents(), 'i_owe' => $debtTotals['i_owe']->cents()];

            foreach ($accounts as $account) {
                $balance = $before[$account->id] ?? Money::zero();
                $now = $real[$account->id] ?? $balance;

                // Accounts never start below zero (owner's choice, D-070). This also
                // catches an overspent account left at Synop's own negative number.
                if ($now->isNegative()) {
                    throw ValidationException::withMessages(["amounts.{$account->id}" => __(
                        ':account can\'t start below :zero. Type what\'s really in it now.',
                        ['account' => $account->name, 'zero' => Money::zero()->format($user->currency)],
                    )]);
                }

                $rows[] = [
                    'id' => $account->id,
                    'name' => $account->name,
                    'opening_before' => $account->opening_balance_cents->cents(),
                    'balance_before' => $balance->cents(),
                    'real' => $now->cents(),
                ];
                $totals['balance_before'] += $balance->cents();
                $totals['real'] += $now->cents();
            }

            $archive = new FinanceArchive;
            $archive->user_id = $user->id;
            $archive->setAttribute('started_on', now($user->timezone)->toDateString());
            $archive->note = $validated['note'] ?? null;
            $archive->snapshot = ['accounts' => $rows, 'totals' => $totals, 'counts' => ['transactions' => 0, 'debts' => 0]];
            $archive->save();

            // Deleted ones too, so a later restore can't bring an old row back into the balances.
            $archivedTransactions = Transaction::forUser($user)->withTrashed()
                ->whereNull('finance_archive_id')
                ->update(['finance_archive_id' => $archive->id]);

            // Deleted debts too, like transactions: a later restore can't bring one back
            // as current while its money rows sit in the archive.
            $debts = Debt::forUser($user)->withTrashed()
                ->where(fn ($q) => $q->where('status', DebtStatus::Settled->value)->orWhereNotIn('id', $keep))
                ->get();

            foreach ($debts as $debt) {
                Debt::forUser($user)->withTrashed()->whereKey($debt->id)->update(['finance_archive_id' => $archive->id]);
                $debt->finance_archive_id = $archive->id;
                $this->books->syncTask($debt);
            }

            // Nothing is current any more, so each balance is now exactly its opening.
            foreach ($accounts as $account) {
                $account->opening_balance_cents = $real[$account->id] ?? $before[$account->id] ?? Money::zero();
                $account->save();
            }

            $archive->snapshot = [...$archive->snapshot, 'counts' => ['transactions' => $archivedTransactions, 'debts' => $debts->reject(fn (Debt $debt) => $debt->trashed())->count()]];
            $archive->save();

            return $archive;
        });
    }
}
