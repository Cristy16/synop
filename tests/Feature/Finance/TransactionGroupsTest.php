<?php

use App\Enums\CategoryKind;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Models\User;
use App\Support\TransactionGroups;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
    $this->wallet = Account::factory()->create(['name' => 'Wallet']);
    $this->gcash = Account::factory()->create(['name' => 'GCash']);
    $this->food = TransactionCategory::factory()->create(['name' => 'Food', 'kind' => CategoryKind::Expense]);
    $this->pay = TransactionCategory::factory()->create(['name' => 'Pay', 'kind' => CategoryKind::Income]);
    $this->tx = fn (string $type, int $cents, string $on, array $extra = []) => Transaction::factory()->create([
        'account_id' => $this->wallet->id, 'type' => $type, 'amount_cents' => $cents, 'occurred_on' => $on,
        'category_id' => match ($type) {
            'expense' => $this->food->id, 'income' => $this->pay->id, default => null
        }, ...$extra,
    ]);
});

test('transactions are grouped by day with Today, Yesterday and each day\'s net', function () {
    ($this->tx)('expense', 43000, '2026-11-19');
    ($this->tx)('income', 100000, '2026-11-18');
    ($this->tx)('expense', 20000, '2026-11-18');
    ($this->tx)('expense', 5000, '2026-11-02');

    $days = TransactionGroups::byDay(Transaction::latest('occurred_on')->latest('id')->get(), '2026-11-19');

    expect(array_column($days, 'label'))->toBe(['Today', 'Yesterday', 'Mon, Nov 2'])
        ->and($days[0]['net']->cents())->toBe(-43000)
        ->and($days[1]['net']->cents())->toBe(80000)
        ->and(count($days[1]['rows']))->toBe(2);
});

test('a transfer counts only when one account is picked', function () {
    ($this->tx)('transfer', 50000, '2026-11-19', ['to_account_id' => $this->gcash->id]);
    $rows = Transaction::all();

    expect(TransactionGroups::byDay($rows, '2026-11-19')[0]['net']->cents())->toBe(0)
        ->and(TransactionGroups::byDay($rows, '2026-11-19', (string) $this->gcash->id)[0]['net']->cents())->toBe(50000)
        ->and(TransactionGroups::byDay($rows, '2026-11-19', (string) $this->wallet->id)[0]['net']->cents())->toBe(-50000);
});

test('the page shows day headings, the month and its totals', function () {
    ($this->tx)('expense', 43000, '2026-11-19');
    ($this->tx)('income', 100000, '2026-11-18');

    Livewire::test('pages::finance.transactions')
        ->assertSeeInOrder(['November 2026', 'In', '₱1,000.00', 'Out', '₱430.00'])
        ->assertSeeInOrder(['Today', '−₱430.00', 'Yesterday', '+₱1,000.00']);
});

test('the month switcher moves a month at a time, but not past this month', function () {
    ($this->tx)('expense', 1234, '2026-10-05');

    Livewire::test('pages::finance.transactions')
        ->call('shiftMonth', -1)
        ->assertSet('month', '2026-10')
        ->assertSee('October 2026')
        ->assertSee('₱12.34')
        ->call('shiftMonth', 1)
        ->assertSet('month', '2026-11')
        ->assertSeeHtml('data-test="next-month"');
});

test('the Filter button counts filters and Clear resets them', function () {
    $page = Livewire::test('pages::finance.transactions')
        ->assertSee('Filter')
        ->assertDontSeeHtml('data-test="clear-filters"')
        ->set('account', (string) $this->wallet->id)
        ->set('type', 'expense')
        ->assertSee('Filter · 2')
        ->call('clearFilters')
        ->assertSet('account', '')
        ->assertSet('type', '');

    expect($page->instance()->activeFilters())->toBe(0);
});

test('another user\'s transactions are never grouped in', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirs = Account::factory()->create();
    Transaction::factory()->create(['account_id' => $theirs->id, 'type' => 'expense', 'amount_cents' => 77700, 'occurred_on' => '2026-11-19',
        'category_id' => TransactionCategory::factory()->create(['kind' => CategoryKind::Expense])->id]);
    $this->actingAs($this->user);

    Livewire::test('pages::finance.transactions')
        ->assertDontSee('₱777.00')
        ->assertSeeHtml('data-test="empty-state"');
});
