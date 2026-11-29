<?php

namespace App\Policies;

use App\Models\ReminderLog;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReminderLogPolicy
{
    public function update(User $user, ReminderLog $log): Response
    {
        return $user->id === $log->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
