<?php

namespace App\Actions\Journal;

use App\Actions\Vault\VaultWriteLimit;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateJournalEntry
{
    /**
     * Changes an entry. Someone else's entry answers 404 (rule 11).
     *
     * @param  array<string, mixed>  $input  as CreateJournalEntry
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $user, int $id, array $input): JournalEntry
    {
        $entry = JournalEntry::query()->findOrFail($id);
        Gate::forUser($user)->authorize('update', $entry);

        $data = JournalRules::validate($user, $input);

        VaultWriteLimit::hit($user);

        $entry->update($data);

        return $entry;
    }
}
