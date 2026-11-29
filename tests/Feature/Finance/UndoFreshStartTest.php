<?php

use App\Actions\Finance\CreateDebt;
use App\Actions\Finance\RecordTransaction;
use App\Actions\Finance\StartFresh;
use App\Actions\Finance\UndoFreshStart;
use App\Actions\Finance\UpdateAccount;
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
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
    $this->wallet = Account::factory()->opening(100000)->create(['name' => 'Wallet']);
    $this->food = TransactionCategory::factory()->create(['name' => 'Food', 'kind' => CategoryKind::Expense]);
    $this->spend = fn (string $amount, string $on) => app(RecordTransaction::class)->handle($this->user, [
        'type' => 'expense', 'account_id' => $this->wallet->id, 'category_id' => $this->food->id, 'amount' => $amount, 'occurred_on' => $on,
    ]);
    $this->balance = fn () => app(AccountBalances::class)->of($this->wallet->fresh())->cents();
    $this->fresh = fn (array $input = []) => app(StartFresh::class)->handle($this->user, $input);
    $this->undo = fn (FinanceArchive $archive) => app(UndoFreshStart::class)->handle($this->user, $archive->fresh());
});

test('undo brings everything back as if the fresh start never happened, keeping newer records', function () {
    ($this->spend)('240', '2026-11-10');
    $dropped = app(CreateDebt::class)->handle($this->user, ['contact_id' => Contact::factory()->create(['name' => 'Ana'])->id, 'direction' => 'i_owe', 'principal' => '300', 'started_on' => '2026-11-01', 'due_on' => '2026-11-25']);

    $archive = ($this->fresh)(['amounts' => [$this->wallet->id => '900']]);
    ($this->spend)('50', '2026-11-19');
    expect(($this->balance)())->toBe(85000);

    ($this->undo)($archive);

    // 1,000 − 240 − 50, and Ana's ₱300 loan into no account changes nothing.
    expect(($this->balance)())->toBe(71000)
        ->and(FinanceArchive::count())->toBe(0)
        ->and(Transaction::whereNotNull('finance_archive_id')->count())->toBe(0)
        ->and(Transaction::count())->toBe(2)
        ->and(Debt::pluck('id')->all())->toBe([$dropped->id])
        ->and(Task::where('source_type', 'debt')->where('source_id', $dropped->id)->sole()->title)->toContain('Pay Ana');
});

test('an opening changed by hand after the fresh start keeps that change', function () {
    $archive = ($this->fresh)(['amounts' => [$this->wallet->id => '900']]);
    app(UpdateAccount::class)->handle($this->user, $this->wallet->fresh(), ['name' => 'Wallet', 'type' => 'cash', 'opening_balance' => '950']);

    ($this->undo)($archive);

    expect(($this->balance)())->toBe(105000); // 1,000 + the ₱50 found later
});

test('only the latest fresh start can be undone', function () {
    $first = ($this->fresh)();
    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00:00', 'Asia/Manila'));
    $second = ($this->fresh)();

    expect(fn () => ($this->undo)($first))->toThrow(AuthorizationException::class);

    ($this->undo)($second);
    ($this->undo)($first);

    expect(FinanceArchive::count())->toBe(0);
});

test('another user\'s fresh start can\'t be undone', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirs = app(StartFresh::class)->handle($other, []);
    $this->actingAs($this->user);

    expect(fn () => app(UndoFreshStart::class)->handle($this->user, $theirs))->toThrow(AuthorizationException::class);

    $this->actingAs($other);
    expect(FinanceArchive::count())->toBe(1);
});

test('a second undo of the same fresh start changes nothing', function () {
    $archive = ($this->fresh)(['amounts' => [$this->wallet->id => '900']]);
    $stale = $archive->fresh();

    ($this->undo)($archive);
    $after = ($this->balance)();

    // A double tap: the second call still holds the old archive object.
    app(UndoFreshStart::class)->handle($this->user, $stale);

    expect(($this->balance)())->toBe($after);
});
