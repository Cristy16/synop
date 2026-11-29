<?php

use App\Actions\Finance\CreateDebt;
use App\Enums\CategoryKind;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    // 00:30 in Manila is still the 18th in UTC: "today" must follow the user (rule 9).
    $this->travelTo(CarbonImmutable::parse('2026-11-19 00:30:00', 'Asia/Manila'));
    $this->wallet = Account::factory()->opening(100000)->create(['name' => 'Wallet']);
    $this->food = TransactionCategory::factory()->create(['name' => 'Food', 'kind' => CategoryKind::Expense]);
});

test('every Finance page has the + button and the Record window', function (string $route) {
    $this->get(route($route))
        ->assertOk()
        ->assertSee('data-test="record-fab"', false)
        ->assertSeeLivewire('finance.record-transaction');
})->with(['finance.overview', 'finance.accounts', 'finance.transactions', 'finance.debts']);

test('the + opens a new expense, due today, on the first account', function () {
    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->assertSet('editingId', null)
        ->assertSet('type', 'expense')
        ->assertSet('occurred_on', '2026-11-19')
        ->assertSet('account_id', (string) $this->wallet->id)
        ->assertSee('Wallet')
        ->assertSee('₱1,000.00');
});

test('an expense is recorded with the chips, edited and deleted', function () {
    $page = Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->call('setDate', 'yesterday')
        ->set('category_id', (string) $this->food->id)
        ->set('amount', '250.75')
        ->set('note', 'Lunch')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('transaction-saved');

    $transaction = Transaction::sole();
    expect($transaction->amount_cents->cents())->toBe(25075)
        ->and($transaction->occurred_on->toDateString())->toBe('2026-11-18')
        ->and($transaction->category_id)->toBe($this->food->id);

    $page->call('edit', $transaction->id)
        ->assertSet('amount', '250.75')
        ->assertSet('pickDate', false)
        ->set('amount', '300')
        ->call('save')
        ->assertHasNoErrors();
    expect($transaction->fresh()->amount_cents->cents())->toBe(30000);

    $page->call('edit', $transaction->id)
        ->assertSeeHtml('data-test="confirm-delete-transaction"')
        ->assertDontSeeHtml('wire:confirm')
        ->call('delete');
    expect(Transaction::count())->toBe(0);
});

test('the Date chip keeps a typed date', function () {
    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->call('setDate', 'pick')
        ->assertSeeHtml('data-test="date-input"')
        ->set('occurred_on', '2026-11-02')
        ->set('category_id', (string) $this->food->id)
        ->set('amount', '50')
        ->call('save')
        ->assertHasNoErrors();

    expect(Transaction::sole()->occurred_on->toDateString())->toBe('2026-11-02');
});

test('a transfer is recorded with From and To chips', function () {
    $gcash = Account::factory()->create(['name' => 'GCash']);

    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->call('setType', 'transfer')
        ->set('account_id', (string) $this->wallet->id)
        ->set('to_account_id', (string) $gcash->id)
        ->set('amount', '1,000')
        ->call('save')
        ->assertHasNoErrors();

    $transfer = Transaction::sole();
    expect($transfer->type)->toBe(TransactionType::Transfer)
        ->and($transfer->to_account_id)->toBe($gcash->id)
        ->and($transfer->category_id)->toBeNull();
});

test('changing type clears a category of the other kind', function () {
    $allowance = TransactionCategory::factory()->create(['name' => 'Allowance', 'kind' => CategoryKind::Income]);

    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->set('category_id', (string) $this->food->id)
        ->call('setType', 'income')
        ->assertSet('category_id', '')
        ->assertSee('Allowance')
        ->assertDontSee('Food');

    expect($allowance->exists)->toBeTrue();
});

test('only manual types can be picked', function () {
    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->call('setType', 'debt_in')
        ->assertSet('type', 'expense');
});

test('the most used categories come first', function () {
    $bills = TransactionCategory::factory()->create(['name' => 'Bills', 'kind' => CategoryKind::Expense]);
    Transaction::factory()->count(2)->create(['account_id' => $this->wallet->id, 'type' => 'expense', 'category_id' => $this->food->id]);

    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->assertSeeInOrder(['Food', $bills->name]);
});

test('the account used last time is picked next time', function () {
    $gcash = Account::factory()->create(['name' => 'GCash']);

    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->set('account_id', (string) $gcash->id)
        ->set('category_id', (string) $this->food->id)
        ->set('amount', '20')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->assertSet('account_id', (string) $gcash->id);
});

test('errors show in the window and nothing is saved', function () {
    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->set('amount', '0')
        ->call('save')
        ->assertHasErrors(['category_id'])
        ->set('category_id', (string) $this->food->id)
        ->call('save')
        ->assertHasErrors(['amount']);

    expect(Transaction::count())->toBe(0);
});

test('a debt\'s transaction opens no edit window', function () {
    $ben = Contact::factory()->create();
    app(CreateDebt::class)->handle($this->user, ['contact_id' => $ben->id, 'direction' => 'owed_to_me', 'principal' => '100', 'account_id' => $this->wallet->id, 'started_on' => '2026-11-10']);

    Livewire::test('finance.record-transaction')
        ->call('edit', Transaction::sole()->id)
        ->assertSet('editingId', null);
});

test('another user\'s account and category ids are refused', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirAccount = Account::factory()->create();
    $theirCategory = TransactionCategory::factory()->create(['kind' => CategoryKind::Expense]);
    $this->actingAs($this->user);

    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->set('account_id', (string) $theirAccount->id)
        ->set('category_id', (string) $theirCategory->id)
        ->set('amount', '10')
        ->call('save')
        ->assertHasErrors(['account_id', 'category_id']);

    expect(Transaction::withoutGlobalScopes()->count())->toBe(0);
});

test('another user\'s last-used account in the session is ignored', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirs = Account::factory()->create(['name' => 'Their Secret Bank']);
    $this->actingAs($this->user);

    session(['finance.last_account_id' => $theirs->id]);

    Livewire::test('finance.record-transaction')
        ->dispatch('record-transaction')
        ->assertSet('account_id', (string) $this->wallet->id)
        ->assertDontSee($theirs->name);
});

test('the transactions list opens rows in the Record window', function () {
    $transaction = Transaction::factory()->create(['account_id' => $this->wallet->id, 'type' => 'expense', 'category_id' => $this->food->id]);

    Livewire::test('pages::finance.transactions')
        ->assertSeeHtml("\$dispatch('edit-transaction', { id: {$transaction->id} })");
});
