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

/*
 * D-078: one icon size per role. Choosers show 16px micro icons (companion.css
 * pins the size), and tappable cards put a 20px icon in the shared ink-card-icon box.
 */
test('icons inside choosers are the micro variant', function () {
    foreach (bladeViews() as $path => $html) {
        // Blade code inside a tag (->, =>) isn't the end of the tag.
        preg_match_all('/<button\b(?:->|=>|[^>])*?ink-(?:choice|segment)\b.*?<\/button>/s', $html, $buttons);
        foreach ($buttons[0] as $button) {
            preg_match_all('/<flux:icon\b(?:->|=>|[^>])*>/', $button, $icons);
            foreach ($icons[0] as $icon) {
                expect(str_contains($icon, 'variant="micro"'))->toBeTrue("{$path} has a chooser icon that isn't micro: {$icon}");
            }
        }

        preg_match_all('/<flux:radio\b(?:->|=>|[^>])*?\bicon=(?:->|=>|[^>])*>/', $html, $radios);
        foreach ($radios[0] as $radio) {
            expect(str_contains($radio, 'icon:variant="micro"'))->toBeTrue("{$path} has a segmented radio icon that isn't micro");
        }
    }
});

test('card icon boxes use the shared ink-card-icon style', function () {
    foreach (bladeViews() as $path => $html) {
        preg_match_all('/class="[^"]*"/', $html, $classes);
        foreach ($classes[0] as $class) {
            $handMade = str_contains($class, 'bg-accent-soft') && preg_match('/\bsize-1[0-2]\b/', $class);
            expect($handMade)->toBeFalse("{$path} hand-copies a card icon box; use ink-card-icon");
        }
    }
});

test('section card icons keep one size on every screen', function () {
    $html = File::get(resource_path('views/components/section-cards.blade.php'));

    expect($html)->not->toMatch('/<flux:icon[^>]*\bsm:size-/');
});

// D-079: every module page is one width, so headers and section tiles never jump sideways.
test('module pages use the shared page width', function () {
    foreach (bladeViews() as $path => $html) {
        if (! str_starts_with(str_replace('\\', '/', $path), 'pages/') || str_contains($path, 'settings')) {
            continue;
        }

        expect((bool) preg_match('/class="mx-auto[^"]*\bmax-w-[2-7]xl\b/', $html))
            ->toBeFalse("{$path} sets its own page width; use ink-page");
    }
});

test('typed text in inputs turns light in dark mode', function () {
    // The light rule's :not() chain outranks a plain dark rule, which kept typed
    // text ink-coloured on dark fields (fixed in Phase 16, D-082 note).
    $css = File::get(resource_path('css/app.css'));
    $light = "[data-flux-input] input[data-flux-control]:not([type='file']):not([type='checkbox']):not([type='radio'])";

    expect($css)->toContain(":where(.dark, .dark *) {$light},\n:where(.dark, .dark *) textarea[data-flux-textarea] {\n    color: var(--c-paper);");
});
