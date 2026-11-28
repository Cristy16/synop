<?php

use App\Actions\Tasks\CreateTask;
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
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Tasks')] class extends Component {
    use TicksTasks;

    /** The open tab, kept in the address bar (?filter=overdue). */
    #[Url]
    public string $filter = 'today';

    public string $quickTitle = '';

    /** The quick-add date chip (a DuePreset value); '' = the open tab's default (D-064). */
    public string $quickDue = '';

    /** The date picked when the chip is "Pick date". */
    public string $quickDate = '';

    public bool $quickHigh = false;

    /** The task in the edit window. Locked: the browser can't swap in another id. */
    #[Locked]
    public ?int $editingId = null;

    public string $title = '';
    public string $notes = '';
    public string $due_on = '';
    public string $due_time = '';
    public string $priority = 'normal';

    // Repeat (D-043). '' = doesn't repeat.
    public string $repeat_frequency = '';
    public string $repeat_interval = '2';
    /** @var list<string> */
    public array $repeat_weekdays = [];
    public string $repeat_day = '';
    public string $repeat_until = '';
    public bool $repeat_paused = false;

    public function currentFilter(): TaskFilter
    {
        return TaskFilter::tryFrom($this->filter) ?? TaskFilter::Today;
    }

    /**
     * The chip in use: the one tapped, or the open tab's default.
     */
    public function quickPreset(): DuePreset
    {
        $picked = DuePreset::tryFrom($this->quickDue);

        return $picked !== null && in_array($picked, DuePreset::quickAdd(), true)
            ? $picked
            : $this->currentFilter()->quickAddDefault();
    }

    /**
     * A new tab: its own default chip again.
     */
    public function updatedFilter(): void
    {
        $this->reset('quickDue', 'quickDate');
        $this->resetValidation('quickDate');
    }

    /**
     * @return list<TaskRow>
     */
    #[Computed]
    public function rows(): array
    {
        return app(TaskList::class)->rows(Auth::user(), $this->currentFilter());
    }

    /**
     * The open tab's rows under headings (Upcoming and Done), or one plain group.
     *
     * @return list<array{label: ?string, rows: list<TaskRow>}>
     */
    #[Computed]
    public function groups(): array
    {
        $user = Auth::user();

        return TaskGroups::for($this->currentFilter(), $this->rows, app(TaskList::class)->today($user), $user->timezone);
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

    /**
     * Quick-add: a title, the date chip and the High toggle (D-064).
     */
    public function add(CreateTask $createTask, TaskList $taskList): void
    {
        $user = Auth::user();
        $today = $taskList->today($user);
        $preset = $this->quickPreset();

        if ($preset === DuePreset::Pick && $this->quickDate === '') {
            throw ValidationException::withMessages(['quickDate' => __('Pick a date.')]);
        }

        $dueOn = $preset->dueOn($today, $this->quickDate);

        try {
            $createTask->handle($user, [
                'title' => trim($this->quickTitle),
                'due_on' => $dueOn,
                'priority' => $this->quickHigh ? TaskPriority::High->value : TaskPriority::Normal->value,
            ]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(array_filter([
                'quickTitle' => $e->errors()['title'] ?? [],
                'quickDate' => $e->errors()['due_on'] ?? [],
            ]));
        }

        $this->reset('quickTitle', 'quickDue', 'quickDate', 'quickHigh');

        Flux::toast(variant: 'success', text: __('Added to :tab.', ['tab' => __(TaskFilter::forDueOn($dueOn, $today)->label())]));
    }

    #[On('debt-paid')]
    public function refreshAfterPayment(): void
    {
        // Re-render: a paid-off debt's task is now completed.
    }

    public function edit(int $id): void
    {
        $task = Task::findOrFail($id);

        $this->resetValidation();
        $this->resetRepeat();
        $this->editingId = $task->id;
        $this->title = $task->title;
        $this->notes = $task->notes ?? '';
        $this->due_on = $task->due_on?->toDateString() ?? '';
        // MySQL returns 08:00:00; the form and the Action use 08:00.
        $this->due_time = $task->due_time === null ? '' : substr($task->due_time, 0, 5);
        $this->priority = $task->priority->value;

        if ($rule = $task->currentRule()) {
            $this->repeat_frequency = $rule->frequency->value;
            $this->repeat_interval = (string) ($rule->interval ?? 2);
            $this->repeat_weekdays = array_map('strval', $rule->weekdays ?? []);
            $this->repeat_day = (string) ($rule->day_of_month ?? '');
            $this->repeat_until = $rule->ends_on?->toDateString() ?? '';
            $this->repeat_paused = $rule->isPaused();
        }

        Flux::modal('edit-task')->show();
    }

    /**
     * A date shortcut in the edit window (Today, Tomorrow, Next week, or none to clear).
     * Only fills the form; Save does the rest.
     */
    public function setDue(string $preset, TaskList $taskList): void
    {
        $preset = DuePreset::tryFrom($preset);

        if ($preset === null || $preset === DuePreset::Pick) {
            return;
        }

        $this->due_on = $preset->dueOn($taskList->today(Auth::user())) ?? '';
        $this->resetValidation('due_on');
    }

    public function save(SaveTaskRepeat $saveTaskRepeat): void
    {
        $this->resetValidation();
        $task = Task::findOrFail($this->editingId);
        $frequency = Frequency::tryFrom($this->repeat_frequency);

        $repeat = $this->repeat_frequency === '' ? null : [
            'frequency' => $this->repeat_frequency,
            'interval' => $frequency === Frequency::EveryNDays ? $this->repeat_interval : null,
            'weekdays' => $frequency === Frequency::Weekly ? array_map('intval', $this->repeat_weekdays) : null,
            'day_of_month' => $frequency === Frequency::Monthly ? $this->repeat_day : null,
            'ends_on' => $this->repeat_until === '' ? null : $this->repeat_until,
            'paused' => $this->repeat_paused,
        ];

        try {
            $saveTaskRepeat->handle(Auth::user(), $task, [
                'title' => trim($this->title),
                'notes' => $this->notes === '' ? null : $this->notes,
                'due_on' => $this->due_on === '' ? null : $this->due_on,
                'due_time' => $this->due_time === '' ? null : $this->due_time,
                'priority' => $this->priority,
            ], $repeat);
        } catch (ValidationException $e) {
            // The schedule Actions name their fields differently from this form.
            $names = ['frequency' => 'repeat_frequency', 'interval' => 'repeat_interval', 'weekdays' => 'repeat_weekdays',
                'day_of_month' => 'repeat_day', 'ends_on' => 'repeat_until', 'starts_on' => 'repeat_frequency'];

            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(
                fn (array $messages, string $key) => [$names[explode('.', $key)[0]] ?? $key => $messages]
            )->all());
        }

        $this->closeEditor();

        Flux::toast(variant: 'success', text: __('Task saved.'));
    }

    public function delete(DeleteTask $deleteTask): void
    {
        $task = Task::findOrFail($this->editingId);

        $deleteTask->handle(Auth::user(), $task);

        Flux::modal('confirm-delete-task')->close();
        $this->closeEditor();

        Flux::toast(text: __('Task deleted.'));
    }

    private function resetRepeat(): void
    {
        $this->reset('repeat_frequency', 'repeat_interval', 'repeat_weekdays', 'repeat_day', 'repeat_until', 'repeat_paused');
    }

    private function closeEditor(): void
    {
        Flux::modal('edit-task')->close();

        $this->reset('editingId', 'title', 'notes', 'due_on', 'due_time', 'priority');
        $this->resetRepeat();
    }
}; ?>

@php
    $tz = auth()->user()->timezone;
    $today = now($tz)->toDateString();
    $current = $this->currentFilter();
    $repeating = Frequency::tryFrom($repeat_frequency);
    $quickPreset = $this->quickPreset();
    $editingSource = $this->editing ? (new TaskRow($this->editing))->sourceLink() : null;
    // A small round toggle; the picked one is the companion's accent fill.
    $chip = 'inline-flex items-center gap-1 rounded-full border-2 px-2.5 py-1 text-xs font-bold transition sm:px-3';
    $chipOn = 'border-companion bg-companion text-ink';
    $chipOff = 'border-line text-muted hover:text-zinc-800 dark:hover:text-white';
@endphp

<section class="mx-auto w-full max-w-2xl space-y-4">
    <flux:heading size="xl" level="1">{{ __('Tasks') }}</flux:heading>

    {{-- Tabs: scroll sideways on narrow phones --}}
    <nav class="ink-tabs -mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1" aria-label="{{ __('Filter tasks') }}">
        @foreach (TaskFilter::cases() as $tab)
            <flux:button
                size="sm"
                :variant="$tab === $current ? 'primary' : 'ghost'"
                wire:click="$set('filter', '{{ $tab->value }}')"
                class="shrink-0"
                :aria-current="$tab === $current ? 'page' : null"
                data-test="tab-{{ $tab->value }}"
            >
                {{ __($tab->label()) }}
                @if ($this->counts[$tab->value] > 0 && $tab !== TaskFilter::Done)
                    <span @class(['ms-1 tabular-nums', 'text-red-500' => $tab === TaskFilter::Overdue && $tab !== $current])>
                        {{ $this->counts[$tab->value] }}
                    </span>
                @endif
            </flux:button>
        @endforeach
    </nav>

    {{-- Quick-add: title, then when it's due and whether it's important (D-064) --}}
    <form wire:submit="add" class="space-y-2">
        <div class="flex gap-2">
            <div class="flex-1">
                <flux:input
                    wire:model="quickTitle"
                    :placeholder="$quickPreset === DuePreset::Today ? __('Add a task for today…') : __('Add a task…')"
                    :aria-label="__('New task')"
                    autocomplete="off"
                    data-test="quick-add-input"
                />
                <flux:error name="quickTitle" />
            </div>
            <flux:button type="submit" variant="primary" icon="plus" :aria-label="__('Add')" />
        </div>

        {{-- One line that scrolls sideways on narrow phones, like the tabs --}}
        <div class="-mx-1 flex items-center gap-1.5 overflow-x-auto px-1 pb-1 *:shrink-0" role="group" aria-label="{{ __('When is it due?') }}">
            @foreach (DuePreset::quickAdd() as $preset)
                <button
                    type="button"
                    wire:click="$set('quickDue', '{{ $preset->value }}')"
                    aria-pressed="{{ $preset === $quickPreset ? 'true' : 'false' }}"
                    @class([$chip, $chipOn => $preset === $quickPreset, $chipOff => $preset !== $quickPreset])
                    data-test="quick-due-{{ $preset->value }}"
                >
                    @if ($preset === DuePreset::Pick)<flux:icon name="calendar" variant="micro" />@endif
                    {{ __($preset->label()) }}
                </button>
            @endforeach

            <span class="mx-1 hidden h-5 w-px bg-line sm:block" aria-hidden="true"></span>

            <button
                type="button"
                wire:click="$toggle('quickHigh')"
                aria-pressed="{{ $quickHigh ? 'true' : 'false' }}"
                @class([$chip, 'border-red-500 bg-red-500 text-white' => $quickHigh, $chipOff => ! $quickHigh])
                data-test="quick-high"
            >
                <flux:icon name="flag" variant="micro" />
                {{-- Just the flag on phones, so the chips fit on one line --}}
                <span class="sr-only sm:not-sr-only">{{ __('High priority') }}</span>
            </button>
        </div>

        @if ($quickPreset === DuePreset::Pick)
            <div class="max-w-48">
                <flux:input wire:model="quickDate" type="date" size="sm" :aria-label="__('Due date')" data-test="quick-date" />
                <flux:error name="quickDate" />
            </div>
        @endif
    </form>

    {{-- List: one card per group (Upcoming and Done have headings) --}}
    <div class="space-y-4">
        @forelse ($this->groups as $group)
            <div class="space-y-2" wire:key="group-{{ $current->value }}-{{ $group['label'] ?? 'all' }}">
                @if ($group['label'])
                    <h2 class="px-3 text-xs font-bold uppercase tracking-wide text-muted" data-test="group-heading">
                        {{ __($group['label']) }}
                        <span class="ms-1 tabular-nums">{{ count($group['rows']) }}</span>
                    </h2>
                @endif
                <ul class="ink-card divide-y divide-line overflow-hidden">
                    @foreach ($group['rows'] as $row)
                        @include('partials.tasks.row', ['row' => $row, 'today' => $today, 'tz' => $tz, 'mode' => 'page', 'current' => $current])
                    @endforeach
                </ul>
            </div>
        @empty
            <div class="ink-card pt-6" data-test="empty-state">
                <x-empty-state :message="__($current->emptyMessage())" />
            </div>
        @endforelse
    </div>

    {{-- Edit window --}}
    <flux:modal name="edit-task" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ __('Edit task') }}</flux:heading>

            <flux:input wire:model="title" :label="__('Title')" required />

            <flux:textarea wire:model="notes" :label="__('Notes')" rows="3" />

            <div class="space-y-2">
                <div class="grid grid-cols-2 gap-3">
                    @if ($repeating)
                        <div>
                            <flux:label>{{ __('Due date') }}</flux:label>
                            <flux:text class="mt-3 text-sm">{{ __('Set by the repeat') }}</flux:text>
                        </div>
                    @else
                        {{-- .live so the shortcut highlight below follows a typed date --}}
                        <flux:input wire:model.live="due_on" type="date" :label="__('Due date')" />
                    @endif
                    <flux:input wire:model="due_time" type="time" :label="__('Time')" />
                </div>

                @unless ($repeating)
                    <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Date shortcuts') }}">
                        @foreach (DuePreset::editor() as $preset)
                            @php $on = $due_on !== '' && $due_on === $preset->dueOn($today); @endphp
                            <button
                                type="button"
                                wire:click="setDue('{{ $preset->value }}')"
                                @class([$chip, $chipOn => $on, $chipOff => ! $on])
                                data-test="set-due-{{ $preset->value }}"
                            >{{ __($preset->label()) }}</button>
                        @endforeach
                        @if ($due_on !== '')
                            <button type="button" wire:click="setDue('none')" @class([$chip, $chipOff]) data-test="set-due-none">
                                <flux:icon name="x-mark" variant="micro" />
                                {{ __('Clear') }}
                            </button>
                        @endif
                    </div>
                @endunless
            </div>

            <flux:select wire:model="priority" :label="__('Priority')">
                @foreach (TaskPriority::cases() as $option)
                    <flux:select.option :value="$option->value">{{ __($option->label()) }}</flux:select.option>
                @endforeach
            </flux:select>

            {{-- Repeat (not for tasks made by a debt or activity) --}}
            @if ($this->editing && $this->editing->source_type === null)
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
                        <flux:switch wire:model="repeat_paused" :label="__('Paused')" align="left" />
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
                    <flux:button type="submit" variant="primary" data-test="save-task-button">{{ __('Save') }}</flux:button>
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

    <x-undo-toast />

    <livewire:finance.record-payment />
</section>
