<?php

use App\Enums\Companion;
use App\Models\User;

// The ink-blob app shell (Phase 10, step 4).

test('the sidebar is an ink panel with the companion and no starter-kit links', function () {
    $this->actingAs(User::factory()->create(['companion' => Companion::Bunny]));

    $this->get(route('tasks.index'))
        ->assertOk()
        ->assertSee('ink-sidebar', false)
        ->assertSee('data-test="sidebar-brand"', false)
        ->assertSee('data-companion-type="bunny"', false)
        ->assertDontSee('livewire-starter-kit')
        ->assertDontSee('laravel.com/docs');
});

test('the bottom nav is ink with an accent pill on the current page only', function () {
    $this->actingAs(User::factory()->create());

    $html = $this->get(route('tasks.index'))
        ->assertSee('data-test="bottom-nav"', false)
        ->assertSee('data-test="mobile-bar"', false)
        ->getContent();

    expect(substr_count($html, 'data-test="nav-active-pill"'))->toBe(1)
        ->and($html)->toMatch('/aria-current="page"[^>]*>\s*<span class="grid h-7 w-12 place-items-center rounded-full bg-companion text-ink"/');
});

test('the bottom nav has five buttons and a More sheet with the other modules (D-080)', function () {
    $this->actingAs(User::factory()->create());

    $html = $this->get(route('today'))->getContent();
    preg_match('/data-test="bottom-nav".*?<\/nav>/s', $html, $nav);

    expect($nav[0] ?? '')->toContain('grid-cols-5')
        ->toContain(route('today'))
        ->toContain(route('tasks.index'))
        ->toContain(route('finance.overview'))
        ->toContain(route('school.courses'))
        ->toContain('data-test="nav-more"')
        ->not->toContain(route('wants.index'))
        ->not->toContain(route('care.products'))
        ->and($html)->toContain('data-test="more-sheet"')
        ->toContain('data-test="more-wants"')
        ->toContain('data-test="more-care"');
});

test('More carries the pill when one of its modules is open', function (string $route) {
    $this->actingAs(User::factory()->create());

    $html = $this->get(route($route))->getContent();

    expect(substr_count($html, 'data-test="nav-active-pill"'))->toBe(1)
        ->and($html)->toMatch('/aria-current="page"[^>]*data-test="nav-more"/');
})->with(['wants.index', 'care.products']);

test('the shell uses the semantic colours, not raw zinc backgrounds', function () {
    $this->actingAs(User::factory()->create());

    $html = $this->get(route('today'))->getContent();
    preg_match('/<body class="([^"]*)"/', $html, $body);

    expect($body[1] ?? '')->toContain('bg-surface')->not->toContain('zinc')
        ->and($html)->not->toContain('bg-zinc-50 dark:bg-zinc-900');
});

test('login and register show the cat for guests on the blob background', function (string $route) {
    $this->get(route($route))
        ->assertOk()
        ->assertSee('data-test="auth-companion"', false)
        ->assertSee('data-companion-type="cat"', false)
        ->assertSee('ink-drip', false);
})->with(['login', 'register']);

test('the landing page shows the cat and sign-in links for guests', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-companion="cat"', false)
        ->assertSee('data-test="landing-companion"', false)
        ->assertSee(route('login'))
        ->assertSee(route('register'))
        ->assertDontSee('Laravel has an incredibly rich ecosystem')
        ->assertDontSee('laravel.com/docs');
});

test('the landing page offers to open the app when logged in', function () {
    $this->actingAs(User::factory()->create(['companion' => Companion::Frog]));

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-test="open-app"', false)
        ->assertSee('data-companion="frog"', false);
});

test('the offline page and manifest use the cat palette', function () {
    $offline = (string) file_get_contents(public_path('offline.html'));
    $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
    $cat = Companion::Cat->palette();

    expect($offline)->toContain('content="'.$cat['ink'].'"')
        ->and($offline)->toContain('--accent: '.$cat['accent'])
        ->and($offline)->toContain('prefers-reduced-motion')
        ->and($manifest['theme_color'])->toBe($cat['ink'])
        ->and($manifest['background_color'])->toBe($cat['ink']);
});
