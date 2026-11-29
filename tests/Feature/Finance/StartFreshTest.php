<?php

use App\Actions\Finance\CreateDebt;
use App\Actions\Finance\DeleteDebtPayment;
use App\Actions\Finance\RecordDebtPayment;
use App\Actions\Finance\RecordTransaction;
use App\Actions\Finance\StartFresh;
use App\Actions\Finance\UpdateDebt;
use App\Actions\Finance\UpdateTransaction;
use App\Actions\PersonalCare\CreateProduct;
use App\Actions\PersonalCare\UpdateProduct;
use App\Enums\CategoryKind;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Debt;
use App\Models\FinanceArchive;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Models\User;
use App\Services\AccountBalances;
use App\Services\DebtSummary;
use App\Services\MonthSummary;
use App\Services\SafeToSpend;
use App\Services\TransactionList;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));

    $this->wallet = Account::factory()->opening(100000)->create(['name' => 'Wallet']); // ₱1,000
    $this->gcash = Account::factory()->opening(50000)->create(['name' => 'GCash']);    // ₱500
    $this->food = TransactionCategory::factory()->create(['name' => 'Food', 'kind' => CategoryKind::Expense]);
    $this->spend = fn (Account $account, string $amount, string $on = '2026-11-10') => app(RecordTransaction::class)->handle($this->user, [
        'type' => 'expense', 'account_id' => $account->id, 'category_id' => $this->food->id, 'amount' => $amount, 'occurred_on' => $on,
    ]);
    $this->debt = fn (string $name, string $direction, array $extra = []) => app(CreateDebt::class)->handle($this->user, [
        'contact_id' => Contact::firstOrCreate(['name' => $name])->id, 'direction' => $direction, 'principal' => '700',
        'started_on' => '2026-11-01', 'due_on' => '2026-11-20', ...$extra,
    ]);
    $this->fresh = fn (array $input = []) => app(StartFresh::class)->handle($this->user, $input);
    $this->balance = fn (Account $account) => app(AccountBalances::class)->of($account->fresh())->cents();
});

test('balances become the real amounts typed, then move only with new records', function () {
    ($this->spend)($this->wallet, '240'); // Synop says ₱760

    $archive = ($this->fresh)(['amounts' => [$this->wallet->id => '980', $this->gcash->id => ''], 'note' => 'Lost track in October']);

    expect(($this->balance)($this->wallet))->toBe(98000)
        ->and(($this->balance)($this->gcash))->toBe(50000) // blank = keep Synop's number
        ->and($archive->note)->toBe('Lost track in October')
        ->and($archive->started_on->toDateString())->toBe('2026-11-19')
        ->and($archive->snapshot['accounts'][0])->toMatchArray(['id' => $this->wallet->id, 'opening_before' => 100000, 'balance_before' => 76000, 'real' => 98000])
        ->and($archive->snapshot['counts']['transactions'])->toBe(1);

    ($this->spend)($this->wallet, '30', '2026-11-19');
    expect(($this->balance)($this->wallet))->toBe(95000);
});

test('old transactions leave the Transactions tab but are kept in the archive', function () {
    ($this->spend)($this->wallet, '240');
    $deleted = ($this->spend)($this->wallet, '5');
    $deleted->delete();

    $archive = ($this->fresh)();

    expect(app(TransactionList::class)->for($this->user, ['month' => '2026-11'])->total())->toBe(0)
        ->and(app(TransactionList::class)->for($this->user, ['month' => '2026-11', 'archive' => $archive->id])->total())->toBe(1)
        ->and(Transaction::withTrashed()->where('finance_archive_id', $archive->id)->count())->toBe(2);
});

test('spending history still counts archived money', function () {
    ($this->spend)($this->wallet, '240');
    ($this->fresh)();

    expect(app(MonthSummary::class)->for($this->user)['out']->cents())->toBe(24000)
        ->and(app(MonthSummary::class)->for($this->user, null, MonthSummary::CURRENT)['out']->cents())->toBe(0);
});

test('kept debts carry on; unticked and paid-off debts go to the archive everywhere', function () {
    $kept = ($this->debt)('Ben', 'owed_to_me');
    $dropped = ($this->debt)('Ana', 'i_owe');
    $paid = ($this->debt)('Cy', 'owed_to_me', ['principal' => '100']);
    app(RecordDebtPayment::class)->handle($this->user, $paid, ['account_id' => $this->wallet->id, 'amount' => '100', 'paid_on' => '2026-11-05']);
    app(RecordDebtPayment::class)->handle($this->user, $kept, ['account_id' => $this->wallet->id, 'amount' => '200', 'paid_on' => '2026-11-05']);

    $archive = ($this->fresh)(['keep' => [$kept->id]]);

    expect(Debt::pluck('id')->all())->toBe([$kept->id])
        ->and(Debt::withArchived()->where('finance_archive_id', $archive->id)->pluck('id')->sort()->values()->all())->toBe([$dropped->id, $paid->id])
        ->and($kept->fresh()->remaining()->cents())->toBe(50000)
        ->and(app(DebtSummary::class)->totals($this->user)['i_owe']->cents())->toBe(0)
        ->and(app(DebtSummary::class)->totals($this->user)['owed_to_me']->cents())->toBe(50000)
        ->and(collect(app(DebtSummary::class)->dueSoon($this->user))->pluck('debt.id')->all())->toBe([$kept->id])
        ->and(app(SafeToSpend::class)->for($this->user, '2026-12-31')->owedTotal->cents())->toBe(0);

    // The kept debt keeps its reminder; the dropped one's is gone; the paid one stays ticked.
    expect(Task::where('source_type', 'debt')->where('source_id', $kept->id)->exists())->toBeTrue()
        ->and(Task::where('source_type', 'debt')->where('source_id', $dropped->id)->exists())->toBeFalse()
        ->and(Task::where('source_type', 'debt')->where('source_id', $paid->id)->sole()->isCompleted())->toBeTrue();

    // The kept debt can still be paid; the new payment changes today's balance.
    app(RecordDebtPayment::class)->handle($this->user, $kept, ['account_id' => $this->wallet->id, 'amount' => '500', 'paid_on' => '2026-11-19']);
    expect($kept->fresh()->isSettled())->toBeTrue()
        ->and(($this->balance)($this->wallet))->toBe(app(FinanceArchive::class)::sole()->snapshot['accounts'][0]['real'] + 50000);
});

test('archived records are frozen', function () {
    $old = ($this->spend)($this->wallet, '240');
    $kept = ($this->debt)('Ben', 'owed_to_me', ['account_id' => $this->wallet->id]);
    $payment = app(RecordDebtPayment::class)->handle($this->user, $kept, ['account_id' => $this->wallet->id, 'amount' => '200', 'paid_on' => '2026-11-05']);
    $dropped = ($this->debt)('Ana', 'i_owe');
    ($this->fresh)(['keep' => [$kept->id]]);
    $walletAfter = ($this->balance)($this->wallet);

    expect(fn () => app(UpdateTransaction::class)->handle($this->user, $old->fresh(), [
        'type' => 'expense', 'account_id' => $this->wallet->id, 'category_id' => $this->food->id, 'amount' => '1', 'occurred_on' => '2026-11-10',
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => app(UpdateDebt::class)->handle($this->user, Debt::withArchived()->findOrFail($dropped->id), []))
        ->toThrow(AuthorizationException::class);

    // A kept debt can be corrected, but its archived principal and old payment stay as they were.
    app(UpdateDebt::class)->handle($this->user, $kept->fresh(), [
        'contact_id' => $kept->contact_id, 'direction' => 'owed_to_me', 'principal' => '900', 'account_id' => $this->gcash->id, 'started_on' => '2026-11-01', 'due_on' => '2026-11-20',
    ]);
    app(DeleteDebtPayment::class)->handle($this->user, $payment);

    $principal = Transaction::where('source_type', 'debt')->where('source_id', $kept->id)->sole();
    expect($principal->amount_cents->cents())->toBe(70000)
        ->and($principal->account_id)->toBe($this->wallet->id)
        ->and(Transaction::where('source_type', 'debt_payment')->where('source_id', $payment->id)->sole()->trashed())->toBeFalse()
        ->and($kept->fresh()->remaining()->cents())->toBe(90000)
        ->and(($this->balance)($this->wallet))->toBe($walletAfter);
});

test('a product bought before a fresh start keeps its archived expense', function () {
    $care = TransactionCategory::factory()->create(['name' => 'Personal Care', 'kind' => CategoryKind::Expense]);
    $input = ['type' => 'skincare', 'name' => 'Serum', 'price' => '650', 'purchased_on' => '2026-11-10', 'status' => 'in_use',
        'record_expense' => true, 'account_id' => $this->wallet->id, 'category_id' => $care->id];
    $product = app(CreateProduct::class)->handle($this->user, $input);
    ($this->fresh)();

    app(UpdateProduct::class)->handle($this->user, $product->fresh(), [...$input, 'price' => '700']);

    $expense = Transaction::withTrashed()->where('source_type', 'product')->sole();
    expect($expense->amount_cents->cents())->toBe(65000)
        ->and($expense->isArchived())->toBeTrue()
        ->and(Transaction::withTrashed()->count())->toBe(1);
});

test('a bad amount or someone else\'s ids change nothing', function () {
    ($this->spend)($this->wallet, '240');

    expect(fn () => ($this->fresh)(['amounts' => [$this->wallet->id => 'lots']]))->toThrow(ValidationException::class)
        ->and(fn () => ($this->fresh)(['amounts' => [$this->wallet->id => '-5']]))->toThrow(ValidationException::class);

    $other = User::factory()->create();
    $this->actingAs($other);
    $theirAccount = Account::factory()->create();
    $theirDebt = app(CreateDebt::class)->handle($other, ['contact_id' => Contact::factory()->create()->id, 'direction' => 'owed_to_me', 'principal' => '100', 'started_on' => '2026-11-01']);
    $this->actingAs($this->user);

    expect(fn () => ($this->fresh)(['amounts' => [$theirAccount->id => '5']]))->toThrow(ValidationException::class)
        ->and(fn () => ($this->fresh)(['keep' => [$theirDebt->id]]))->toThrow(ValidationException::class);

    expect(FinanceArchive::count())->toBe(0)
        ->and(Transaction::whereNotNull('finance_archive_id')->count())->toBe(0)
        ->and(($this->balance)($this->wallet))->toBe(76000);
});

test('another user\'s records are never archived', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirs = Account::factory()->opening(10000)->create();
    $theirTx = Transaction::factory()->create(['account_id' => $theirs->id]);
    $theirDebt = app(CreateDebt::class)->handle($other, ['contact_id' => Contact::factory()->create()->id, 'direction' => 'owed_to_me', 'principal' => '100', 'started_on' => '2026-11-01']);
    $this->actingAs($this->user);

    ($this->fresh)();

    $this->actingAs($other);
    expect($theirTx->fresh()->finance_archive_id)->toBeNull()
        ->and($theirDebt->fresh()->finance_archive_id)->toBeNull()
        ->and($theirs->fresh()->opening_balance_cents->cents())->toBe(10000)
        ->and(FinanceArchive::count())->toBe(0);
});

test('an amount that isn\'t text is a validation error, not a crash', function () {
    expect(fn () => ($this->fresh)(['amounts' => [$this->wallet->id => ['5']]]))->toThrow(ValidationException::class);
    expect(FinanceArchive::count())->toBe(0);
});

test('a deleted debt is archived too, so restoring it can\'t bring it back as current', function () {
    $gone = ($this->debt)('Ben', 'owed_to_me');
    $gone->delete();

    $archive = ($this->fresh)();

    expect(Debt::withArchived()->withTrashed()->find($gone->id)->finance_archive_id)->toBe($archive->id)
        ->and($archive->snapshot['counts']['debts'])->toBe(0);
});
