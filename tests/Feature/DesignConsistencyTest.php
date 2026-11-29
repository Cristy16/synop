<?php

use Illuminate\Support\Facades\File;

/*
 * D-077: one design language. These guard against the one-off copies the
 * Phase 15 clean-up replaced creeping back in.
 */

function bladeViews(): array
{
    return collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => str_ends_with($file->getFilename(), '.blade.php'))
        ->mapWithKeys(fn ($file) => [$file->getRelativePathname() => $file->getContents()])
        ->all();
}

test('every font weight the views use is loaded', function () {
    $config = File::get(base_path('vite.config.js'));

    expect($config)->toMatch('/weights:\s*\[400, 500, 600, 700, 800, 900\]/');
});

test('choosers use the shared chip and segment styles, not hand-copied classes', function () {
    foreach (bladeViews() as $path => $html) {
        expect(str_contains($html, '$chipOn'))->toBeFalse("{$path} copies the chip classes; use ink-choice")
            ->and(str_contains($html, 'ink-tabs'))->toBeFalse("{$path} uses the old ink-tabs; use ink-choice");
    }
});

test('cards never lift on hover', function () {
    foreach (bladeViews() as $path => $html) {
        expect(str_contains($html, 'hover:-translate-y'))->toBeFalse("{$path} lifts a card; use ink-card-link");
    }
});

test('every weekday picker is a row of pills', function () {
    foreach (bladeViews() as $path => $html) {
        preg_match_all('/<flux:checkbox\.group[^>]*weekdays[^>]*>/', $html, $groups);
        foreach ($groups[0] as $group) {
            expect(str_contains($group, 'variant="pills"'))->toBeTrue("{$path} has a weekday picker that isn't pills");
        }
    }
});

test('time fields use the clock picker', function () {
    foreach (bladeViews() as $path => $html) {
        expect(str_contains($html, 'type="time"'))->toBeFalse("{$path} has a plain time input; use <x-time-picker>");
    }
});
