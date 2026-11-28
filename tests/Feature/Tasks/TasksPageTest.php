<?php

use App\Enums\TaskPriority;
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

test('the tab is read from the address bar', function () {
    Task::factory()->dueOn('2026-11-01')->create(['title' => 'Late one']);

    Livewire::withQueryParams(['filter' => 'overdue'])
        ->test('pages::tasks.index')
        ->assertSee('Late one');
});

test('an unknown tab falls back to Today', function () {
    Livewire::withQueryParams(['filter' => 'nonsense'])
        ->test('pages::tasks.index')
        ->assertSee('Nothing due today.');
});

test('quick-add on the Today tab makes a task due today', function () {
    Livewire::test('pages::tasks.index')
        ->set('quickTitle', '  Call the dentist  ')
        ->call('add')
        ->assertHasNoErrors()
        ->assertSet('quickTitle', '')
        ->assertSee('Call the dentist');

    $task = Task::sole();
    expect($task->title)->toBe('Call the dentist')
        ->and($task->due_on?->toDateString())->toBe('2026-11-19');
});

test('quick-add follows the open tab\'s default chip (D-064)', function (string $tab, ?string $dueOn) {
    Livewire::test('pages::tasks.index')
        ->set('filter', $tab)
        ->set('quickTitle', 'Someday thing')
        ->call('add')
        ->assertHasNoErrors();

    expect(Task::sole()->due_on?->toDateString())->toBe($dueOn);
})->with([
    ['upcoming', '2026-11-20'],
    ['overdue', null],
    ['no-date', null],
    ['done', null],
]);

test('a tapped chip and the High toggle set the date and priority', function (string $chip, ?string $dueOn) {
    Livewire::test('pages::tasks.index')
        ->set('quickTitle', 'Pay rent')
        ->set('quickDue', $chip)
        ->set('quickDate', '2026-12-01')
        ->set('quickHigh', true)
        ->call('add')
        ->assertHasNoErrors()
        ->assertSet('quickDue', '')
        ->assertSet('quickHigh', false);

    $task = Task::sole();
    expect($task->due_on?->toDateString())->toBe($dueOn)
        ->and($task->priority)->toBe(TaskPriority::High);
})->with([
    ['today', '2026-11-19'],
    ['tomorrow', '2026-11-20'],
    ['pick', '2026-12-01'],
    ['none', null],
]);

test('the toast names the tab the new task landed in', function () {
    Livewire::test('pages::tasks.index')
        ->set('quickTitle', 'Later thing')
        ->set('quickDue', 'tomorrow')
        ->call('add')
        ->assertDispatched('toast-show', fn (string $name, array $params) => ($params['slots']['text'] ?? null) === 'Added to Upcoming.');
});

test('"Pick date" without a date shows an error and adds nothing', function () {
    Livewire::test('pages::tasks.index')
        ->set('quickTitle', 'Pay rent')
        ->set('quickDue', 'pick')
        ->call('add')
        ->assertHasErrors('quickDate');

    expect(Task::count())->toBe(0);
});

test('a picked date that isn\'t a date shows an error on the date field', function () {
    Livewire::test('pages::tasks.index')
        ->set('quickTitle', 'Pay rent')
        ->set('quickDue', 'pick')
        ->set('quickDate', 'soon')
        ->call('add')
        ->assertHasErrors('quickDate');

    expect(Task::count())->toBe(0);
});

test('changing tab goes back to that tab\'s default chip', function () {
    Livewire::test('pages::tasks.index')
        ->set('quickDue', 'pick')
        ->set('quickDate', '2026-12-01')
        ->set('filter', 'upcoming')
        ->assertSet('quickDue', '')
        ->assertSet('quickDate', '');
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
        ->call('setDue', 'nonsense')
        ->assertSet('due_on', '2026-11-19');
});

test('upcoming is split under headings', function () {
    Task::factory()->dueOn('2026-11-20')->create(['title' => 'Tomorrow one']);
    Task::factory()->dueOn('2026-12-15')->create(['title' => 'Far one']);

    Livewire::test('pages::tasks.index')
        ->set('filter', 'upcoming')
        ->assertSeeInOrder(['Tomorrow', 'Tomorrow one', 'Later', 'Far one']);
});

test('a task from a debt links back to the debts page', function () {
    Task::factory()->dueOn('2026-11-19')->create(['source_type' => 'debt', 'source_id' => 1, 'title' => 'Pay Ana']);

    Livewire::test('pages::tasks.index')
        ->assertSeeHtml('data-test="source-link"')
        ->assertSeeHtml('href="'.route('finance.debts').'"');
});

test('quick-add with an empty title shows an error', function () {
    Livewire::test('pages::tasks.index')
        ->set('quickTitle', '   ')
        ->call('add')
        ->assertHasErrors('quickTitle');

    expect(Task::count())->toBe(0);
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

test('another user\'s task ticked today stays off my Today tab', function () {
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
