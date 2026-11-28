<?php

use App\Actions\Tasks\SaveTaskRepeat;
use App\Enums\Companion;
use App\Models\Task;
use App\Models\User;
use App\Services\CompanionMood;
use App\Services\TaskList;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create(['companion' => Companion::Frog, 'companion_name' => 'Pickle']); // Asia/Manila
    $this->actingAs($this->user);
    // Thursday Nov 19, 2026, 9:00 am in Manila.
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
});

// Mood and greeting from the user's local time

test('the companion is sleepy from 22:00 to 05:59 in the user\'s timezone', function (string $local, string $mood) {
    $at = CarbonImmutable::parse($local, 'Asia/Manila');

    expect(app(CompanionMood::class)->ambient($this->user, $at))->toBe($mood);
})->with([
    ['2026-11-19 21:59:59', 'idle'],
    ['2026-11-19 22:00:00', 'sleepy'],
    ['2026-11-20 03:00:00', 'sleepy'],
    ['2026-11-20 05:59:59', 'sleepy'],
    ['2026-11-20 06:00:00', 'idle'],
    ['2026-11-20 12:00:00', 'idle'],
]);

test('the mood follows the user\'s timezone, not UTC', function () {
    // 15:00 UTC is 23:00 in Manila (sleepy) but 07:00 in Los Angeles (awake).
    $at = CarbonImmutable::parse('2026-11-19 15:00:00', 'UTC');
    $la = User::factory()->create(['timezone' => 'America/Los_Angeles']);

    expect(app(CompanionMood::class)->ambient($this->user, $at))->toBe('sleepy')
        ->and(app(CompanionMood::class)->ambient($la, $at))->toBe('idle');
});

test('the greeting follows the time of day', function (string $local, string $greeting) {
    expect(app(CompanionMood::class)->greeting($this->user, CarbonImmutable::parse($local, 'Asia/Manila')))->toBe($greeting);
})->with([
    ['2026-11-19 06:00:00', 'Good morning'],
    ['2026-11-19 11:59:00', 'Good morning'],
    ['2026-11-19 12:00:00', 'Good afternoon'],
    ['2026-11-19 18:00:00', 'Good evening'],
    ['2026-11-19 22:30:00', 'Good night'],
]);

// The Today header

test('Today greets with the companion name and shows the companion', function () {
    $this->get(route('today'))
        ->assertOk()
        ->assertSee('Good morning, Pickle')
        ->assertSee('data-test="today-companion"', false)
        ->assertSee('data-companion-type="frog"', false)
        ->assertSee('class="ink-drip"', false);
});

test('Today uses the suggested name when the companion has none', function () {
    $this->user->forceFill(['companion_name' => null])->save();

    $this->get(route('today'))->assertSee('Good morning, Pickle');

    $this->user->forceFill(['companion' => Companion::Ghost])->save();

    $this->get(route('today'))->assertSee('Good morning, Boo');
});

test('the companion is sleepy on Today at night', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-19 23:30:00', 'Asia/Manila'));

    $this->get(route('today'))
        ->assertSee('Good night, Pickle')
        ->assertSee('data-mood="sleepy"', false)
        ->assertDontSee('data-mood="idle"', false);
});

test('the companion name is escaped on Today', function () {
    $this->user->forceFill(['companion_name' => '<b>x</b>'])->save();

    $this->get(route('today'))
        ->assertDontSee('<b>x</b>', false)
        ->assertSee('&lt;b&gt;x&lt;/b&gt;', false);
});

test('the header counts the tasks left today', function () {
    $this->get(route('today'))->assertSee('Nothing due today.');

    $a = Task::factory()->dueOn('2026-11-19')->create();
    Task::factory()->dueOn('2026-11-19')->create();

    Livewire::test('pages::today.index')->assertSee('2 tasks left today');

    $a->forceFill(['completed_at' => now()])->save();

    Livewire::test('pages::today.index')->assertSee('1 task left today');
});

test('empty sections show the companion, which does not react', function () {
    $html = $this->get(route('today'))->assertSee('data-test="section-empty"', false)->getContent();

    // Only the header, sidebar and phone-bar companions listen for reactions, not the empty states.
    expect(substr_count($html, 'x-on:companion-react.window'))->toBe(3)
        ->and(substr_count($html, 'data-test="section-empty"'))->toBe(5);
});

// Reactions

test('ticking a task makes the companion happy and the header recount', function () {
    $task = Task::factory()->dueOn('2026-11-19')->create();
    Task::factory()->dueOn('2026-11-19')->create();

    Livewire::test('today.tasks')
        ->call('toggle', $task->id)
        ->assertDispatched('companion-react', mood: 'happy')
        ->assertDispatched('tasks-changed');
});

test('ticking the last task of the day makes the companion cheer', function () {
    $task = Task::factory()->dueOn('2026-11-19')->create();
    Task::factory()->dueOn('2026-11-19')->completed()->create(['completed_at' => now()]);

    Livewire::test('today.tasks')
        ->call('toggle', $task->id)
        ->assertDispatched('companion-react', mood: 'cheer');
});

test('reopening a task does not make the companion react', function () {
    $task = Task::factory()->dueOn('2026-11-19')->create(['completed_at' => now()]);

    Livewire::test('today.tasks')
        ->call('toggle', $task->id)
        ->assertNotDispatched('companion-react')
        ->assertDispatched('tasks-changed');
});

test('skipping the last open repeating task makes the companion cheer', function () {
    $task = Task::factory()->create(['title' => 'Stretch']);
    app(SaveTaskRepeat::class)->handle($this->user, $task, ['title' => 'Stretch', 'due_time' => null], ['frequency' => 'daily']);
    Task::factory()->dueOn('2026-11-19')->create(['completed_at' => now()]);

    Livewire::test('today.tasks')
        ->call('skip', $task->id)
        ->assertDispatched('companion-react', mood: 'cheer');
});

test('skipping with tasks still open does not react', function () {
    $task = Task::factory()->create(['title' => 'Stretch']);
    app(SaveTaskRepeat::class)->handle($this->user, $task, ['title' => 'Stretch', 'due_time' => null], ['frequency' => 'daily']);
    Task::factory()->dueOn('2026-11-19')->create();

    Livewire::test('today.tasks')
        ->call('skip', $task->id)
        ->assertNotDispatched('companion-react');
});

test('all done needs at least one task, and only counts this user\'s tasks', function () {
    $list = app(TaskList::class);

    expect($list->allDoneToday($this->user))->toBeFalse();

    Task::factory()->dueOn('2026-11-19')->create(['completed_at' => now()]);
    expect($list->allDoneToday($this->user))->toBeTrue();

    // Another user's open task never stops this user's cheer.
    $other = User::factory()->create();
    $this->actingAs($other);
    Task::factory()->dueOn('2026-11-19')->create();
    $this->actingAs($this->user);

    expect($list->allDoneToday($this->user))->toBeTrue()
        ->and($list->allDoneToday($other))->toBeFalse();
});

test('another user\'s task id still 404s and never makes the companion react', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    $theirs = Task::factory()->dueOn('2026-11-19')->create();
    $this->actingAs($this->user);

    Livewire::test('today.tasks')
        ->call('toggle', $theirs->id)
        ->assertNotFound()
        ->assertNotDispatched('companion-react');

    $this->actingAs($other);
    expect($theirs->fresh()->isCompleted())->toBeFalse();
});

test('ticking a task that is not on Today is happy but never cheers, and leaves the header alone', function () {
    Task::factory()->dueOn('2026-11-19')->create(['completed_at' => now()]); // Today is all done
    $later = Task::factory()->dueOn('2026-11-26')->create(['title' => 'Next week']);

    Livewire::test('pages::tasks.index')
        ->call('toggle', $later->id)
        ->assertDispatched('companion-react', mood: 'happy')
        ->assertNotDispatched('companion-react', mood: 'cheer')
        ->assertNotDispatched('tasks-changed');
});

test('ticking a Today task sends the new counts to the header', function () {
    $task = Task::factory()->dueOn('2026-11-19')->create();
    Task::factory()->dueOn('2026-11-19')->create();

    Livewire::test('today.tasks')
        ->call('toggle', $task->id)
        ->assertDispatched('tasks-changed', left: 1, total: 2);
});

test('the header shows the counts it is sent', function () {
    Task::factory()->dueOn('2026-11-19')->create();

    Livewire::test('pages::today.index')
        ->assertSee('1 task left today')
        ->dispatch('tasks-changed', left: 0, total: 1)
        ->assertSee('All done for today!');
});

test('the header and the cheer use the same count', function () {
    $list = app(TaskList::class);
    Task::factory()->dueOn('2026-11-19')->create(['completed_at' => now()]);

    expect($list->todayCounts($this->user))->toBe(['left' => 0, 'total' => 1])
        ->and($list->allDoneToday($this->user))->toBeTrue();
});
