<?php

use App\Actions\Finance\CreateDebt;
use App\Actions\Finance\RecordDebtPayment;
use App\Models\Account;
use App\Models\Contact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * D-071: Start fresh at the top, the Paid off card, clearer debt rows,
 * account cards and the Overview balance hero.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
    $this->wallet = Account::factory()->opening(100000)->create(['name' => 'Wallet', 'type' => 'cash']);
    $this->debt = fn (string $name, string $direction = 'owed_to_me', array $extra = []) => app(CreateDebt::class)->handle($this->user, [
        'contact_id' => Contact::firstOrCreate(['name' => $name])->id, 'direction' => $direction, 'principal' => '700', 'started_on' => '2026-11-01', ...$extra,
    ]);
    $this->pay = fn ($debt, string $amount) => app(RecordDebtPayment::class)->handle($this->user, $debt, ['account_id' => $this->wallet->id, 'amount' => $amount, 'paid_on' => '2026-11-12']);
});

test('every Finance page has Start fresh and the Archive link at the top, with one Start fresh window', function (string $route) {
    $html = $this->get(route($route))->assertOk()->getContent();

    expect(strpos($html, 'data-test="start-fresh-button"'))->toBeLessThan(strpos($html, 'data-test="tab-finance.overview"'))
        ->and($html)->toContain(route('finance.archive'))
        ->and(substr_count($html, 'wire:name="finance.fresh-start"'))->toBe(1);
})->with(['finance.overview', 'finance.accounts', 'finance.transactions', 'finance.debts', 'finance.archive']);

test('the old footer links are gone', function () {
    $this->get(route('finance.overview'))->assertDontSee('Records getting messy?');
});

test('a person can be added from the debt form and is picked for the debt', function () {
    $page = Livewire::test('pages::finance.debts')
        ->assertDontSeeHtml('data-test="add-contact-button"')
        ->call('createDebt')
        ->set('contact_id', 'new')
        ->assertSet('contact_id', '')
        ->assertSet('contactForDebt', true)
        ->set('contact_name', 'Ben')
        ->call('saveContact')
        ->assertHasNoErrors();

    $ben = Contact::sole();
    $page->assertSet('contact_id', (string) $ben->id)
        ->assertSet('contactForDebt', false);
});

test('people with nothing open show in the All square line and open Edit', function () {
    $cy = Contact::create(['name' => 'Cy']);
    ($this->debt)('Ben');

    Livewire::test('pages::finance.debts')
        ->assertSeeHtml('data-test="all-square"')
        ->assertSeeInOrder(['All square:', 'Cy'])
        ->call('editContact', $cy->id)
        ->assertSet('editingContactId', $cy->id);
});

test('open debt rows show progress, what\'s left and an overdue chip', function () {
    $debt = ($this->debt)('Ben', 'owed_to_me', ['due_on' => '2026-11-15']);
    ($this->pay)($debt, '200');

    Livewire::test('pages::finance.debts')
        ->assertSee('₱200.00 of ₱700.00 paid')
        ->assertSeeInOrder(['₱500.00', 'left'])
        ->assertSee('Overdue · Nov 15');
});

test('Paid off follows the direction chips', function () {
    ($this->pay)(($this->debt)('Ben', 'owed_to_me', ['description' => 'Gig tickets']), '700');
    ($this->pay)(($this->debt)('Ana', 'i_owe', ['description' => 'Bus fare']), '700');

    Livewire::test('pages::finance.debts')
        ->set('showPaid', true)
        ->assertSee('Gig tickets')->assertSee('Bus fare')
        ->call('$set', 'side', 'i_owe')
        ->assertSee('Bus fare')->assertDontSee('Gig tickets');
});

test('the Paid off card is kept in the address bar', function () {
    ($this->pay)(($this->debt)('Ben', 'owed_to_me', ['description' => 'Gig tickets']), '700');

    Livewire::withQueryParams(['paid' => '1'])->test('pages::finance.debts')->assertSee('Gig tickets');
});

test('another user\'s paid-off debts never appear', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirWallet = Account::factory()->create();
    $theirs = app(CreateDebt::class)->handle($other, ['contact_id' => Contact::factory()->create(['name' => 'Their Secret Friend'])->id, 'direction' => 'owed_to_me', 'principal' => '100', 'started_on' => '2026-11-01', 'description' => 'Their secret loan']);
    app(RecordDebtPayment::class)->handle($other, $theirs, ['account_id' => $theirWallet->id, 'amount' => '100', 'paid_on' => '2026-11-12']);
    $this->actingAs($this->user);

    Livewire::test('pages::finance.debts')
        ->set('showPaid', true)
        ->assertDontSeeHtml('data-test="paid-off"')
        ->assertDontSee('Their secret loan');
});

test('accounts show as cards with their type icon', function () {
    Account::factory()->create(['name' => 'GCash', 'type' => 'ewallet']);

    Livewire::test('pages::finance.accounts')
        ->assertSeeHtml('data-test="account-card"')
        ->assertSeeHtml('data-test="account-icon-cash"')
        ->assertSeeHtml('data-test="account-icon-ewallet"');
});

test('the Overview leads with the balance, then the three smaller figures', function () {
    ($this->debt)('Ben');

    Livewire::test('pages::finance.overview')
        ->assertSeeInOrder(['Total balance', '₱1,000.00', 'Owed to me', '₱700.00', 'I owe', '₱0.00', 'Net', '₱1,700.00']);
});
