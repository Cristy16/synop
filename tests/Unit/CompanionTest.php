<?php

use App\Enums\Companion;

test('every companion has a label, a blurb, a default name and a full palette', function (Companion $companion) {
    expect($companion->label())->not->toBeEmpty()
        ->and($companion->blurb())->not->toBeEmpty()
        ->and($companion->defaultName())->not->toBeEmpty()
        ->and(array_keys($companion->palette()))->toBe(['ink', 'paper', 'accent']);

    foreach ($companion->palette() as $hex) {
        expect($hex)->toMatch('/^#[0-9A-F]{6}$/');
    }
})->with(Companion::cases());

test('the theme colour is the ink, and the CSS variables carry all three colours', function () {
    expect(Companion::Frog->themeColor())->toBe('#1F3A2B')
        ->and(Companion::Frog->cssVariables())
        ->toBe('--c-ink: #1F3A2B; --c-paper: #F7FBEF; --c-accent: #B6E07A;');
});
