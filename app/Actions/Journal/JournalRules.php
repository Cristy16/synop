<?php

namespace App\Actions\Journal;

use App\Enums\Mood;
use App\Models\JournalEntry;
use App\Models\User;
use App\Models\Vault;
use App\Rules\Ciphertext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a journal entry may contain, depending on the "Lock journal" switch (D-084).
 * Locked: only the date and a browser-encrypted payload. Unlocked: the date and
 * plain fields. Sending the wrong kind is refused, so plain text can't slip in
 * from an old tab after the journal was locked elsewhere.
 */
final class JournalRules
{
    public static function isLocked(User $user): bool
    {
        return Vault::of($user)->journal_locked ?? false;
    }

    /**
     * @return list<mixed>
     */
    public static function date(User $user): array
    {
        return ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.now($user->timezone)->toDateString()];
    }

    /**
     * @return array<string, mixed>
     */
    public static function plain(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:'.JournalEntry::MAX_TITLE],
            'body' => ['required', 'string', 'max:'.JournalEntry::MAX_BODY],
            'mood' => ['nullable', Rule::enum(Mood::class)],
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function payload(): array
    {
        return ['required', 'string', new Ciphertext(maxLength: JournalEntry::MAX_PAYLOAD)];
    }

    /**
     * The columns to save for one entry, checked against the current switch.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function validate(User $user, array $input): array
    {
        if (self::isLocked($user)) {
            if (array_intersect(['title', 'body', 'mood'], array_keys($input)) !== []) {
                throw ValidationException::withMessages([
                    'body' => __('Your journal was locked on another device. Reload the page.'),
                ]);
            }

            $data = Validator::make($input, [
                'entry_on' => self::date($user),
                'payload' => self::payload(),
            ])->validate();

            return [...$data, 'is_locked' => true, 'title' => null, 'body' => null, 'mood' => null];
        }

        if (array_key_exists('payload', $input)) {
            throw ValidationException::withMessages([
                'body' => __('Your journal was unlocked on another device. Reload the page.'),
            ]);
        }

        $data = Validator::make($input, ['entry_on' => self::date($user), ...self::plain()])->validate();

        return [...self::tidy($data), 'is_locked' => false, 'payload' => null];
    }

    /**
     * Blank title → null; body without trailing spaces; blank mood → null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function tidy(array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));

        return [
            ...$data,
            'title' => $title === '' ? null : $title,
            'body' => rtrim((string) $data['body']),
            'mood' => ($data['mood'] ?? '') === '' ? null : $data['mood'],
        ];
    }
}
