<?php

namespace App\Actions\Vault;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Saving encrypted items: 60 writes a minute per user (D-082, like D-054).
 * Plenty for a person, and it stops a runaway script filling the database.
 */
final class VaultWriteLimit
{
    public const PER_MINUTE = 60;

    /**
     * @throws ValidationException when the limit is reached
     */
    public static function hit(User $user): void
    {
        $key = 'vault-write:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            throw ValidationException::withMessages([
                'payload' => __('Too many changes. Wait :seconds seconds and try again.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        RateLimiter::hit($key, 60);
    }
}
