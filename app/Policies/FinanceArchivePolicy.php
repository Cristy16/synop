<?php

namespace App\Policies;

use App\Models\FinanceArchive;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class FinanceArchivePolicy
{
    public function view(User $user, FinanceArchive $archive): Response
    {
        return $this->owns($user, $archive);
    }

    /**
     * Undo a fresh start: only the user's latest one (D-070).
     */
    public function delete(User $user, FinanceArchive $archive): Response
    {
        $owns = $this->owns($user, $archive);

        if ($owns->denied()) {
            return $owns;
        }

        return $archive->isLatest()
            ? Response::allow()
            : Response::deny(__('Only your latest fresh start can be undone.'));
    }

    private function owns(User $user, FinanceArchive $archive): Response
    {
        return $user->id === $archive->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
