<?php

use App\Enums\Companion;
use App\Models\User;
use Livewire\Livewire;

test('a new user is sent from the app to the companion setup', function () {
    $this->actingAs(User::factory()->notOnboarded()->create());

    $this->get(route('today'))->assertRedirect(route('onboarding'));
    $this->get(route('tasks.index'))->assertRedirect(route('onboarding'));
});

test('a set-up user goes straight to the app', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('today'))->assertOk();
});

test('the setup page shows for a new user', function () {
    $this->actingAs(User::factory()->notOnboarded()->create());

    $this->get(route('onboarding'))
        ->assertOk()
        ->assertSee(__('Meet the companions'));
});

test('a set-up user visiting the setup page goes to today', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::onboarding.companion')->assertRedirect(route('today'));
});

test('guests cannot open the setup page', function () {
    $this->get(route('onboarding'))->assertRedirect(route('login'));
});

test('the setup, settings and logout routes are never blocked', function () {
    $this->actingAs(User::factory()->notOnboarded()->create());

    $this->get(route('onboarding'))->assertOk();
    $this->get(route('profile.edit'))->assertOk();
    $this->get(route('preferences.edit'))->assertOk();
    $this->get(route('companion.edit'))->assertOk();
    $this->post(route('logout'))->assertRedirect();
    $this->assertGuest();
});

test('picking and naming a companion saves it and finishes the setup', function () {
    $user = User::factory()->notOnboarded()->create();
    $this->actingAs($user);

    Livewire::test('pages::onboarding.companion')
        ->call('next')
        ->call('pick', 'frog')
        ->assertSee('data-companion="frog"', false)
        ->call('next')
        ->set('companion_name', '  Pickle Jr  ')
        ->call('finish')
        ->assertHasNoErrors()
        ->assertRedirect(route('today'));

    $user->refresh();

    expect($user->companion)->toBe(Companion::Frog)
        ->and($user->companion_name)->toBe('Pickle Jr')
        ->and($user->onboarded_at)->not->toBeNull();

    $this->get(route('today'))->assertOk();
});

test('a blank name is stored as null and the suggested name is shown', function () {
    $user = User::factory()->notOnboarded()->create();
    $this->actingAs($user);

    Livewire::test('pages::onboarding.companion')
        ->call('pick', 'dog')
        ->set('step', 3)
        ->assertSee("Hi, I'm Biscuit!")
        ->call('finish');

    expect($user->refresh()->companion_name)->toBeNull()
        ->and($user->companion)->toBe(Companion::Dog);
});

test('skipping keeps the cat and finishes the setup', function () {
    $user = User::factory()->notOnboarded()->create(['companion' => Companion::Ghost]);
    $this->actingAs($user);

    Livewire::test('pages::onboarding.companion')
        ->call('skip')
        ->assertRedirect(route('today'));

    $user->refresh();

    expect($user->companion)->toBe(Companion::Cat)
        ->and($user->companion_name)->toBeNull()
        ->and($user->onboarded_at)->not->toBeNull();
});

test('a tampered companion value is rejected', function () {
    $user = User::factory()->notOnboarded()->create();
    $this->actingAs($user);

    Livewire::test('pages::onboarding.companion')
        ->set('companion', 'dragon')
        ->call('finish')
        ->assertHasErrors(['companion']);

    expect($user->refresh()->onboarded_at)->toBeNull();
});

test('picking an unknown companion falls back to the cat', function () {
    $this->actingAs(User::factory()->notOnboarded()->create());

    Livewire::test('pages::onboarding.companion')
        ->call('pick', 'dragon')
        ->assertSet('companion', 'cat');
});

test('a name over 30 characters is rejected', function () {
    $user = User::factory()->notOnboarded()->create();
    $this->actingAs($user);

    Livewire::test('pages::onboarding.companion')
        ->set('companion_name', str_repeat('a', 31))
        ->call('finish')
        ->assertHasErrors(['companion_name' => 'max']);

    expect($user->refresh()->onboarded_at)->toBeNull();
});

test('one user\'s setup never changes another user', function () {
    $other = User::factory()->notOnboarded()->create(['companion' => Companion::Bunny]);
    $this->actingAs(User::factory()->notOnboarded()->create());

    Livewire::test('pages::onboarding.companion')
        ->call('pick', 'ghost')
        ->set('companion_name', 'Boo')
        ->call('finish');

    $other->refresh();

    expect($other->companion)->toBe(Companion::Bunny)
        ->and($other->companion_name)->toBeNull()
        ->and($other->onboarded_at)->toBeNull();
});

test('a stale tab\'s skip never undoes a finished setup', function () {
    $user = User::factory()->notOnboarded()->create();
    $this->actingAs($user);

    $staleTab = Livewire::test('pages::onboarding.companion');

    Livewire::test('pages::onboarding.companion')
        ->call('pick', 'frog')
        ->set('companion_name', 'Pickle')
        ->call('finish');

    $staleTab->call('skip');

    $user->refresh();

    expect($user->companion)->toBe(Companion::Frog)
        ->and($user->companion_name)->toBe('Pickle');
});
