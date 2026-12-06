<?php

namespace App\Actions\Journal;

use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class DeleteJournalEntry
{
    /**
     * Deletes an entry for good. Someone else's entry answers 404 (rule 11).
     *
     * @throws AuthorizationException
     */
    public function handle(User $user, int $id): void
    {
        $entry = JournalEntry::query()->findOrFail($id);
        Gate::forUser($user)->authorize('delete', $entry);

        $entry->delete();
    }
}
