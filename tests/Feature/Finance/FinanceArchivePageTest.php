<?php

use App\Actions\Finance\CreateDebt;
use App\Actions\Finance\RecordTransaction;
use App\Actions\Finance\StartFresh;
use App\Enums\CategoryKind;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Debt;
use App\Models\FinanceArchive;
use App\Models\Transaction;
use App\Models\TransactionCategory;
use App\Models\User;
use App\Services\AccountBalances;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
    $this->wallet = Account::factory()->opening(100000)->create(['name' => 'Wallet']);
    $this->food = TransactionCategory::factory()->create(['name' => 'Food', 'kind' => CategoryKind::Expense]);
    app(RecordTransaction::class)->handle($this->user, [
        'type' => 'expense', 'account_id' => $this->wallet->id, 'category_id' => $this->food->id, 'amount' => '240', 'occurred_on' => '2026-11-10', 'note' => 'Old groceries',
    ]);
});

// The window

test('Overview and Accounts link to Start fresh and the archive', function (string $route) {
    $this->get(route($route))
        ->assertOk()
        ->assertSee('data-test="start-fresh-button"', false)
        ->assertSee(route('finance.archive'))
        ->assertSeeLivewire('finance.fresh-start');
})->with(['finance.overview', 'finance.accounts']);

test('the window walks through the real amounts, the debts and a confirm', function () {
    $ben = app(CreateDebt::class)->handle($this->user, ['contact_id' => Contact::factory()->create(['name' => 'Ben'])->id, 'direction' => 'owed_to_me', 'principal' => '700', 'started_on' => '2026-11-01']);
    $ana = app(CreateDebt::class)->handle($this->user, ['contact_id' => Contact::factory()->create(['name' => 'Ana'])->id, 'direction' => 'i_owe', 'principal' => '300', 'started_on' => '2026-11-01']);

    Livewire::test('finance.fresh-start')
        ->dispatch('start-fresh')
        ->assertSet('step', 1)
        ->assertSet("amounts.{$this->wallet->id}", '760.00')
        ->assertSee('Synop says ₱760.00')
        ->set("amounts.{$this->wallet->id}", '980')
        ->call('next')
        ->assertSet('step', 2)
        ->assertSee('Ben owes you ₱700.00 left')
        ->assertSet('keep', [(string) $ben->id, (string) $ana->id])
        ->set('keep', [(string) $ben->id])
        ->call('next')
        ->assertSet('step', 3)
        ->assertSee('1 transaction goes to the archive.')
        ->assertSee('1 unpaid debt you unticked goes too.')
        ->set('note', 'Lost track')
        ->call('start')
        ->assertHasNoErrors()
        ->assertDispatched('transaction-saved');

    expect(app(AccountBalances::class)->of($this->wallet->fresh())->cents())->toBe(98000)
        ->and(Debt::pluck('id')->all())->toBe([$ben->id])
        ->and(FinanceArchive::sole()->note)->toBe('Lost track');
});

test('with no unpaid debts the debts step is skipped', function () {
    Livewire::test('finance.fresh-start')
        ->dispatch('start-fresh')
        ->call('next')
        ->assertSet('step', 3)
        ->call('back')
        ->assertSet('step', 1);
});

test('a bad amount sends you back to step 1 and nothing changes', function () {
    Livewire::test('finance.fresh-start')
        ->dispatch('start-fresh')
        ->set("amounts.{$this->wallet->id}", 'lots')
        ->call('next')
        ->call('start')
        ->assertHasErrors("amounts.{$this->wallet->id}")
        ->assertSet('step', 1);

    expect(FinanceArchive::count())->toBe(0);
});

test('another user\'s account id in the amounts is refused', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirs = Account::factory()->create();
    $this->actingAs($this->user);

    Livewire::test('finance.fresh-start')
        ->dispatch('start-fresh')
        ->set("amounts.{$theirs->id}", '5')
        ->call('start')
        ->assertHasErrors();

    expect(FinanceArchive::withoutGlobalScopes()->count())->toBe(0);
});

// The page

test('the archive page says when there are no fresh starts', function () {
    $this->get(route('finance.archive'))->assertOk()->assertSee('No fresh starts yet.');
});

test('the archive shows the latest fresh start, its money and debts, read-only', function () {
    $ana = app(CreateDebt::class)->handle($this->user, ['contact_id' => Contact::factory()->create(['name' => 'Ana'])->id, 'direction' => 'i_owe', 'principal' => '300', 'started_on' => '2026-11-01', 'description' => 'Bus fare']);
    app(StartFresh::class)->handle($this->user, ['amounts' => [$this->wallet->id => '980'], 'note' => 'Lost track']);

    Livewire::test('pages::finance.archive')
        ->assertSee('Fresh start on Nov 19, 2026')
        ->assertSee('“Lost track”')
        ->assertSeeInOrder(['Wallet', '₱760.00', '₱980.00'])
        ->assertSet('month', '2026-11')
        ->assertSee('Old groceries')
        ->assertDontSeeHtml('edit-transaction')
        ->assertSeeHtml('data-test="archived-debts"')
        ->assertSee('You owed Ana')
        ->assertSee('Bus fare')
        ->assertSeeHtml('data-test="undo-fresh-start"');

    expect(Debt::find($ana->id))->toBeNull();
});

test('undo from the archive page brings everything back', function () {
    app(StartFresh::class)->handle($this->user, ['amounts' => [$this->wallet->id => '980']]);

    Livewire::test('pages::finance.archive')
        ->call('undo')
        ->assertSee('No fresh starts yet.');

    expect(FinanceArchive::count())->toBe(0)
        ->and(Transaction::whereNotNull('finance_archive_id')->count())->toBe(0)
        ->and(app(AccountBalances::class)->of($this->wallet->fresh())->cents())->toBe(76000);
});

test('an older fresh start has no Undo button', function () {
    $first = app(StartFresh::class)->handle($this->user, []);
    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00:00', 'Asia/Manila'));
    app(StartFresh::class)->handle($this->user, []);

    Livewire::withQueryParams(['id' => $first->id])
        ->test('pages::finance.archive')
        ->assertSee('Fresh start on Nov 19, 2026')
        ->assertDontSeeHtml('data-test="undo-fresh-start"')
        ->assertSeeHtml('data-test="archive-picker"');
});

test('archived transactions don\'t open the Record window', function () {
    app(StartFresh::class)->handle($this->user, []);

    Livewire::test('finance.record-transaction')
        ->call('edit', Transaction::sole()->id)
        ->assertSet('editingId', null);
});

test('another user\'s archive is a 404 and never listed', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    Account::factory()->create(['name' => 'Their Secret Bank']);
    $theirs = app(StartFresh::class)->handle($other, ['note' => 'Their secret note']);
    $this->actingAs($this->user);

    $this->get(route('finance.archive'))->assertOk()->assertDontSee('Their secret note')->assertDontSee('Their Secret Bank');

    Livewire::withQueryParams(['id' => $theirs->id])
        ->test('pages::finance.archive')
        ->assertNotFound();
});
