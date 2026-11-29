<?php

use App\Actions\PersonalCare\AddRoutineStep;
use App\Actions\PersonalCare\AddVitaminDose;
use App\Actions\PersonalCare\CreateConflictRule;
use App\Actions\PersonalCare\CreateProduct;
use App\Actions\PersonalCare\CreateStarterCareData;
use App\Models\Account;
use App\Models\ConflictRule;
use App\Models\IngredientTag;
use App\Models\Product;
use App\Models\Routine;
use App\Models\RoutineStep;
use App\Models\TransactionCategory;
use App\Models\User;
use App\Models\VitaminDose;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * D-072 (Personal Care UX) and D-073 (dropdown style).
 */

beforeEach(function () {
    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
    $this->product = fn (array $input) => app(CreateProduct::class)->handle($this->user, ['type' => 'skincare', 'status' => 'in_use', ...$input]);
});

// Products

test('products show as cards with a type icon, status and expiry chip, and a + button', function () {
    ($this->product)(['name' => 'Serum', 'printed_expiry_on' => '2026-11-24']);
    ($this->product)(['type' => 'vitamin', 'name' => 'Vitamin C', 'units_left' => 8, 'low_stock_threshold' => 10]);

    Livewire::test('pages::care.products')
        ->assertSeeHtml('data-test="product-card"')
        ->assertSeeHtml('data-test="product-icon-skincare"')
        ->assertSeeHtml('data-test="product-icon-vitamin"')
        ->assertSeeHtml('data-test="expiry-chip"')
        ->assertSee('Expires in 5 days')
        ->assertSee('8 tablets left')
        ->assertSeeHtml('data-test="add-product-fab"')
        ->assertDontSee('Show finished & discarded');
});

test('Used up is folded, kept in the address bar, and follows the type chips', function () {
    ($this->product)(['name' => 'Old toner', 'status' => 'finished']);
    ($this->product)(['type' => 'makeup', 'name' => 'Dry mascara', 'status' => 'discarded']);

    Livewire::withQueryParams(['used' => '1'])
        ->test('pages::care.products')
        ->assertSee('Old toner')->assertSee('Dry mascara')
        ->set('type', 'makeup')
        ->assertSee('Dry mascara')->assertDontSee('Old toner');
});

test('the product form keeps the extra parts folded, opening those that hold data', function () {
    $plain = ($this->product)(['name' => 'Serum']);
    $dated = ($this->product)(['name' => 'Toner', 'opened_on' => '2026-11-01', 'notes' => 'Patch test first']);

    Livewire::test('pages::care.products')
        ->call('create')
        ->assertSet('sections', ['dates' => false, 'details' => false, 'money' => false])
        ->assertSeeHtml('data-test="section-dates"')
        ->assertDontSeeHtml('wire:model="opened_on"')
        ->call('toggleSection', 'dates')
        ->assertSeeHtml('wire:model="opened_on"')
        ->call('toggleSection', 'nonsense')
        ->call('edit', $plain->id)
        ->assertSet('sections.dates', false)
        ->call('edit', $dated->id)
        ->assertSet('sections.dates', true)
        ->assertSet('sections.details', true)
        ->assertSet('sections.money', false);
});

test('an error inside a folded part opens it', function () {
    Livewire::test('pages::care.products')
        ->call('create')
        ->set('name', 'Serum')
        ->set('pao_months', '999')
        ->call('save')
        ->assertHasErrors('pao_months')
        ->assertSet('sections.dates', true);
});

test('status is picked with chips; unknown values are ignored', function () {
    Livewire::test('pages::care.products')
        ->call('create')
        ->call('setStatus', 'in_use')
        ->assertSet('status', 'in_use')
        ->call('setStatus', 'nonsense')
        ->assertSet('status', 'in_use')
        ->set('name', 'Serum')
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::sole()->status->value)->toBe('in_use');
});

test('the expense part still records the expense', function () {
    $wallet = Account::factory()->create(['name' => 'Wallet']);
    $care = TransactionCategory::factory()->create(['name' => 'Personal Care']);

    Livewire::test('pages::care.products')
        ->call('create')
        ->call('toggleSection', 'money')
        ->set('name', 'Serum')
        ->set('price', '650')
        ->set('record_expense', true)
        ->assertSeeHtml('wire:model="account_id"')
        ->set('account_id', (string) $wallet->id)
        ->set('category_id', (string) $care->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::sole()->price_cents->cents())->toBe(65000);
});

// Routines

describe('routines', function () {
    beforeEach(function () {
        app(CreateStarterCareData::class)->handle($this->user);
        $this->am = Routine::where('period', 'am')->sole();
        $this->pm = Routine::where('period', 'pm')->sole();
        $serum = ($this->product)(['name' => 'Morning serum']);
        $cream = ($this->product)(['name' => 'Night cream']);
        app(AddRoutineStep::class)->handle($this->user, $this->am, ['product_id' => $serum->id]);
        app(AddRoutineStep::class)->handle($this->user, $this->pm, ['product_id' => $cream->id]);
    });

    test('Morning opens in the morning, Night in the evening, and the tabs switch', function () {
        // (Both product names are also in the Add step form's dropdown, so check the sections.)
        Livewire::test('pages::care.routines')
            ->assertSet('period', 'am')
            ->assertSeeHtml('data-test="routine-am"')->assertDontSeeHtml('data-test="routine-pm"')
            ->set('period', 'pm')
            ->assertSeeHtml('data-test="routine-pm"')->assertDontSeeHtml('data-test="routine-am"')
            ->set('period', 'nonsense')
            ->assertSet('period', 'am');

        $this->travelTo(CarbonImmutable::parse('2026-11-19 20:00:00', 'Asia/Manila'));
        Livewire::test('pages::care.routines')->assertSet('period', 'pm');

        Livewire::withQueryParams(['time' => 'pm'])->test('pages::care.routines')->assertSeeHtml('data-test="routine-pm"');
    });

    test('a step is removed through a styled confirm', function () {
        $step = RoutineStep::where('routine_id', $this->am->id)->sole();

        Livewire::test('pages::care.routines')
            ->call('askRemoveStep', $step->id)
            ->assertSet('confirmStepId', $step->id)
            ->assertSeeHtml('data-test="confirm-remove-step"')
            ->call('removeStep', $step->id)
            ->assertSet('confirmStepId', null);

        expect(RoutineStep::where('routine_id', $this->am->id)->count())->toBe(0);
    });

    test('a rule is deleted through a styled confirm', function () {
        $rule = app(CreateConflictRule::class)->handle($this->user, [
            'tag_a_id' => IngredientTag::where('name', 'AHA')->sole()->id, 'tag_b_id' => IngredientTag::where('name', 'Retinoid')->sole()->id, 'scope' => 'same_routine',
        ]);

        Livewire::test('pages::care.conflicts')
            ->call('askDeleteRule', $rule->id)
            ->assertSet('confirmRuleId', $rule->id)
            ->call('deleteRule', $rule->id);

        expect(ConflictRule::count())->toBe(0);
    });
});

// Vitamins

test('vitamins get a tablets bar that turns amber when low, and none when not counted', function () {
    ($this->product)(['type' => 'vitamin', 'name' => 'Plenty', 'units_left' => 60, 'low_stock_threshold' => 10]);
    ($this->product)(['type' => 'vitamin', 'name' => 'Nearly out', 'units_left' => 5, 'low_stock_threshold' => 10]);
    ($this->product)(['type' => 'vitamin', 'name' => 'Uncounted']);

    $html = Livewire::test('pages::care.vitamins')->html();

    expect(substr_count($html, 'data-test="tablets-bar"'))->toBe(2)
        ->and($html)->toContain('data-low="true"')
        ->and($html)->toContain('data-low="false"');
});

test('a dose is removed through a styled confirm', function () {
    $vitamin = ($this->product)(['type' => 'vitamin', 'name' => 'Vitamin C']);
    $dose = app(AddVitaminDose::class)->handle($this->user, ['product_id' => $vitamin->id, 'dose_time' => '08:00']);

    Livewire::test('pages::care.vitamins')
        ->call('askRemoveDose', $dose->id)
        ->assertSet('confirmDoseId', $dose->id)
        ->call('removeDose', $dose->id);

    expect(VitaminDose::count())->toBe(0);
});

// Confirms everywhere

test('no Personal Care view uses the browser\'s plain confirm popup', function () {
    foreach ([...File::glob(resource_path('views/pages/care/*.blade.php')), ...File::glob(resource_path('views/components/care/*.blade.php'))] as $file) {
        expect(file_get_contents($file))->not->toContain('wire:confirm');
    }
});

test('another user\'s step, dose or rule is a 404 from the ask methods', function (string $page, string $method, string $kind) {
    $other = User::factory()->create();
    $this->actingAs($other);
    app(CreateStarterCareData::class)->handle($other);
    $product = app(CreateProduct::class)->handle($other, ['type' => $kind === 'dose' ? 'vitamin' : 'skincare', 'name' => 'Theirs', 'status' => 'in_use']);
    $id = match ($kind) {
        'step' => app(AddRoutineStep::class)->handle($other, Routine::where('period', 'am')->sole(), ['product_id' => $product->id])->id,
        'dose' => app(AddVitaminDose::class)->handle($other, ['product_id' => $product->id, 'dose_time' => '08:00'])->id,
        'rule' => app(CreateConflictRule::class)->handle($other, ['tag_a_id' => IngredientTag::where('name', 'AHA')->sole()->id, 'tag_b_id' => IngredientTag::where('name', 'BHA')->sole()->id, 'scope' => 'same_routine'])->id,
    };
    $this->actingAs($this->user);

    Livewire::test($page)->call($method, $id)->assertNotFound();
})->with([
    ['pages::care.routines', 'askRemoveStep', 'step'],
    ['pages::care.vitamins', 'askRemoveDose', 'dose'],
    ['pages::care.conflicts', 'askDeleteRule', 'rule'],
]);

test('the confirm ids can\'t be set from the browser', function (string $page, string $property) {
    Livewire::test($page)->set($property, 1);
})->with([
    ['pages::care.routines', 'confirmStepId'],
    ['pages::care.vitamins', 'confirmDoseId'],
    ['pages::care.conflicts', 'confirmRuleId'],
])->throws(CannotUpdateLockedPropertyException::class);

// Spending

test('spending shows this month big, a bar per type, and the months as bars', function () {
    ($this->product)(['name' => 'Serum', 'price' => '650', 'purchased_on' => '2026-11-10']);
    ($this->product)(['name' => 'Toner', 'price' => '450', 'purchased_on' => '2026-10-05']);

    $html = Livewire::test('pages::care.spending')
        ->assertSeeInOrder(['This month', '₱650.00', 'Skincare', '₱650.00'])
        ->assertSeeInOrder(['Nov 2026', '₱650.00', 'Oct 2026', '₱450.00'])
        ->html();

    expect(substr_count($html, 'data-test="month-row"'))->toBe(6)
        ->and(substr_count($html, 'data-current="true"'))->toBe(1);
});

// Dropdowns

test('dropdowns keep the native select the dropdown style hooks onto', function () {
    Account::factory()->create(['name' => 'Wallet']);

    expect(file_get_contents(resource_path('css/app.css')))->toContain('select[data-flux-select-native]');

    Livewire::test('pages::care.products')
        ->call('create')
        ->call('toggleSection', 'money')
        ->set('record_expense', true)
        ->assertSeeHtml('data-flux-select-native');
});
