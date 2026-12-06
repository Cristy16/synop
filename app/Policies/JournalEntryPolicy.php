<?php

namespace App\Policies;

use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class JournalEntryPolicy
{
    public function view(User $user, JournalEntry $entry): Response
    {
        return $this->owns($user, $entry);
    }

    public function update(User $user, JournalEntry $entry): Response
    {
        return $this->owns($user, $entry);
    }

    public function delete(User $user, JournalEntry $entry): Response
    {
        return $this->owns($user, $entry);
    }

    /**
     * Another user's journal entry answers 404, as if it didn't exist (CLAUDE.md rule 11).
     */
    private function owns(User $user, JournalEntry $entry): Response
    {
        return $user->id === $entry->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
