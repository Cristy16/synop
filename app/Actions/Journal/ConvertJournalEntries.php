<?php

namespace App\Actions\Journal;

use App\Enums\Mood;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConvertJournalEntries
{
    /** Entries per batch (each request also stays under Livewire's 1 MB limit). */
    public const MAX_BATCH = 100;

    /**
     * One batch of entries brought in line with the "Lock journal" switch (D-084).
     *
     * - Switch on: [{id, payload}] for entries that are still plain. The browser
     *   encrypted them; the readable title, body and mood are cleared.
     * - Switch off: [{id, title, body, mood}] for entries that are still locked.
     *   The browser decrypted them; they're stored with the app-key cast again.
     *
     * All or nothing: every id must be the user's and still need converting.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return int how many entries still need converting
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $entries): int
    {
        $locking = JournalRules::isLocked($user);

        $rules = ['entries' => ['required', 'array', 'min:1', 'max:'.self::MAX_BATCH], 'entries.*.id' => ['required', 'integer', 'distinct']];
        $rules += $locking
            ? ['entries.*.payload' => JournalRules::payload()]
            : [
                'entries.*.title' => ['nullable', 'string', 'max:'.JournalEntry::MAX_TITLE],
                'entries.*.body' => ['required', 'string', 'max:'.JournalEntry::MAX_BODY],
                'entries.*.mood' => ['nullable', Rule::enum(Mood::class)],
            ];

        /** @var list<array<string, mixed>> $valid */
        $valid = Validator::make(['entries' => $entries], $rules)->validate()['entries'];

        DB::transaction(function () use ($user, $valid, $locking): void {
            $ids = array_map(fn (array $e) => (int) $e['id'], $valid);

            $models = JournalEntry::query()
                ->where('user_id', $user->id)
                ->where('is_locked', ! $locking)
                ->whereKey($ids)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($models->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'entries' => __('Your journal changed while this was running. Try again.'),
                ]);
            }

            foreach ($valid as $data) {
                $entry = $models[(int) $data['id']];

                $entry->fill($locking
                    ? ['is_locked' => true, 'payload' => $data['payload'], 'title' => null, 'body' => null, 'mood' => null]
                    : ['is_locked' => false, 'payload' => null, ...Arr::only(JournalRules::tidy($data), ['title', 'body', 'mood'])]
                );
                $entry->save();
            }
        });

        return SetJournalLock::remaining($user);
    }
}
