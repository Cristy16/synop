<?php

use App\Actions\Tasks\AddTask;
use App\Actions\Tasks\DeleteTask;
use App\Actions\Tasks\SaveTaskRepeat;
use App\Enums\DuePreset;
use App\Enums\Frequency;
use App\Enums\TaskFilter;
use App\Enums\TaskPriority;
use App\Livewire\Concerns\TicksTasks;
use App\Models\Task;
use App\Services\TaskList;
use App\Support\TaskGroups;
use App\Support\TaskRow;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tasks')] class extends Component {
    use TicksTasks;

    /** Whether the folded "Completed" section is open (D-068). */
    public bool $showDone = false;

    /** The task in the window; null = a new task. Locked: the browser can't swap in another id. */
    #[Locked]
    public ?int $editingId = null;

    public string $title = '';
    public string $notes = '';
    public string $due_on = '';
    public string $due_time = '';
    public string $priority = 'normal';

    /** True after tapping the "Date" chip: shows the date field. */
    public bool $pickDate = false;

    // Repeat (D-043). '' = doesn't repeat.
    public string $repeat_frequency = '';
    public string $repeat_interval = '2';
    /** @var list<string> */
    public array $repeat_weekdays = [];
    public string $repeat_day = '';
    public string $repeat_until = '';
    public bool $repeat_paused = false;

    /**
     * Every open section on one screen, in order; empty ones left out (D-068).
     *
     * @return list<array{filter: TaskFilter, groups: list<array{label: ?string, rows: list<TaskRow>}>}>
     */
    #[Computed]
    public function sections(): array
    {
        $user = Auth::user();
        $list = app(TaskList::class);
        $today = $list->today($user);
        $sections = [];

        foreach ([TaskFilter::Overdue, TaskFilter::Today, TaskFilter::Upcoming, TaskFilter::NoDate] as $filter) {
            $rows = $list->rows($user, $filter);

            if ($rows !== []) {
                $sections[] = ['filter' => $filter, 'groups' => TaskGroups::for($filter, $rows, $today, $user->timezone)];
            }
        }

        return $sections;
    }

    /**
     * The Completed section, loaded only while it's open.
     *
     * @return list<array{label: ?string, rows: list<TaskRow>}>
     */
    #[Computed]
    public function doneGroups(): array
    {
        if (! $this->showDone) {
            return [];
        }

        $user = Auth::user();
        $list = app(TaskList::class);

        return TaskGroups::for(TaskFilter::Done, $list->rows($user, TaskFilter::Done), $list->today($user), $user->timezone);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        return app(TaskList::class)->counts(Auth::user());
    }

    #[Computed]
    public function editing(): ?Task
    {
        return $this->editingId === null ? null : Task::findOrFail($this->editingId);
    }

    #[On('debt-paid')]
    public function refreshAfterPayment(): void
    {
        // Re-render: a paid-off debt's task is now completed.
    }

    /**
     * Open the window for a new task, due today unless changed.
     */
    public function create(TaskList $taskList): void
    {
        $this->resetForm();
        $this->due_on = $taskList->today(Auth::user());

        Flux::modal('task-form')->show();
    }

    public function edit(int $id, TaskList $taskList): void
    {
        $task = Task::findOrFail($id);

        $this->resetForm();
        $this->editingId = $task->id;
        $this->title = $task->title;
        $this->notes = $task->notes ?? '';
        $this->due_on = $task->due_on?->toDateString() ?? '';
        // MySQL returns 08:00:00; the form and the Action use 08:00.
        $this->due_time = $task->due_time === null ? '' : substr($task->due_time, 0, 5);
        $this->priority = $task->priority->value;
        // A date no shortcut matches shows in the date field.
        $this->pickDate = $this->due_on !== '' && $this->shortcutFor($this->due_on, $taskList->today(Auth::user())) === null;

        if ($rule = $task->currentRule()) {
            $this->repeat_frequency = $rule->frequency->value;
            $this->repeat_interval = (string) ($rule->interval ?? 2);
            $this->repeat_weekdays = array_map('strval', $rule->weekdays ?? []);
            $this->repeat_day = (string) ($rule->day_of_month ?? '');
            $this->repeat_until = $rule->ends_on?->toDateString() ?? '';
            $this->repeat_paused = $rule->isPaused();
        }

        Flux::modal('task-form')->show();
    }

    /**
     * A "When" chip: Today, Tomorrow, Next week, Date (shows the date field) or No date.
     * Only fills the form; Add or Save does the rest.
     */
    public function setDue(string $preset, TaskList $taskList): void
    {
        $preset = DuePreset::tryFrom($preset);

        if ($preset === null) {
            return;
        }

        $this->resetValidation('due_on');
        $this->pickDate = $preset === DuePreset::Pick;

        if (! $this->pickDate) {
            $this->due_on = $preset->dueOn($taskList->today(Auth::user())) ?? '';
        }
    }

    public function setPriority(string $priority): void
    {
        if (TaskPriority::tryFrom($priority) !== null) {
            $this->priority = $priority;
        }
    }

    public function save(AddTask $addTask, SaveTaskRepeat $saveTaskRepeat, TaskList $taskList): void
    {
        $this->resetValidation();
        $user = Auth::user();
        $frequency = Frequency::tryFrom($this->repeat_frequency);

        $taskInput = [
            'title' => trim($this->title),
            'notes' => $this->notes === '' ? null : $this->notes,
            'due_on' => $this->due_on === '' ? null : $this->due_on,
            'due_time' => $this->due_time === '' ? null : $this->due_time,
            'priority' => $this->priority,
        ];

        $repeat = $this->repeat_frequency === '' ? null : [
            'frequency' => $this->repeat_frequency,
            'interval' => $frequency === Frequency::EveryNDays ? $this->repeat_interval : null,
            'weekdays' => $frequency === Frequency::Weekly ? array_map('intval', $this->repeat_weekdays) : null,
            'day_of_month' => $frequency === Frequency::Monthly ? $this->repeat_day : null,
            'ends_on' => $this->repeat_until === '' ? null : $this->repeat_until,
            'paused' => $this->repeat_paused,
        ];

        $adding = $this->editingId === null;

        try {
            $adding
                ? $addTask->handle($user, $taskInput, $repeat)
                : $saveTaskRepeat->handle($user, Task::findOrFail($this->editingId), $taskInput, $repeat);
        } catch (ValidationException $e) {
            // The schedule Actions name their fields differently from this form.
            $names = ['frequency' => 'repeat_frequency', 'interval' => 'repeat_interval', 'weekdays' => 'repeat_weekdays',
                'day_of_month' => 'repeat_day', 'ends_on' => 'repeat_until', 'starts_on' => 'repeat_frequency'];

            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(
                fn (array $messages, string $key) => [$names[explode('.', $key)[0]] ?? $key => $messages]
            )->all());
        }

        $this->closeForm();

        Flux::toast(variant: 'success', text: match (true) {
            ! $adding => __('Task saved.'),
            $repeat !== null => __('Task added.'),
            default => __('Added to :section.', ['section' => __(TaskFilter::forDueOn($taskInput['due_on'], $taskList->today($user))->label())]),
        });
    }

    public function delete(DeleteTask $deleteTask): void
    {
        $task = Task::findOrFail($this->editingId);

        $deleteTask->handle(Auth::user(), $task);

        Flux::modal('confirm-delete-task')->close();
        $this->closeForm();

        Flux::toast(text: __('Task deleted.'));
    }

    /**
     * The shortcut chip that gives this date, if any.
     */
    private function shortcutFor(string $dueOn, string $today): ?DuePreset
    {
        foreach ([DuePreset::Today, DuePreset::Tomorrow, DuePreset::NextWeek] as $preset) {
            if ($preset->dueOn($today) === $dueOn) {
                return $preset;
            }
        }

        return null;
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'title', 'notes', 'due_on', 'due_time', 'priority', 'pickDate',
            'repeat_frequency', 'repeat_interval', 'repeat_weekdays', 'repeat_day', 'repeat_until', 'repeat_paused');
    }

    private function closeForm(): void
    {
        Flux::modal('task-form')->close();
        $this->resetForm();
    }
}; ?>

@php
    $tz = auth()->user()->timezone;
    $today = now($tz)->toDateString();
    $repeating = Frequency::tryFrom($repeat_frequency);
    $adding = $editingId === null;
    $editingSource = $this->editing ? (new TaskRow($this->editing))->sourceLink() : null;
    $doneCount = $this->counts[TaskFilter::Done->value];

    // Which "When" chip is lit: Date while picking or for a date no shortcut gives.
    $whenOn = match (true) {
        $pickDate => DuePreset::Pick,
        $due_on === '' => DuePreset::None,
        default => collect([DuePreset::Today, DuePreset::Tomorrow, DuePreset::NextWeek])
            ->first(fn ($preset) => $preset->dueOn($today) === $due_on) ?? DuePreset::Pick,
    };

    // A round toggle; the picked one is the companion's accent fill.
    $chip = 'inline-flex min-h-9 items-center gap-1 rounded-full border-2 px-3 text-sm font-bold transition';
    $chipOn = 'border-companion bg-companion text-ink';
    $chipOff = 'border-line text-muted hover:text-zinc-800 dark:hover:text-white';
@endphp

<section class="mx-auto w-full max-w-2xl space-y-6 pb-20">
    <div class="flex items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('Tasks') }}</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create" class="max-sm:hidden" data-test="add-task-button">
            {{ __('Add task') }}
        </flux:button>
    </div>

    {{-- One screen: Overdue, Today, Upcoming, No date, then Completed folded (D-068) --}}
    @forelse ($this->sections as $section)
        @php $filter = $section['filter']; $count = $this->counts[$filter->value]; @endphp
        <div class="space-y-2" wire:key="section-{{ $filter->value }}" data-test="section-{{ $filter->value }}">
            <h2 @class([
                'px-3 text-sm font-black uppercase tracking-wide',
                'text-red-600 dark:text-red-400' => $filter === TaskFilter::Overdue,
            ])>
                {{ __($filter->label()) }}
                @if ($count > 0)<span class="ms-1 font-bold tabular-nums text-muted">{{ $count }}</span>@endif
            </h2>

            @foreach ($section['groups'] as $group)
                <div class="space-y-1.5" wire:key="group-{{ $filter->value }}-{{ $group['label'] ?? 'all' }}">
                    @if ($group['label'])
                        <h3 class="px-3 text-xs font-bold text-muted" data-test="group-heading">{{ __($group['label']) }}</h3>
                    @endif
                    <ul class="ink-card divide-y divide-line overflow-hidden">
                        @foreach ($group['rows'] as $row)
                            @include('partials.tasks.row', ['row' => $row, 'today' => $today, 'tz' => $tz, 'mode' => 'page', 'current' => $filter])
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @empty
        <div class="ink-card pt-6" data-test="empty-state">
            <x-empty-state :message="__('Nothing to do. Tap + to add a task.')" />
        </div>
    @endforelse

    @if ($doneCount > 0)
        <div class="space-y-2" data-test="section-done">
            <button
                type="button"
                wire:click="$toggle('showDone')"
                aria-expanded="{{ $showDone ? 'true' : 'false' }}"
                class="flex items-center gap-1 px-3 text-sm font-black uppercase tracking-wide text-muted hover:text-zinc-800 dark:hover:text-white"
                data-test="toggle-done"
            >
                <flux:icon :name="$showDone ? 'chevron-down' : 'chevron-right'" variant="micro" />
                {{ __('Completed') }}
                <span class="ms-1 font-bold tabular-nums">{{ $doneCount }}</span>
            </button>

            @foreach ($this->doneGroups as $group)
                <div class="space-y-1.5" wire:key="group-done-{{ $group['label'] ?? 'all' }}">
                    @if ($group['label'])
                        <h3 class="px-3 text-xs font-bold text-muted" data-test="group-heading">{{ __($group['label']) }}</h3>
                    @endif
                    <ul class="ink-card divide-y divide-line overflow-hidden">
                        @foreach ($group['rows'] as $row)
                            @include('partials.tasks.row', ['row' => $row, 'today' => $today, 'tz' => $tz, 'mode' => 'page', 'current' => TaskFilter::Done])
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endif

    {{-- The round + button, above the phone's bottom nav --}}
    <button
        type="button"
        wire:click="create"
        class="fixed end-4 bottom-[calc(5.5rem+env(safe-area-inset-bottom))] z-30 grid size-14 place-items-center rounded-full border-2 border-ink bg-companion text-ink shadow-lg transition hover:scale-105 lg:end-8 lg:bottom-8"
        aria-label="{{ __('Add task') }}"
        data-test="add-task-fab"
    >
        <flux:icon name="plus" class="size-7" />
    </button>

    {{-- New / Edit window: the same form for both (D-068) --}}
    <flux:modal name="task-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $adding ? __('New task') : __('Edit task') }}</flux:heading>

            <flux:input wire:model="title" :label="__('Title')" :placeholder="__('What needs doing?')" autofocus autocomplete="off" data-test="task-title" />

            <flux:textarea wire:model="notes" :label="__('Notes')" :placeholder="__('Optional')" rows="2" />

            {{-- When --}}
            <div class="space-y-2">
                <flux:label>{{ __('When') }}</flux:label>

                @if ($repeating)
                    <flux:text class="text-sm">{{ __('Set by the repeat below.') }}</flux:text>
                @else
                    <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('When is it due?') }}">
                        @foreach (DuePreset::editor() as $preset)
                            <button
                                type="button"
                                wire:click="setDue('{{ $preset->value }}')"
                                aria-pressed="{{ $preset === $whenOn ? 'true' : 'false' }}"
                                @class([$chip, $chipOn => $preset === $whenOn, $chipOff => $preset !== $whenOn])
                                data-test="set-due-{{ $preset->value }}"
                            >
                                @if ($preset === DuePreset::Pick)<flux:icon name="calendar" variant="micro" />@endif
                                {{ __($preset->label()) }}
                            </button>
                        @endforeach
                    </div>

                    @if ($whenOn === DuePreset::Pick)
                        <div class="max-w-56">
                            <flux:input wire:model="due_on" type="date" :aria-label="__('Due date')" data-test="task-date" />
                        </div>
                    @endif
                    <flux:error name="due_on" />
                @endif

                <div class="max-w-56 pt-1">
                    <flux:input wire:model="due_time" type="time" :label="__('Time (optional)')" />
                </div>
            </div>

            {{-- Priority --}}
            <div class="space-y-2">
                <flux:label>{{ __('Priority') }}</flux:label>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Priority') }}">
                    @foreach (TaskPriority::cases() as $option)
                        @php $on = $priority === $option->value; $high = $option === TaskPriority::High; @endphp
                        <button
                            type="button"
                            wire:click="setPriority('{{ $option->value }}')"
                            aria-pressed="{{ $on ? 'true' : 'false' }}"
                            @class([
                                $chip,
                                'border-red-500 bg-red-500 text-white' => $on && $high,
                                $chipOn => $on && ! $high,
                                $chipOff => ! $on,
                            ])
                            data-test="set-priority-{{ $option->value }}"
                        >
                            @if ($high)<flux:icon name="flag" variant="micro" />@endif
                            {{ __($option->label()) }}
                        </button>
                    @endforeach
                </div>
                <flux:error name="priority" />
            </div>

            {{-- Repeat (not for tasks made by a debt or activity) --}}
            @if ($adding || $this->editing?->source_type === null)
                <div class="space-y-4 rounded-2xl border-2 border-line p-4" data-test="repeat-section">
                    <flux:select wire:model.live="repeat_frequency" :label="__('Repeat')">
                        <flux:select.option value="">{{ __('Doesn\'t repeat') }}</flux:select.option>
                        @foreach (Frequency::cases() as $option)
                            <flux:select.option :value="$option->value">{{ __($option->label()) }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    @if ($repeating === Frequency::EveryNDays)
                        <flux:input wire:model="repeat_interval" type="number" min="2" max="365" :label="__('Every how many days?')" />
                    @elseif ($repeating === Frequency::Weekly)
                        <flux:checkbox.group wire:model="repeat_weekdays" :label="__('On')" variant="pills" data-test="weekday-pills">
                            @foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $value => $name)
                                <flux:checkbox :value="(string) $value" :label="__($name)" />
                            @endforeach
                        </flux:checkbox.group>
                    @elseif ($repeating === Frequency::Monthly)
                        <flux:input wire:model="repeat_day" type="number" min="1" max="31" :label="__('Day of the month')"
                            :description="__('29–31 fall on the last day of shorter months.')" />
                    @endif

                    @if ($repeating)
                        <flux:input wire:model="repeat_until" type="date" :label="__('Until')" :description="__('Optional')" />
                        @unless ($adding)
                            <flux:switch wire:model="repeat_paused" :label="__('Paused')" align="left" />
                        @endunless
                    @endif
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                @if ($this->editing?->isSourceProtected())
                    <flux:text class="text-sm" data-test="protected-message">
                        {{ __('To remove this task, delete the :source instead.', ['source' => __($editingSource['label'] ?? $this->editing->source_type)]) }}
                        @if ($editingSource)
                            <a href="{{ $editingSource['url'] }}" wire:navigate class="font-bold underline" data-test="protected-source-link">{{ __('Go there') }}</a>
                        @endif
                    </flux:text>
                @elseif ($this->editing)
                    <flux:modal.trigger name="confirm-delete-task">
                        <flux:button variant="danger" data-test="delete-task-button">{{ __('Delete') }}</flux:button>
                    </flux:modal.trigger>
                @endif

                <div class="ms-auto flex gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" data-test="save-task-button">{{ $adding ? __('Add') : __('Save') }}</flux:button>
                </div>
            </div>
        </form>
    </flux:modal>

    {{-- Delete confirm: a real window instead of the browser's popup (D-065) --}}
    @if ($this->editing && ! $this->editing->isSourceProtected())
        <flux:modal name="confirm-delete-task" class="w-full max-w-sm">
            <div class="space-y-5">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('Delete this task?') }}</flux:heading>
                    <flux:text>{{ __('“:title” will be erased. This can\'t be undone.', ['title' => $this->editing->title]) }}</flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Keep it') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="delete" data-test="confirm-delete-button">{{ __('Delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif

    <x-undo-toast above-fab />

    <livewire:finance.record-payment />
</section>
