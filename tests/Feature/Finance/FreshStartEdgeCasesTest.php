<?php

use App\Actions\Finance\CreateDebt;
use App\Actions\Finance\DeleteContact;
use App\Actions\Finance\DeleteDebt;
use App\Actions\Finance\DeleteDebtPayment;
use App\Actions\Finance\RecordDebtPayment;
use App\Actions\Finance\RecordTransaction;
use App\Actions\Finance\RestoreContact;
use App\Actions\Finance\StartFresh;
use App\Actions\Finance\UndoFreshStart;
use App\Actions\Finance\UpdateAccount;
use App\Actions\Finance\UpdateDebt;
use App\Actions\PersonalCare\CreateProduct;
use App\Actions\PersonalCare\DeleteProduct;
use App\Actions\Wants\ChangeWantStatus;
use App\Actions\Wants\CreateWant;
use App\Actions\Wants\DeleteWant;
use App\Actions\Wants\MarkWantBought;
use App\Enums\CategoryKind;
use App\Enums\WantStatus;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Debt;
use App\Models\FinanceArchive;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Models\User;
use App\Models\Want;
use App\Services\AccountBalances;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * The cases the Phase 12 review found (D-070): things deleted, re-bought or
 * edited while their money rows were archived, then undone.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
    $this->wallet = Account::factory()->opening(100000)->create(['name' => 'Wallet']);
    $this->food = TransactionCategory::factory()->create(['name' => 'Food', 'kind' => CategoryKind::Expense]);
    $this->balance = fn () => app(AccountBalances::class)->of($this->wallet->fresh())->cents();
    $this->fresh = fn (array $input = []) => app(StartFresh::class)->handle($this->user, $input);
    $this->undo = fn () => app(UndoFreshStart::class)->handle($this->user, FinanceArchive::latest('id')->firstOrFail());
    $this->debt = fn (string $name, array $extra = []) => app(CreateDebt::class)->handle($this->user, [
        'contact_id' => Contact::firstOrCreate(['name' => $name])->id, 'direction' => 'owed_to_me', 'principal' => '700',
        'account_id' => $this->wallet->id, 'started_on' => '2026-11-01', 'due_on' => '2026-11-25', ...$extra,
    ]);
});

// Undo after deleting things

test('a payment deleted after the fresh start stays out of the balance after undo', function () {
    $debt = ($this->debt)('Ben');
    $payment = app(RecordDebtPayment::class)->handle($this->user, $debt, ['account_id' => $this->wallet->id, 'amount' => '200', 'paid_on' => '2026-11-05']);
    $withPayment = ($this->balance)(); // 1,000 − 700 + 200 = 500
    ($this->fresh)(['keep' => [$debt->id]]);

    app(DeleteDebtPayment::class)->handle($this->user, $payment);
    ($this->undo)();

    expect(($this->balance)())->toBe($withPayment - 20000)
        ->and(Transaction::where('source_type', 'debt_payment')->count())->toBe(0)
        ->and($debt->fresh()->remaining()->cents())->toBe(70000);
});

test('a kept debt deleted after the fresh start takes its money rows with it on undo, and Restore still pairs them', function () {
    $debt = ($this->debt)('Ben');
    app(RecordDebtPayment::class)->handle($this->user, $debt, ['account_id' => $this->wallet->id, 'amount' => '200', 'paid_on' => '2026-11-05']);
    ($this->fresh)(['keep' => [$debt->id]]);

    app(DeleteDebt::class)->handle($this->user, $debt->fresh());
    ($this->undo)();

    $debtAt = Debt::withTrashed()->find($debt->id)->deleted_at;
    expect(($this->balance)())->toBe(100000)
        ->and(Transaction::count())->toBe(0)
        ->and(Transaction::onlyTrashed()->pluck('deleted_at')->every(fn ($at) => $at->equalTo($debtAt)))->toBeTrue();
});

test('an edited kept debt brings its principal in step on undo', function () {
    $debt = ($this->debt)('Ben');
    ($this->fresh)(['keep' => [$debt->id]]);

    app(UpdateDebt::class)->handle($this->user, $debt->fresh(), [
        'contact_id' => $debt->contact_id, 'direction' => 'owed_to_me', 'principal' => '900', 'account_id' => $this->wallet->id, 'started_on' => '2026-11-01', 'due_on' => '2026-11-25',
    ]);
    ($this->undo)();

    expect(Transaction::where('source_type', 'debt')->sole()->amount_cents->cents())->toBe(90000)
        ->and(($this->balance)())->toBe(10000);
});

test('a product deleted with its money put back stays out after undo', function () {
    $product = app(CreateProduct::class)->handle($this->user, ['type' => 'skincare', 'name' => 'Serum', 'price' => '650', 'purchased_on' => '2026-11-10',
        'status' => 'in_use', 'record_expense' => true, 'account_id' => $this->wallet->id, 'category_id' => $this->food->id]);
    ($this->fresh)();

    app(DeleteProduct::class)->handle($this->user, $product->fresh(), putMoneyBack: true);
    ($this->undo)();

    expect(($this->balance)())->toBe(100000)
        ->and(Transaction::count())->toBe(0);
});

test('a product deleted but its expense kept stays as a normal expense after undo', function () {
    $product = app(CreateProduct::class)->handle($this->user, ['type' => 'skincare', 'name' => 'Serum', 'price' => '650', 'purchased_on' => '2026-11-10',
        'status' => 'in_use', 'record_expense' => true, 'account_id' => $this->wallet->id, 'category_id' => $this->food->id]);
    ($this->fresh)();

    app(DeleteProduct::class)->handle($this->user, $product->fresh(), putMoneyBack: false);
    ($this->undo)();

    $expense = Transaction::sole();
    expect($expense->source_type)->toBeNull()
        ->and(($this->balance)())->toBe(35000);
});

// Wants

test('a want bought again after the fresh start records a new, current expense', function () {
    $want = app(CreateWant::class)->handle($this->user, ['title' => 'Headphones', 'price' => '150']);
    $buy = fn () => app(MarkWantBought::class)->handle($this->user, $want->fresh(), ['bought_on' => '2026-11-10', 'record_expense' => true, 'account_id' => $this->wallet->id, 'category_id' => $this->food->id]);
    $buy();
    ($this->fresh)(['amounts' => [$this->wallet->id => '850']]);

    app(ChangeWantStatus::class)->handle($this->user, $want->fresh(), WantStatus::Wanted);
    $buy();

    expect(Transaction::where('source_type', 'want')->whereNull('finance_archive_id')->count())->toBe(1)
        ->and(Transaction::where('source_type', 'want')->whereNotNull('finance_archive_id')->count())->toBe(1)
        ->and(($this->balance)())->toBe(70000);

    // Undo keeps only the newer expense: 1,000 − 150, not − 300.
    ($this->undo)();
    expect(Transaction::where('source_type', 'want')->count())->toBe(1)
        ->and(($this->balance)())->toBe(85000);
});

test('a want deleted with its money put back stays out after undo', function () {
    $want = app(CreateWant::class)->handle($this->user, ['title' => 'Headphones', 'price' => '150']);
    app(MarkWantBought::class)->handle($this->user, $want, ['bought_on' => '2026-11-10', 'record_expense' => true, 'account_id' => $this->wallet->id, 'category_id' => $this->food->id]);
    ($this->fresh)();

    app(DeleteWant::class)->handle($this->user, $want->fresh(), putMoneyBack: true);
    ($this->undo)();

    expect(Want::count())->toBe(0)
        ->and(Transaction::count())->toBe(0)
        ->and(($this->balance)())->toBe(100000);
});

// Contacts

test('a contact deleted while their debt was archived keeps it hidden after undo, and Restore brings both back', function () {
    $ana = Contact::create(['name' => 'Ana']);
    $debt = ($this->debt)('Ana');
    ($this->fresh)(); // Ana's debt is unticked, so archived

    app(DeleteContact::class)->handle($this->user, $ana->fresh());
    ($this->undo)();

    expect(Debt::find($debt->id))->toBeNull()
        ->and(Task::where('source_type', 'debt')->where('source_id', $debt->id)->exists())->toBeFalse()
        ->and(($this->balance)())->toBe(100000);

    app(RestoreContact::class)->handle($this->user, Contact::onlyTrashed()->findOrFail($ana->id));

    expect(Debt::find($debt->id))->not->toBeNull()
        ->and(($this->balance)())->toBe(30000)
        ->and(Task::where('source_type', 'debt')->where('source_id', $debt->id)->exists())->toBeTrue();
});

// Zero minimum

test('an overspent account must be given a real amount of zero or more', function () {
    app(RecordTransaction::class)->handle($this->user, ['type' => 'expense', 'account_id' => $this->wallet->id, 'category_id' => $this->food->id, 'amount' => '1,500', 'occurred_on' => '2026-11-10']);

    expect(fn () => ($this->fresh)())->toThrow(ValidationException::class, 'Wallet can\'t start below ₱0.00')
        ->and(fn () => ($this->fresh)(['amounts' => [$this->wallet->id => '-500']]))->toThrow(ValidationException::class);

    ($this->fresh)(['amounts' => [$this->wallet->id => '0']]);
    expect(($this->balance)())->toBe(0);
});

test('undo stops when an account would start below zero', function () {
    ($this->fresh)(['amounts' => [$this->wallet->id => '1,500']]); // raised by 500
    app(UpdateAccount::class)->handle($this->user, $this->wallet->fresh(), ['name' => 'Wallet', 'type' => 'cash', 'opening_balance' => '100']);

    // 100 − 1,500 + 1,000 = −400.
    expect(fn () => ($this->undo)())->toThrow(ValidationException::class, 'below');
    expect(FinanceArchive::count())->toBe(1)
        ->and(($this->balance)())->toBe(10000);
});

test('the archive page shows why an undo was refused', function () {
    ($this->fresh)(['amounts' => [$this->wallet->id => '1,500']]);
    app(UpdateAccount::class)->handle($this->user, $this->wallet->fresh(), ['name' => 'Wallet', 'type' => 'cash', 'opening_balance' => '100']);

    Livewire::test('pages::finance.archive')
        ->call('undo')
        ->assertHasErrors('undo');
});

// Smaller things

test('the Overview\'s Recent list leaves archived transactions out', function () {
    app(RecordTransaction::class)->handle($this->user, ['type' => 'expense', 'account_id' => $this->wallet->id, 'category_id' => $this->food->id, 'amount' => '240', 'occurred_on' => '2026-11-10', 'note' => 'Old groceries']);
    ($this->fresh)();

    Livewire::test('pages::finance.overview')->assertDontSee('Old groceries')->assertDontSeeHtml('data-test="recent"');
});

test('archived paid-off debts lose their ticked task, and undo brings it back', function () {
    $debt = ($this->debt)('Ben', ['principal' => '100']);
    app(RecordDebtPayment::class)->handle($this->user, $debt, ['account_id' => $this->wallet->id, 'amount' => '100', 'paid_on' => '2026-11-05']);
    ($this->fresh)();

    expect(Task::where('source_type', 'debt')->exists())->toBeFalse();

    ($this->undo)();
    expect(Task::where('source_type', 'debt')->sole()->isCompleted())->toBeTrue();
});

test('two fresh starts on the same day: only the second is the latest', function () {
    $first = ($this->fresh)();
    $second = ($this->fresh)();

    expect($first->isLatest())->toBeFalse()
        ->and($second->isLatest())->toBeTrue();
});

test('a user with a fresh start can delete their account', function () {
    app(RecordTransaction::class)->handle($this->user, ['type' => 'expense', 'account_id' => $this->wallet->id, 'category_id' => $this->food->id, 'amount' => '240', 'occurred_on' => '2026-11-10']);
    ($this->debt)('Ben');
    ($this->fresh)();

    $this->user->delete();

    expect(FinanceArchive::withoutGlobalScopes()->count())->toBe(0)
        ->and(Transaction::withoutGlobalScopes()->withTrashed()->count())->toBe(0);
});
