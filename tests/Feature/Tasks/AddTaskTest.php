<?php

use App\Actions\Tasks\AddTask;
use App\Enums\Frequency;
use App\Models\ScheduleRule;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
    $this->add = fn (array $input, ?array $repeat = null, ?User $user = null) => app(AddTask::class)->handle($user ?? $this->user, $input, $repeat);
});

test('a one-off task is added with its fields', function () {
    $task = ($this->add)(['title' => 'Call the dentist', 'due_on' => '2026-11-20', 'due_time' => '09:30', 'priority' => 'high']);

    expect($task->user_id)->toBe($this->user->id)
        ->and($task->due_on?->toDateString())->toBe('2026-11-20')
        ->and($task->isRecurring())->toBeFalse()
        ->and(ScheduleRule::count())->toBe(0);
});

test('a repeating task starts its schedule today and has no date of its own', function () {
    $task = ($this->add)(['title' => 'Water the plants', 'due_on' => '2026-11-25', 'due_time' => '08:00'], ['frequency' => 'weekly', 'weekdays' => [1, 4]]);

    $rule = ScheduleRule::sole();
    expect($task->fresh()->due_on)->toBeNull()
        ->and(substr((string) $task->fresh()->due_time, 0, 5))->toBe('08:00')
        ->and($rule->user_id)->toBe($this->user->id)
        ->and($rule->frequency)->toBe(Frequency::Weekly)
        ->and($rule->starts_on->toDateString())->toBe('2026-11-19');
});

test('a bad repeat rolls the whole thing back', function () {
    expect(fn () => ($this->add)(['title' => 'Water the plants'], ['frequency' => 'weekly']))
        ->toThrow(ValidationException::class);

    expect(Task::count())->toBe(0)
        ->and(ScheduleRule::count())->toBe(0);
});

test('a bad title adds nothing', function () {
    expect(fn () => ($this->add)(['title' => '  '], ['frequency' => 'daily']))
        ->toThrow(ValidationException::class);

    expect(Task::count())->toBe(0);
});

test('another user can\'t see a task I added', function () {
    ($this->add)(['title' => 'My secret'], ['frequency' => 'daily']);

    $this->actingAs(User::factory()->create());

    expect(Task::count())->toBe(0)
        ->and(ScheduleRule::count())->toBe(0);
});
