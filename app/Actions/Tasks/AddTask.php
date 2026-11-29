<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Tasks page's "New task" window (D-068): makes a task and, if asked, its
 * repeat, in one database transaction (rule 12). A bad repeat adds nothing.
 */
class AddTask
{
    public function __construct(
        private CreateTask $createTask,
        private SaveTaskRepeat $saveTaskRepeat,
    ) {}

    /**
     * @param  array<string, mixed>  $taskInput  title, notes, due_on, due_time, priority (see CreateTask)
     * @param  array<string, mixed>|null  $repeat  null = doesn't repeat (see SaveTaskRepeat)
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $taskInput, ?array $repeat): Task
    {
        return DB::transaction(function () use ($user, $taskInput, $repeat) {
            // A repeating task's date comes from its schedule (DATABASE §3.3).
            $task = $this->createTask->handle($user, $repeat === null ? $taskInput : [...$taskInput, 'due_on' => null]);

            if ($repeat !== null) {
                // Starts the schedule through CreateSchedule (rule 15).
                $this->saveTaskRepeat->handle($user, $task, $taskInput, $repeat);
            }

            return $task;
        });
    }
}
