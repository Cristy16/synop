<?php

namespace App\Actions\Notifications;

use App\Actions\PersonalCare\TakeVitaminDose;
use App\Actions\Schedules\MarkOccurrence;
use App\Enums\ReminderKind;
use App\Enums\ScheduleLogStatus;
use App\Models\ReminderLog;
use App\Models\RoutineStep;
use App\Models\User;
use App\Models\VitaminDose;
use App\Services\ScheduledItems;
use App\Support\ScheduledItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The Done and Snooze buttons on a reminder push (D-075).
 *
 * - Done, dose: today's dose is marked taken (TakeVitaminDose: tablets go down).
 * - Done, routine: every one of today's steps of that routine not yet done or skipped is marked done.
 * - Snooze: the reminder comes again in ten minutes.
 *
 * Only for a reminder from the user's own today, and not one already handled.
 * One database transaction (rule 12).
 */
class HandleReminder
{
    public const SNOOZE_MINUTES = 10;

    public function __construct(
        private TakeVitaminDose $takeDose,
        private MarkOccurrence $mark,
        private ScheduledItems $scheduled,
    ) {}

    /**
     * @param  'done'|'snooze'  $action
     *
     * @throws AuthorizationException when it isn't the user's
     * @throws ValidationException when it's from another day, already handled, or has no buttons
     */
    public function handle(User $user, ReminderLog $log, string $action): void
    {
        Gate::forUser($user)->authorize('update', $log);

        $today = now($user->timezone)->toDateString();

        if (! $log->kind->hasActions() || $log->on_date->toDateString() !== $today || $log->handled_at !== null) {
            throw ValidationException::withMessages(['reminder' => __('This reminder can\'t be changed any more.')]);
        }

        DB::transaction(function () use ($user, $log, $action, $today) {
            if ($action === 'snooze') {
                $log->snoozed_until = now()->addMinutes(self::SNOOZE_MINUTES)->toImmutable();
                $log->save();

                return;
            }

            match ($log->kind) {
                ReminderKind::Dose => $this->doseDone($user, (int) $log->remindable_id, $today),
                ReminderKind::Routine => $this->routineDone($user, (int) $log->remindable_id, $today),
                ReminderKind::CareAlert => null,
            };

            $log->handled_at = now()->toImmutable();
            $log->snoozed_until = null;
            $log->save();
        });
    }

    private function doseDone(User $user, int $doseId, string $today): void
    {
        $item = $this->scheduled->on($user, $today, 'vitamin_dose')
            ->first(fn (ScheduledItem $item) => $item->item instanceof VitaminDose && $item->item->id === $doseId);

        // Already ticked or skipped in the app: leave it as it is.
        if ($item !== null && $item->status() === null) {
            $this->takeDose->handle($user, $item->rule, ScheduleLogStatus::Done);
        }
    }

    private function routineDone(User $user, int $routineId, string $today): void
    {
        $this->scheduled->on($user, $today, 'routine_step')
            ->filter(fn (ScheduledItem $item) => $item->item instanceof RoutineStep && $item->item->routine_id === $routineId && $item->status() === null)
            ->each(fn (ScheduledItem $item) => $this->mark->handle($user, $item->rule, $today, ScheduleLogStatus::Done));
    }
}
