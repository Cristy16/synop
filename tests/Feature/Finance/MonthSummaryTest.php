<?php

use App\Actions\Finance\CreateDebt;
use App\Enums\CategoryKind;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Models\User;
use App\Services\MonthSummary;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    // Dec 1, 07:00 in Manila is still Nov 30 in UTC: "this month" must be December.
    $this->travelTo(CarbonImmutable::parse('2026-12-01 07:00:00', 'Asia/Manila'));
    $this->wallet = Account::factory()->create(['name' => 'Wallet']);
    $this->gcash = Account::factory()->create(['name' => 'GCash']);
    $this->spend = fn (string $category, int $cents, string $on = '2026-12-01') => Transaction::factory()->create([
        'account_id' => $this->wallet->id, 'type' => 'expense', 'amount_cents' => $cents, 'occurred_on' => $on,
        'category_id' => TransactionCategory::firstOrCreate(['name' => $category, 'kind' => CategoryKind::Expense->value])->id,
    ]);
});

test('in, out and net count only income and expense in the user\'s month', function () {
    ($this->spend)('Food', 30000);
    ($this->spend)('Food', 99999, '2026-11-30'); // last month
    Transaction::factory()->create(['account_id' => $this->wallet->id, 'type' => 'income', 'amount_cents' => 100000, 'occurred_on' => '2026-12-01',
        'category_id' => TransactionCategory::factory()->create(['kind' => CategoryKind::Income])->id]);
    Transaction::factory()->create(['account_id' => $this->wallet->id, 'to_account_id' => $this->gcash->id, 'type' => 'transfer', 'amount_cents' => 50000, 'occurred_on' => '2026-12-01', 'category_id' => null]);
    app(CreateDebt::class)->handle($this->user, ['contact_id' => Contact::factory()->create()->id, 'direction' => 'owed_to_me', 'principal' => '700', 'account_id' => $this->wallet->id, 'started_on' => '2026-12-01']);

    $m = app(MonthSummary::class)->for($this->user);

    expect($m['month'])->toBe('2026-12')
        ->and($m['in']->cents())->toBe(100000)
        ->and($m['out']->cents())->toBe(30000)
        ->and($m['net']->cents())->toBe(70000);
});

test('the top 3 categories are the biggest, biggest first', function () {
    ($this->spend)('Food', 10000);
    ($this->spend)('Food', 15000);
    ($this->spend)('Rent', 50000);
    ($this->spend)('Fun', 5000);
    ($this->spend)('Books', 1000);

    $top = app(MonthSummary::class)->for($this->user)['top'];

    expect(array_column($top, 'name'))->toBe(['Rent', 'Food', 'Fun'])
        ->and($top[1]['amount']->cents())->toBe(25000);
});

test('another month can be asked for, and a bad month means this month', function () {
    ($this->spend)('Food', 99999, '2026-11-30');

    expect(app(MonthSummary::class)->for($this->user, '2026-11')['out']->cents())->toBe(99999)
        ->and(app(MonthSummary::class)->for($this->user, 'nonsense')['month'])->toBe('2026-12');
});

test('another user\'s money is never counted', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirs = Account::factory()->create();
    Transaction::factory()->create(['account_id' => $theirs->id, 'type' => 'expense', 'amount_cents' => 77700, 'occurred_on' => '2026-12-01',
        'category_id' => TransactionCategory::factory()->create(['name' => 'Their Secret Category', 'kind' => CategoryKind::Expense])->id]);
    $this->actingAs($this->user);

    $m = app(MonthSummary::class)->for($this->user);

    expect($m['out']->cents())->toBe(0)->and($m['top'])->toBe([]);
});

test('the Overview shows this month and the recent transactions', function () {
    ($this->spend)('Food', 25000);

    Livewire::test('pages::finance.overview')
        ->assertSeeHtml('data-test="this-month"')
        // The month sits in the shared section header's pill, like the other Overview cards.
        ->assertSeeHtml('data-test="section-summary">December 2026</span>')
        ->assertSeeInOrder(['This month', 'December 2026', 'Out', '₱250.00', 'Top spending', 'Food'])
        ->assertSeeHtml('data-test="recent"')
        ->assertSee('−₱250.00');
});

test('the Overview refreshes after the Record window saves', function () {
    $page = Livewire::test('pages::finance.overview')->assertDontSeeHtml('data-test="recent"');

    ($this->spend)('Food', 25000);

    $page->dispatch('transaction-saved')->assertSeeHtml('data-test="recent"');
});
