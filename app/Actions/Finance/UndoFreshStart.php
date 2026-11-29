<?php

namespace App\Actions\Finance;

use App\Models\Account;
use App\Models\Debt;
use App\Models\FinanceArchive;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Undo the user's latest fresh start (D-070): its transactions and debts come
 * back, debt reminders return, and each account's opening goes back to what it was.
 *
 * Anything recorded after the fresh start stays. An opening changed by hand since
 * then keeps that change: new opening = opening now − real amount + opening before.
 * So every balance ends up as if the fresh start never happened. One transaction (rule 12).
 */
class UndoFreshStart
{
    public function __construct(private DebtBookkeeping $books) {}

    /**
     * @throws AuthorizationException when it isn't the user's, or isn't their latest
     */
    public function handle(User $user, FinanceArchive $archive): void
    {
        Gate::forUser($user)->authorize('delete', $archive);

        DB::transaction(function () use ($user, $archive) {
            // Lock and check again: a double tap must not undo twice (it would
            // shift every opening a second time).
            $archive = FinanceArchive::forUser($user)->lockForUpdate()->find($archive->id);

            if ($archive === null || ! $archive->isLatest()) {
                return;
            }

            foreach ($archive->snapshot['accounts'] as $row) {
                // Deleted since? Its opening still comes back, for a later restore.
                $account = Account::forUser($user)->withTrashed()->lockForUpdate()->find($row['id']);

                if ($account !== null) {
                    $account->opening_balance_cents = $account->opening_balance_cents
                        ->subtract(Money::fromCents($row['real']))
                        ->add(Money::fromCents($row['opening_before']));
                    $account->save();
                }
            }

            Transaction::forUser($user)->withTrashed()
                ->where('finance_archive_id', $archive->id)
                ->update(['finance_archive_id' => null]);

            $debts = Debt::forUser($user)->withArchived()->withTrashed()
                ->where('finance_archive_id', $archive->id)
                ->get();

            Debt::forUser($user)->withArchived()->withTrashed()
                ->where('finance_archive_id', $archive->id)
                ->update(['finance_archive_id' => null]);

            foreach ($debts as $debt) {
                $debt->finance_archive_id = null;
                $this->books->syncTask($debt);
            }

            $archive->delete();
        });
    }
}
