<?php

use App\Actions\Finance\CreateDebt;
use App\Actions\Finance\RecordDebtPayment;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
    $this->wallet = Account::factory()->create(['name' => 'Wallet']);
    $this->debt = fn (string $name, string $direction, string $what) => app(CreateDebt::class)->handle($this->user, [
        'contact_id' => Contact::firstOrCreate(['name' => $name])->id, 'direction' => $direction, 'principal' => '100',
        'started_on' => '2026-11-10', 'description' => $what,
    ]);
});

test('no Finance view uses the browser\'s plain confirm popup', function () {
    $files = [...File::glob(resource_path('views/pages/finance/*.blade.php')), ...File::glob(resource_path('views/components/finance/*.blade.php'))];

    expect($files)->not->toBeEmpty();
    foreach ($files as $file) {
        expect(file_get_contents($file))->not->toContain('wire:confirm');
    }
});

test('the direction chips show only that side\'s debts and hide contacts without any', function () {
    ($this->debt)('Ben', 'owed_to_me', 'Gig tickets');
    ($this->debt)('Ana', 'i_owe', 'Lunch money');

    $page = Livewire::test('pages::finance.debts')
        ->assertSee('Gig tickets')->assertSee('Lunch money')
        ->call('$set', 'side', 'owed_to_me')
        ->assertSee('Gig tickets')->assertDontSee('Lunch money');

    // Ana has nothing owed to me, so her card is hidden: one contact card left.
    expect(substr_count($page->html(), 'data-test="contact-group"'))->toBe(1);

    $page->call('$set', 'side', 'i_owe')
        ->assertSee('Lunch money')->assertDontSee('Gig tickets')
        ->call('$set', 'side', 'nonsense')
        ->assertSee('Gig tickets')->assertSee('Lunch money');
});

test('the direction is kept in the address bar', function () {
    ($this->debt)('Ben', 'owed_to_me', 'Gig tickets');

    Livewire::withQueryParams(['who' => 'i_owe'])
        ->test('pages::finance.debts')
        ->assertSet('side', 'i_owe')
        ->assertDontSee('Gig tickets');
});

test('a payment is deleted through a styled confirm', function () {
    $debt = ($this->debt)('Ben', 'owed_to_me', 'Gig tickets');
    $payment = app(RecordDebtPayment::class)->handle($this->user, $debt, ['account_id' => $this->wallet->id, 'amount' => '40', 'paid_on' => '2026-11-12']);

    Livewire::test('pages::finance.debts')
        ->call('togglePayments', $debt->id)
        ->call('askDeletePayment', $payment->id)
        ->assertSet('confirmPaymentId', $payment->id)
        ->assertSeeHtml('data-test="confirm-delete-payment"')
        ->call('deletePayment', $payment->id)
        ->assertSet('confirmPaymentId', null);

    expect(DebtPayment::count())->toBe(0);
});

test('the debt and account delete buttons open styled confirms', function () {
    $debt = ($this->debt)('Ben', 'owed_to_me', 'Gig tickets');

    Livewire::test('pages::finance.debts')
        ->call('editDebt', $debt->id)
        ->assertSeeHtml('data-test="confirm-delete-debt"')
        ->call('deleteDebt');
    expect(Debt::count())->toBe(0);

    Livewire::test('pages::finance.accounts')
        ->call('edit', $this->wallet->id)
        ->assertSeeHtml('data-test="confirm-delete-account"')
        ->call('delete')
        ->assertHasNoErrors();
    expect(Account::count())->toBe(0);
});

test('another user\'s payment can\'t be asked about', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirWallet = Account::factory()->create();
    $theirDebt = app(CreateDebt::class)->handle($other, ['contact_id' => Contact::factory()->create()->id, 'direction' => 'owed_to_me', 'principal' => '100', 'started_on' => '2026-11-10']);
    $theirs = app(RecordDebtPayment::class)->handle($other, $theirDebt, ['account_id' => $theirWallet->id, 'amount' => '40', 'paid_on' => '2026-11-12']);
    $this->actingAs($this->user);

    Livewire::test('pages::finance.debts')
        ->call('askDeletePayment', $theirs->id)
        ->assertNotFound();
});

test('the payment to delete can\'t be set from the browser', function () {
    Livewire::test('pages::finance.debts')->set('confirmPaymentId', 1);
})->throws(CannotUpdateLockedPropertyException::class);
