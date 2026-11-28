<?php

use App\Enums\Companion;
use App\Models\User;
use Illuminate\Support\Facades\Blade;

it('renders a companion component for every case', function (Companion $companion) {
    $html = Blade::render('<x-companion :type="$type" />', ['type' => $companion]);

    expect($html)
        ->toContain('data-companion-type="'.$companion->value.'"')
        ->toContain('data-mood="idle"')
        ->toContain('aria-label="'.$companion->label().'"')
        ->toContain('<svg')
        ->toContain('c-face-idle');
})->with(Companion::cases());

it('renders every mood for every companion', function (Companion $companion, string $mood) {
    $html = Blade::render('<x-companion :type="$type" :mood="$mood" />', ['type' => $companion, 'mood' => $mood]);

    expect($html)->toContain('data-mood="'.$mood.'"');
})->with(Companion::cases())->with(['idle', 'happy', 'cheer', 'sleepy']);

it('accepts the companion as a string value', function () {
    $html = Blade::render('<x-companion type="frog" />');

    expect($html)->toContain('data-companion-type="frog"');
});

it('falls back to idle for an unknown mood', function () {
    $html = Blade::render('<x-companion type="cat" mood="angry" />');

    expect($html)->toContain('data-mood="idle"')->not->toContain('data-mood="angry"');
});

it('defaults to the logged-in user\'s companion', function () {
    $this->actingAs(User::factory()->create(['companion' => Companion::Ghost]));

    expect(Blade::render('<x-companion />'))->toContain('data-companion-type="ghost"');
});

it('defaults to the cat for guests and unknown types', function () {
    expect(Blade::render('<x-companion type="dragon" />'))->toContain('data-companion-type="cat"');
});

it('escapes a custom label', function () {
    $html = Blade::render('<x-companion type="cat" :label="$name" />', ['name' => '<script>alert(1)</script>']);

    expect($html)->not->toContain('<script>alert(1)</script>')->toContain('&lt;script&gt;');
});

it('listens for the companion-react event', function () {
    expect(Blade::render('<x-companion type="dog" />'))->toContain('x-on:companion-react.window');
});

it('renders the ink header with its slot and drip edge', function () {
    $html = Blade::render('<x-ink-header class="pb-8"><h1>Good morning</h1></x-ink-header>');

    expect($html)
        ->toContain('<h1>Good morning</h1>')
        ->toContain('bg-ink')
        ->toContain('pb-8')
        ->toContain('ink-drip');
});
