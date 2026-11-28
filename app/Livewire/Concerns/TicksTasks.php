<?php

namespace App\Livewire\Concerns;

use App\Actions\Schedules\MarkOccurrence;
use App\Actions\Schedules\UnmarkOccurrence;
use App\Actions\Tasks\CompleteTask;
use App\Actions\Tasks\ReopenTask;
use App\Enums\ScheduleLogStatus;
use App\Models\ScheduleLog;
use App\Models\ScheduleRule;
use App\Models\Task;
use App\Services\TaskList;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

/**
 * The checkbox and Skip button on task lists (Tasks page, Today), shared so they
 * behave the same everywhere. Only routes clicks to the right Action:
 *
 * - a debt's task opens "Record payment" (D-041);
 * - a repeating task ticks, skips or un-ticks today's occurrence (D-043);
 * - a one-off task completes or reopens;
 * - the Undo snackbar takes back the last tick or skip (D-065).
 *
 * After a change it tells the page (UI events only, rule 4):
 * - "companion-react": happy for any tick; cheer when that tick or skip finishes
 *   Today's list (only a task that is on Today can finish it);
 * - "tasks-changed" with Today's new counts, only when a Today task changed, so
 *   the Today header updates without counting again.
 *
 * Another user's id isn't found: 404 (rule 11).
 */
trait TicksTasks
{
    public function toggle(int $id): void
    {
        $task = Task::findOrFail($id);
        $user = Auth::user();

        if ($task->source_type === 'debt') {
            if (! $task->isCompleted() && $task->source_id !== null) {
                $this->dispatch('record-payment', debtId: $task->source_id);
            }

            return;
        }

        $rule = $task->currentRule();

        if ($rule !== null) {
            $today = now($user->timezone)->toDateString();

            $ticked = $this->todayStatus($rule, $today) !== ScheduleLogStatus::Done;

            $ticked
                ? app(MarkOccurrence::class)->handle($user, $rule, $today, ScheduleLogStatus::Done)
                : app(UnmarkOccurrence::class)->handle($user, $rule, $today);

            $this->tasksChanged($task, $ticked);
            $this->offerUndo($task, $ticked, 'done');

            return;
        }

        $ticked = ! $task->isCompleted();

        $ticked
            ? app(CompleteTask::class)->handle($user, $task)
            : app(ReopenTask::class)->handle($user, $task);

        $this->tasksChanged($task, $ticked);
        $this->offerUndo($task, $ticked, 'done');
    }

    /**
     * The Undo button on the snackbar (D-065): opens today's occurrence of a
     * repeating task again, or reopens a ticked one-off task. Does nothing when
     * there is nothing to undo, so a second click is harmless. Debt tasks are
     * left alone (a payment is undone on the Debts page).
     */
    #[On('undo-tick')]
    public function undoTick(int $id): void
    {
        $task = Task::findOrFail($id);
        $user = Auth::user();

        if ($task->source_type === 'debt') {
            return;
        }

        $rule = $task->currentRule();

        if ($rule !== null) {
            if ($this->todayStatus($rule, now($user->timezone)->toDateString()) === null) {
                return;
            }

            app(UnmarkOccurrence::class)->handle($user, $rule, now($user->timezone)->toDateString());
        } elseif ($task->isCompleted()) {
            app(ReopenTask::class)->handle($user, $task);
        } else {
            return;
        }

        $this->tasksChanged($task, ticked: false);
    }

    /**
     * Skip today's occurrence of a repeating task.
     */
    public function skip(int $id): void
    {
        $task = Task::findOrFail($id);
        $rule = $task->currentRule();
        $user = Auth::user();

        if ($rule !== null) {
            app(MarkOccurrence::class)->handle($user, $rule, now($user->timezone)->toDateString(), ScheduleLogStatus::Skipped);
            $this->tasksChanged($task, ticked: false, mayFinishToday: true);
            $this->offerUndo($task, true, 'skipped');
        }
    }

    /**
     * Undo a skip (or a tick): today's occurrence is open again.
     */
    public function unskip(int $id): void
    {
        $task = Task::findOrFail($id);
        $rule = $task->currentRule();
        $user = Auth::user();

        if ($rule !== null) {
            app(UnmarkOccurrence::class)->handle($user, $rule, now($user->timezone)->toDateString());
            $this->tasksChanged($task, ticked: false);
        }
    }

    /**
     * UI events only; the Actions above did the work (rule 4). Today's list is
     * counted once, and only when the task is on it.
     */
    private function tasksChanged(Task $task, bool $ticked, bool $mayFinishToday = false): void
    {
        $list = app(TaskList::class);
        $user = Auth::user();
        $counts = $list->isOnToday($user, $task) ? $list->todayCounts($user) : null;

        if ($counts !== null) {
            $this->dispatch('tasks-changed', left: $counts['left'], total: $counts['total']);
        }

        $allDone = $counts !== null && ($ticked || $mayFinishToday) && $list->allDoneToday($user, $counts);

        if ($ticked || $allDone) {
            $this->dispatch('companion-react', mood: $allDone ? 'cheer' : 'happy');
        }
    }

    /**
     * Tell the page's Undo snackbar (<x-undo-toast>) what just happened. UI only.
     *
     * @param  'done'|'skipped'  $kind
     */
    private function offerUndo(Task $task, bool $happened, string $kind): void
    {
        if ($happened) {
            $this->dispatch('task-undoable', id: $task->id, title: $task->title, kind: $kind);
        }
    }

    private function todayStatus(ScheduleRule $rule, string $today): ?ScheduleLogStatus
    {
        return ScheduleLog::where('schedule_rule_id', $rule->id)->whereDate('occurs_on', $today)->first()?->status;
    }
}
