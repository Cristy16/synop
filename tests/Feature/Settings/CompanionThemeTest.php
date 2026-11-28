<?php

use App\Enums\Companion;
use App\Models\User;

test('new users start with the cat and no companion name', function () {
    $user = User::factory()->create()->fresh();

    expect($user->companion)->toBe(Companion::Cat)
        ->and($user->companion_name)->toBeNull();
});

test('app pages use the user\'s companion colours and theme colour', function () {
    $this->actingAs(User::factory()->create(['companion' => Companion::Frog]));

    $this->get(route('today'))
        ->assertOk()
        ->assertSee('data-companion="frog"', false)
        ->assertSee('--c-ink: #1F3A2B;', false)
        ->assertSee('<meta name="theme-color" content="#1F3A2B">', false);
});

test('one user\'s companion never colours another user\'s pages', function () {
    User::factory()->create(['companion' => Companion::Ghost]);
    $this->actingAs(User::factory()->create(['companion' => Companion::Bunny]));

    $this->get(route('today'))
        ->assertSee('data-companion="bunny"', false)
        ->assertDontSee('data-companion="ghost"', false);
});

test('sign-in pages use the cat', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('data-companion="cat"', false);
});

test('pages no longer force dark mode, so the Appearance setting decides', function () {
    $this->actingAs(User::factory()->create());

    // The <html> tag carries no class; Flux's appearance script adds "dark" when the setting asks for it.
    $this->get(route('today'))
        ->assertSee('<html lang="en" data-companion="cat"', false)
        ->assertSee("window.localStorage.getItem('flux.appearance')", false);

    auth()->logout();
    $this->get(route('login'))->assertSee('<html lang="en" data-companion="cat"', false);
});
