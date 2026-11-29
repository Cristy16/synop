<?php

namespace App\Actions\Finance;

use App\Actions\PersonalCare\ProductBookkeeping;
use App\Actions\Wants\WantBookkeeping;
use App\Enums\WantStatus;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\FinanceArchive;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Want;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Undo the user's latest fresh start (D-070): its transactions and debts come
 * back, debt reminders return, and each account's opening goes back to what it was.
 *
 * Anything recorded after the fresh start stays. An opening changed by hand since
 * then keeps that change: new opening = opening now − real amount + opening before.
 *
 * While archived, money rows were frozen, so whatever happened to their sources
 * since is applied now: a debt, payment or product deleted after the fresh start
 * takes its transaction with it (same moment, so Restore still pairs them), a
 * want un-bought or bought again keeps only its current expense, and edited debts
 * and products bring their transaction in step. So every balance ends up as if the
 * fresh start never happened. One database transaction (rule 12).
 */
class UndoFreshStart
{
    public function __construct(
        private DebtBookkeeping $debts,
        private ProductBookkeeping $products,
        private WantBookkeeping $wants,
    ) {}

    /**
     * @throws AuthorizationException when it isn't the user's, or isn't their latest
     * @throws ValidationException when an account would start below zero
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

            $this->restoreOpenings($user, $archive);

            $transactionIds = Transaction::forUser($user)->withTrashed()->where('finance_archive_id', $archive->id)->pluck('id');
            Transaction::forUser($user)->withTrashed()->whereKey($transactionIds)->update(['finance_archive_id' => null]);

            $debtIds = Debt::forUser($user)->withArchived()->withTrashed()->where('finance_archive_id', $archive->id)->pluck('id');
            Debt::forUser($user)->withArchived()->withTrashed()->whereKey($debtIds)->update(['finance_archive_id' => null]);

            // A contact deleted while their debt was archived: hide the debt with them,
            // at the contact's moment, so RestoreContact brings both back.
            foreach (Debt::forUser($user)->whereKey($debtIds)->get() as $debt) {
                $contact = Contact::forUser($user)->withTrashed()->find($debt->contact_id);

                if ($contact?->trashed()) {
                    $this->debts->hide($debt, $contact->deleted_at);
                }
            }

            foreach (Transaction::forUser($user)->whereKey($transactionIds)->whereNotNull('source_type')->get() as $transaction) {
                $this->catchUp($user, $transaction);
            }

            foreach (Debt::forUser($user)->withTrashed()->whereKey($debtIds)->get() as $debt) {
                $this->debts->syncTask($debt);
            }

            $archive->delete();
        });
    }

    /**
     * @throws ValidationException
     */
    private function restoreOpenings(User $user, FinanceArchive $archive): void
    {
        foreach ($archive->snapshot['accounts'] as $row) {
            // Deleted since? Its opening still comes back, for a later restore.
            $account = Account::forUser($user)->withTrashed()->lockForUpdate()->find($row['id']);

            if ($account === null) {
                continue;
            }

            $opening = $account->opening_balance_cents
                ->subtract(Money::fromCents($row['real']))
                ->add(Money::fromCents($row['opening_before']));

            // Openings never go below zero (owner's choice, D-070).
            if ($opening->isNegative()) {
                throw ValidationException::withMessages(['undo' => __(
                    'Undo would put :account\'s starting amount below :zero, because it was lowered after the fresh start. Raise it on the Accounts tab first.',
                    ['account' => $account->name, 'zero' => Money::zero()->format($user->currency)],
                )]);
            }

            $account->opening_balance_cents = $opening;
            $account->save();
        }
    }

    /**
     * Apply to one formerly archived transaction what happened to its source since.
     */
    private function catchUp(User $user, Transaction $transaction): void
    {
        $id = (int) $transaction->source_id;

        $goneAt = match ($transaction->source_type) {
            'debt' => $this->deletedAt(Debt::forUser($user)->withTrashed()->find($id)),
            'debt_payment' => $this->deletedAt(DebtPayment::forUser($user)->withTrashed()->find($id)),
            'product' => $this->deletedAt(Product::forUser($user)->withTrashed()->find($id)),
            'want' => $this->wantGone($user, $transaction),
            default => false,
        };

        if ($goneAt !== false) {
            Transaction::forUser($user)->whereKey($transaction->id)->update(['deleted_at' => $goneAt ?? now()->startOfSecond()]);

            return;
        }

        // Still there: bring the transaction in step with any edits made since.
        match ($transaction->source_type) {
            'debt' => $this->debts->syncPrincipal(Debt::forUser($user)->findOrFail($id)),
            'product' => $this->products->syncExpense(Product::forUser($user)->findOrFail($id), [
                'account_id' => $transaction->account_id,
                'category_id' => (int) $transaction->category_id,
            ]),
            'want' => $this->wants->keepInStep(Want::forUser($user)->findOrFail($id)),
            default => null,
        };
    }

    /**
     * false = the source is still there; otherwise when it went (null = gone for good).
     */
    private function deletedAt(Debt|DebtPayment|Product|null $source): mixed
    {
        if ($source === null) {
            return null;
        }

        return $source->trashed() ? $source->deleted_at : false;
    }

    /**
     * A want's old expense goes when the want is gone, no longer bought, or was
     * bought again since (the newer expense is the real one).
     */
    private function wantGone(User $user, Transaction $transaction): mixed
    {
        $want = Want::forUser($user)->find($transaction->source_id);

        $newer = Transaction::forUser($user)
            ->where('source_type', 'want')
            ->where('source_id', $transaction->source_id)
            ->where('id', '>', $transaction->id)
            ->exists();

        return $want === null || $want->status !== WantStatus::Bought || $newer ? null : false;
    }
}
