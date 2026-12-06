<?php

namespace App\Actions\Journal;

use App\Models\JournalEntry;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SetJournalLock
{
    /**
     * Flips the "Lock journal" switch (D-084). From now on new entries must come
     * in the new form (JournalRules). Existing entries are then converted in
     * batches by ConvertJournalEntries; until that's done the journal holds both
     * kinds, which every reader handles.
     *
     * @return int how many entries still need converting
     *
     * @throws ValidationException
     */
    public function handle(User $user, bool $locked): int
    {
        $vault = Vault::of($user);

        if ($vault === null) {
            throw ValidationException::withMessages(['journal' => __('Set up your vault first.')]);
        }

        Gate::forUser($user)->authorize('update', $vault);

        if ($vault->journal_locked !== $locked) {
            $vault->journal_locked = $locked;
            $vault->save();
        }

        return self::remaining($user);
    }

    /**
     * Entries not yet in the form the switch asks for.
     */
    public static function remaining(User $user): int
    {
        return JournalEntry::query()
            ->where('user_id', $user->id)
            ->where('is_locked', ! JournalRules::isLocked($user))
            ->count();
    }
}
