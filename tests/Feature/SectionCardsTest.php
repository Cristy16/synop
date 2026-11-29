<?php

use App\Actions\Education\CreateSemester;
use App\Models\User;
use Carbon\CarbonImmutable;

/*
 * D-074: module sections as a row of icon cards, all visible at once.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
});

test('each module shows its sections as cards, the open one marked', function (string $page, array $sections) {
    $html = $this->get(route($page))->assertOk()->getContent();

    preg_match('/<nav[^>]*data-test="section-cards"[^>]*>/', $html, $nav);
    expect($nav[0] ?? '')->not->toBe('')
        ->and($nav[0])->not->toContain('overflow-x-auto');

    foreach ($sections as $route) {
        preg_match('/<a[^>]*data-test="tab-'.preg_quote($route, '/').'"[^>]*>/s', $html, $tag);
        expect($tag[0] ?? '')->toContain('href="'.route($route))
            ->and(str_contains($tag[0], 'aria-current="page"'))->toBe($route === $page);
    }
})->with([
    'care' => ['care.routines', ['care.products', 'care.routines', 'care.vitamins', 'care.conflicts', 'care.spending']],
    'finance' => ['finance.debts', ['finance.overview', 'finance.accounts', 'finance.transactions', 'finance.debts']],
    'school' => ['school.activities', ['school.courses', 'school.activities', 'school.semesters']],
]);

test('school section cards keep the semester being shown', function () {
    $semester = app(CreateSemester::class)->handle($this->user, ['name' => '1st Sem', 'starts_on' => '2026-08-01', 'ends_on' => '2026-12-15']);

    $this->get(route('school.courses', ['semester' => $semester->id]))
        ->assertOk()
        ->assertSee('href="'.route('school.activities', ['semester' => $semester->id]).'"', false);
});
