<?php

use App\Enums\Frequency;
use App\Enums\TaskPriority;
use App\Models\ScheduleRule;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
});

test('the tasks page is displayed and linked from the sidebar', function () {
    Task::factory()->dueOn('2026-11-19')->create(['title' => 'Buy toner']);

    $this->get(route('tasks.index'))
        ->assertOk()
        ->assertSee('Buy toner')
        ->assertSee(route('tasks.index'));
});

test('guests are redirected to the login page', function () {
    auth()->logout();

    $this->get(route('tasks.index'))->assertRedirect(route('login'));
});

test('every section shows on one screen, overdue first (D-068)', function () {
    Task::factory()->dueOn('2026-11-01')->create(['title' => 'Late one']);
    Task::factory()->dueOn('2026-11-19')->create(['title' => 'Today one']);
    Task::factory()->dueOn('2026-11-20')->create(['title' => 'Tomorrow one']);
    Task::factory()->dueOn('2026-12-15')->create(['title' => 'Far one']);
    Task::factory()->create(['title' => 'Someday one']);

    Livewire::test('pages::tasks.index')
        ->assertSeeHtml('data-test="section-overdue"')
        ->assertSeeHtml('data-test="section-today"')
        ->assertSeeHtml('data-test="section-upcoming"')
        ->assertSeeHtml('data-test="section-no-date"')
        ->assertSeeInOrder(['Late one', 'Today one', 'Tomorrow', 'Tomorrow one', 'Later', 'Far one', 'Someday one']);
});

test('empty sections are hidden, and an empty list shows one message', function () {
    Livewire::test('pages::tasks.index')
        ->assertSee('Nothing to do. Tap + to add a task.')
        ->assertDontSeeHtml('data-test="section-overdue"')
        ->assertDontSeeHtml('data-test="section-done"');
});

test('completed tasks stay folded until opened', function () {
    Task::factory()->dueOn('2026-11-10')->create(['title' => 'Old finished', 'completed_at' => now()->subDays(3)]);

    Livewire::test('pages::tasks.index')
        ->assertSeeHtml('data-test="toggle-done"')
        ->assertDontSee('Old finished')
        ->toggle('showDone')
        ->assertSee('Old finished');
});

test('a task ticked today shows under Today and under Completed without a key clash', function () {
    Task::factory()->dueOn('2026-11-19')->create(['title' => 'Ticked one', 'completed_at' => now()->subHour()]);

    Livewire::test('pages::tasks.index')
        ->set('showDone', true)
        ->assertSeeHtml('page-today-task-')
        ->assertSeeHtml('page-done-task-');
});

test('the + opens the window for a new task, due today', function () {
    Livewire::test('pages::tasks.index')
        ->call('create')
        ->assertSet('editingId', null)
        ->assertSet('due_on', '2026-11-19')
        ->assertSee('New task')
        ->assertSeeHtml('data-test="add-task-fab"');
});

test('adding from the window saves every field', function () {
    Livewire::test('pages::tasks.index')
        ->call('create')
        ->set('title', '  Call the dentist  ')
        ->set('notes', 'Ask about Saturday')
        ->set('due_time', '09:30')
        ->call('setPriority', 'high')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('title', '')
        ->assertSee('Call the dentist');

    $task = Task::sole();
    expect($task->title)->toBe('Call the dentist')
        ->and($task->notes)->toBe('Ask about Saturday')
        ->and($task->due_on?->toDateString())->toBe('2026-11-19')
        ->and(substr((string) $task->due_time, 0, 5))->toBe('09:30')
        ->and($task->priority)->toBe(TaskPriority::High);
});

test('the When chips set the new task\'s date', function (string $chip, ?string $dueOn) {
    Livewire::test('pages::tasks.index')
        ->call('create')
        ->set('title', 'Pay rent')
        ->call('setDue', $chip)
        ->call('save')
        ->assertHasNoErrors();

    expect(Task::sole()->due_on?->toDateString())->toBe($dueOn);
})->with([
    ['today', '2026-11-19'],
    ['tomorrow', '2026-11-20'],
    ['next-week', '2026-11-26'],
    ['none', null],
]);

test('the Date chip shows the date field and keeps the typed date', function () {
    Livewire::test('pages::tasks.index')
        ->call('create')
        ->call('setDue', 'pick')
        ->assertSet('pickDate', true)
        ->assertSeeHtml('data-test="task-date"')
        ->set('title', 'Pay rent')
        ->set('due_on', '2026-12-01')
        ->call('save')
        ->assertHasNoErrors();

    expect(Task::sole()->due_on?->toDateString())->toBe('2026-12-01');
});

test('the toast names the section the new task landed in', function () {
    Livewire::test('pages::tasks.index')
        ->call('create')
        ->set('title', 'Later thing')
        ->call('setDue', 'tomorrow')
        ->call('save')
        ->assertDispatched('toast-show', fn (string $name, array $params) => ($params['slots']['text'] ?? null) === 'Added to Upcoming.');
});

test('a new task can repeat from the start', function () {
    Livewire::test('pages::tasks.index')
        ->call('create')
        ->set('title', 'Water the plants')
        ->set('repeat_frequency', 'weekly')
        ->set('repeat_weekdays', ['1', '4'])
        ->call('save')
        ->assertHasNoErrors();

    $task = Task::sole();
    $rule = ScheduleRule::where('schedulable_id', $task->id)->sole();
    expect($task->due_on)->toBeNull()
        ->and($rule->frequency)->toBe(Frequency::Weekly)
        ->and($rule->starts_on->toDateString())->toBe('2026-11-19');
});

test('a bad repeat on a new task adds nothing', function () {
    Livewire::test('pages::tasks.index')
        ->call('create')
        ->set('title', 'Water the plants')
        ->set('repeat_frequency', 'weekly')
        ->call('save')
        ->assertHasErrors('repeat_weekdays');

    expect(Task::count())->toBe(0)
        ->and(ScheduleRule::count())->toBe(0);
});

test('an empty title shows an error in the window and adds nothing', function () {
    Livewire::test('pages::tasks.index')
        ->call('create')
        ->set('title', '   ')
        ->call('save')
        ->assertHasErrors('title');

    expect(Task::count())->toBe(0);
});

test('an unknown priority changes nothing', function () {
    Livewire::test('pages::tasks.index')
        ->call('create')
        ->call('setPriority', 'urgent')
        ->assertSet('priority', 'normal');
});

test('the edit window\'s date shortcuts fill the due date', function (string $preset, string $dueOn) {
    $task = Task::factory()->create();

    Livewire::test('pages::tasks.index')
        ->call('edit', $task->id)
        ->call('setDue', $preset)
        ->assertSet('due_on', $dueOn);
})->with([
    ['today', '2026-11-19'],
    ['tomorrow', '2026-11-20'],
    ['next-week', '2026-11-26'],
    ['none', ''],
]);

test('an unknown date shortcut changes nothing', function () {
    $task = Task::factory()->dueOn('2026-11-19')->create();

    Livewire::test('pages::tasks.index')
        ->call('edit', $task->id)
        ->call('setDue', 'pick')
        ->assertSet('due_on', '2026-11-19')
        ->call('setDue', 'nonsense')
        ->assertSet('due_on', '2026-11-19');
});

test('a task from a debt links back to the debts page', function () {
    Task::factory()->dueOn('2026-11-19')->create(['source_type' => 'debt', 'source_id' => 1, 'title' => 'Pay Ana']);

    Livewire::test('pages::tasks.index')
        ->assertSeeHtml('data-test="source-link"')
        ->assertSeeHtml('href="'.route('finance.debts').'"');
});

test('the checkbox completes and reopens a task', function () {
    $task = Task::factory()->dueOn('2026-11-19')->create();

    $page = Livewire::test('pages::tasks.index')->call('toggle', $task->id);
    expect($task->fresh()->isCompleted())->toBeTrue();

    $page->call('toggle', $task->id);
    expect($task->fresh()->isCompleted())->toBeFalse();
});

test('a task can be edited', function () {
    $task = Task::factory()->dueOn('2026-11-19', '08:00')->create(['title' => 'Old']);

    Livewire::test('pages::tasks.index')
        ->call('edit', $task->id)
        ->assertSet('editingId', $task->id)
        ->assertSet('title', 'Old')
        ->assertSet('due_on', '2026-11-19')
        ->assertSet('due_time', '08:00')
        ->set('title', 'New')
        ->set('notes', 'Some notes')
        ->set('due_on', '')
        ->set('due_time', '')
        ->set('priority', 'high')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editingId', null);

    $fresh = $task->fresh();
    expect($fresh->title)->toBe('New')
        ->and($fresh->notes)->toBe('Some notes')
        ->and($fresh->due_on)->toBeNull()
        ->and($fresh->due_time)->toBeNull()
        ->and($fresh->priority)->toBe(TaskPriority::High);
});

test('editing with bad input shows errors and saves nothing', function () {
    $task = Task::factory()->create(['title' => 'Keep me']);

    Livewire::test('pages::tasks.index')
        ->call('edit', $task->id)
        ->set('title', '')
        ->set('due_on', 'not-a-date')
        ->call('save')
        ->assertHasErrors(['title', 'due_on']);

    expect($task->fresh()->title)->toBe('Keep me');
});

test('the editing id cannot be changed from the browser', function () {
    $task = Task::factory()->create();

    Livewire::test('pages::tasks.index')
        ->call('edit', $task->id)
        ->set('editingId', $task->id + 1);
})->throws(CannotUpdateLockedPropertyException::class);

test('a task can be deleted from the edit window', function () {
    $task = Task::factory()->create();

    Livewire::test('pages::tasks.index')
        ->call('edit', $task->id)
        ->assertSee('Delete this task?')
        ->call('delete');

    expect(Task::count())->toBe(0);
});

test('a task from a debt or activity shows a message instead of Delete, and refuses delete', function () {
    $task = Task::factory()->create(['source_type' => 'debt', 'source_id' => 1]);

    Livewire::test('pages::tasks.index')
        ->call('edit', $task->id)
        ->assertSee('delete the debt instead')
        ->assertSeeHtml('data-test="protected-source-link"')
        ->assertDontSee('Delete this task?')
        ->call('delete')
        ->assertForbidden();

    expect(Task::count())->toBe(1);
});

test('another user\'s task id returns 404 from every page action', function (string $method) {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirs = Task::factory()->create(['title' => 'Theirs']);
    $snapshot = $theirs->fresh()->getAttributes();

    $this->actingAs($this->user);

    Livewire::test('pages::tasks.index')
        ->call($method, $theirs->id)
        ->assertNotFound();

    $this->actingAs($other);
    expect(Task::findOrFail($theirs->id)->getAttributes())->toEqual($snapshot);
})->with(['toggle', 'edit']);

test('another user\'s task ticked today stays off my Today section', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    Task::factory()->dueOn('2026-11-19')->create(['title' => 'Their ticked one', 'completed_at' => now()->subHour()]);

    $this->actingAs($this->user);

    Livewire::test('pages::tasks.index')->assertDontSee('Their ticked one');
});

test('the delete confirm window shows for a deletable task, and the browser popup is gone', function () {
    $task = Task::factory()->create();

    Livewire::test('pages::tasks.index')
        ->call('edit', $task->id)
        ->assertSeeHtml('data-modal="confirm-delete-task"')
        ->assertSeeHtml('data-test="confirm-delete-button"')
        ->assertDontSeeHtml('wire:confirm');
});

test('a task from a debt has no delete confirm window', function () {
    $task = Task::factory()->create(['source_type' => 'debt', 'source_id' => 1]);

    Livewire::test('pages::tasks.index')
        ->call('edit', $task->id)
        ->assertDontSeeHtml('data-test="confirm-delete-button"')
        ->assertDontSeeHtml('data-test="delete-task-button"');
});

test('another user\'s tasks are not shown', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    Task::factory()->dueOn('2026-11-19')->create(['title' => 'Their secret']);

    $this->actingAs($this->user);

    $this->get(route('tasks.index'))->assertOk()->assertDontSee('Their secret');
});
