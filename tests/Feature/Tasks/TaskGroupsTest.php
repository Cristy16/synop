<?php

use App\Enums\TaskFilter;
use App\Models\Task;
use App\Models\User;
use App\Support\TaskGroups;
use App\Support\TaskRow;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->actingAs(User::factory()->create()); // Asia/Manila
});

/**
 * @param  list<array{label: ?string, rows: list<TaskRow>}>  $groups
 * @return array<string, list<string>>
 */
function grouped(array $groups): array
{
    return collect($groups)->mapWithKeys(fn (array $g) => [
        $g['label'] ?? '' => array_map(fn (TaskRow $r) => $r->task->title, $g['rows']),
    ])->all();
}

test('upcoming is split into Tomorrow, Next 7 days, Later and Paused', function () {
    // Today is Thursday Nov 19.
    $row = fn (string $title, ?string $date) => new TaskRow(Task::factory()->make(['title' => $title]), date: $date);

    $groups = TaskGroups::for(TaskFilter::Upcoming, [
        $row('tomorrow', '2026-11-20'),
        $row('day 7', '2026-11-26'),
        $row('day 8', '2026-11-27'),
        $row('paused', null),
    ], '2026-11-19', 'Asia/Manila');

    expect(grouped($groups))->toBe([
        'Tomorrow' => ['tomorrow'],
        'Next 7 days' => ['day 7'],
        'Later' => ['day 8'],
        'Paused' => ['paused'],
    ]);
});

test('done is split by the day it was ticked, in the user\'s timezone', function () {
    // Today is Thursday Nov 19 in Manila; the week started Monday Nov 16.
    $done = fn (string $title, string $manilaTime) => new TaskRow(Task::factory()->make([
        'title' => $title,
        'completed_at' => CarbonImmutable::parse($manilaTime, 'Asia/Manila')->utc(),
    ]));

    $groups = TaskGroups::for(TaskFilter::Done, [
        $done('just after midnight', '2026-11-19 00:30'),
        $done('just before midnight', '2026-11-18 23:30'),
        $done('monday', '2026-11-16 10:00'),
        $done('last sunday', '2026-11-15 22:00'),
    ], '2026-11-19', 'Asia/Manila');

    expect(grouped($groups))->toBe([
        'Today' => ['just after midnight'],
        'Yesterday' => ['just before midnight'],
        'Earlier this week' => ['monday'],
        'Older' => ['last sunday'],
    ]);
});

test('other tabs are one group without a heading, and an empty tab has none', function () {
    $row = new TaskRow(Task::factory()->make(['title' => 'a']));

    expect(TaskGroups::for(TaskFilter::Today, [$row], '2026-11-19', 'Asia/Manila'))
        ->toBe([['label' => null, 'rows' => [$row]]])
        ->and(TaskGroups::for(TaskFilter::Upcoming, [], '2026-11-19', 'Asia/Manila'))->toBe([])
        ->and(TaskGroups::for(TaskFilter::Overdue, [], '2026-11-19', 'Asia/Manila'))->toBe([]);
});
