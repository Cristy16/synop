<?php

use App\Actions\Tasks\SaveTaskRepeat;
use App\Models\ScheduleLog;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));

    $this->repeating = function (string $title): Task {
        $task = Task::factory()->create(['title' => $title]);
        app(SaveTaskRepeat::class)->handle($this->user, $task, ['title' => $title], ['frequency' => 'daily']);

        return $task->fresh();
    };
});

test('ticking a task offers Undo, and Undo reopens it', function (string $page) {
    $task = Task::factory()->dueOn('2026-11-19')->create(['title' => 'Buy milk']);

    Livewire::test($page)
        ->call('toggle', $task->id)
        ->assertDispatched('task-undoable', id: $task->id, title: 'Buy milk', kind: 'done')
        ->call('undoTick', $task->id);

    expect($task->fresh()->isCompleted())->toBeFalse();
})->with(['pages::tasks.index', 'today.tasks']);

test('reopening with the checkbox does not offer Undo', function () {
    $task = Task::factory()->dueOn('2026-11-19')->completed()->create();

    Livewire::test('pages::tasks.index')
        ->call('toggle', $task->id)
        ->assertNotDispatched('task-undoable');
});

test('Undo takes back a repeating task\'s tick or skip for today', function (string $method, string $kind) {
    $task = ($this->repeating)('Water plants');

    $page = Livewire::test('pages::tasks.index')
        ->call($method, $task->id)
        ->assertDispatched('task-undoable', id: $task->id, kind: $kind);

    expect(ScheduleLog::count())->toBe(1);

    $page->call('undoTick', $task->id);

    expect(ScheduleLog::count())->toBe(0);
})->with([['toggle', 'done'], ['skip', 'skipped']]);

test('Undo on an open task does nothing', function () {
    $open = Task::factory()->dueOn('2026-11-19')->create();
    $repeating = ($this->repeating)('Stretch');

    Livewire::test('pages::tasks.index')
        ->call('undoTick', $open->id)
        ->call('undoTick', $repeating->id)
        ->assertNotDispatched('tasks-changed');

    expect($open->fresh()->isCompleted())->toBeFalse()
        ->and(ScheduleLog::count())->toBe(0);
});

test('Undo updates Today\'s counts', function () {
    $task = Task::factory()->dueOn('2026-11-19')->create();

    Livewire::test('today.tasks')
        ->call('toggle', $task->id)
        ->call('undoTick', $task->id)
        ->assertDispatched('tasks-changed', left: 1, total: 1);
});

test('Undo leaves a debt\'s task alone', function () {
    $task = Task::factory()->dueOn('2026-11-19')->completed()->create(['source_type' => 'debt', 'source_id' => 1]);

    Livewire::test('pages::tasks.index')->call('undoTick', $task->id);

    expect($task->fresh()->isCompleted())->toBeTrue();
});

test('another user\'s task id returns 404 from Undo and changes nothing', function (string $page) {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirs = Task::factory()->dueOn('2026-11-19')->completed()->create(['title' => 'Theirs']);
    $this->actingAs($this->user);

    Livewire::test($page)->call('undoTick', $theirs->id)->assertNotFound();

    $this->actingAs($other);
    expect(Task::findOrFail($theirs->id)->isCompleted())->toBeTrue();
})->with(['pages::tasks.index', 'today.tasks']);
