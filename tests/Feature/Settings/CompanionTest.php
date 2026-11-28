<?php

use App\Actions\Settings\SkipOnboarding;
use App\Actions\Settings\UpdateCompanion;
use App\Enums\Companion;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('the companion settings page loads', function () {
    $this->actingAs(User::factory()->create(['companion' => Companion::Frog, 'companion_name' => 'Kermy']));

    $this->get(route('companion.edit'))
        ->assertOk()
        ->assertSee(__('Companion'))
        ->assertSee("Hi, I'm Kermy!");
});

test('guests are redirected to log in', function () {
    $this->get(route('companion.edit'))->assertRedirect(route('login'));
});

test('the settings menu links to the companion page', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('preferences.edit'))->assertSee(route('companion.edit'), false);
});

test('a user can change their companion and its name', function () {
    $user = User::factory()->create(['companion' => Companion::Cat]);
    $onboardedAt = $user->onboarded_at;
    $this->actingAs($user);

    Livewire::test('pages::settings.companion')
        ->call('pick', 'spirit')
        ->set('companion_name', 'Moss')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('companion.edit'));

    $user->refresh();

    expect($user->companion)->toBe(Companion::Spirit)
        ->and($user->companion_name)->toBe('Moss')
        ->and($user->onboarded_at->equalTo($onboardedAt))->toBeTrue();

    $this->get(route('today'))->assertSee('data-companion="spirit"', false);
});

test('an invalid companion is rejected', function () {
    $user = User::factory()->create(['companion' => Companion::Dog]);
    $this->actingAs($user);

    Livewire::test('pages::settings.companion')
        ->set('companion', 'dragon')
        ->call('save')
        ->assertHasErrors(['companion']);

    expect($user->refresh()->companion)->toBe(Companion::Dog);
});

test('a name over 30 characters is rejected', function () {
    $user = User::factory()->create(['companion_name' => 'Mochi']);
    $this->actingAs($user);

    Livewire::test('pages::settings.companion')
        ->set('companion_name', str_repeat('b', 31))
        ->call('save')
        ->assertHasErrors(['companion_name' => 'max']);

    expect($user->refresh()->companion_name)->toBe('Mochi');
});

test('a 30 character name is accepted', function () {
    $user = User::factory()->create();

    app(UpdateCompanion::class)->handle($user, ['companion' => 'cat', 'companion_name' => str_repeat('ñ', 30)]);

    expect($user->refresh()->companion_name)->toBe(str_repeat('ñ', 30));
});

test('the companion name is escaped in the page', function () {
    $this->actingAs(User::factory()->create(['companion_name' => '<script>alert(1)</script>']));

    $this->get(route('companion.edit'))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

test('the action rejects a missing companion', function () {
    app(UpdateCompanion::class)->handle(User::factory()->create(), ['companion_name' => 'x']);
})->throws(ValidationException::class);

test('the skip action sets the cat and marks the setup done', function () {
    $user = User::factory()->notOnboarded()->create(['companion' => Companion::Frog, 'companion_name' => 'Pickle']);

    app(SkipOnboarding::class)->handle($user);

    $user->refresh();

    expect($user->companion)->toBe(Companion::Cat)
        ->and($user->companion_name)->toBeNull()
        ->and($user->onboarded_at)->not->toBeNull();
});

test('user A\'s change never affects user B', function () {
    $userB = User::factory()->create(['companion' => Companion::Bunny, 'companion_name' => 'Puff']);
    $this->actingAs(User::factory()->create(['companion' => Companion::Cat]));

    Livewire::test('pages::settings.companion')
        ->call('pick', 'ghost')
        ->set('companion_name', 'Boo')
        ->call('save');

    $userB->refresh();

    expect($userB->companion)->toBe(Companion::Bunny)
        ->and($userB->companion_name)->toBe('Puff');

    $this->actingAs($userB)->get(route('today'))
        ->assertSee('data-companion="bunny"', false)
        ->assertDontSee('data-companion="ghost"', false);
});
