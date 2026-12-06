<?php

namespace App\Actions\Journal;

use App\Actions\Vault\VaultWriteLimit;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class CreateJournalEntry
{
    /**
     * A new entry. Several per day are fine (D-084).
     *
     * @param  array<string, mixed>  $input  entry_on + (title, body, mood) or payload, per the lock switch
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $input): JournalEntry
    {
        $data = JournalRules::validate($user, $input);

        VaultWriteLimit::hit($user);

        return JournalEntry::create($data);
    }
}
