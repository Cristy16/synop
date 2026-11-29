<?php

namespace App\Actions\PersonalCare;

use App\Models\Routine;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Set or turn off a routine's reminder time (D-075). The time is the user's local
 * time, stored as they mean it (rule 9).
 */
class UpdateRoutineReminder
{
    /**
     * @param  string|null  $time  "07:30", or null / '' to turn it off
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $user, Routine $routine, ?string $time): Routine
    {
        Gate::forUser($user)->authorize('update', $routine);

        $time = $time === null || trim($time) === '' ? null : trim($time);

        Validator::make(['remind_at' => $time], [
            'remind_at' => ['nullable', 'date_format:H:i'],
        ])->validate();

        $routine->remind_at = $time === null ? null : $time.':00';
        $routine->save();

        return $routine;
    }
}
