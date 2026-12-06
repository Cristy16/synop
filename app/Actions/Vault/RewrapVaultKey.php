<?php

namespace App\Actions\Vault;

use App\Models\User;
use App\Models\Vault;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RewrapVaultKey
{
    /** Changes per user per minute (D-081, like D-054). */
    public const PER_MINUTE = 5;

    /**
     * A new master password: the browser locked the same vault key again with
     * it, after opening it with the old password or the recovery code. Items
     * don't change. The recovery code keeps working.
     *
     * @param  array<string, mixed>  $input  kdf_iterations, salt, wrapped_key
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $input): void
    {
        $vault = Vault::of($user);

        if ($vault === null) {
            throw ValidationException::withMessages(['vault' => __('Set up your vault first.')]);
        }

        Gate::forUser($user)->authorize('update', $vault);

        $key = 'vault-rewrap:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            throw ValidationException::withMessages([
                'vault' => __('Too many changes. Wait :seconds seconds and try again.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        $validated = Validator::make($input, VaultKeyRules::master())->validate();

        RateLimiter::hit($key, 60);
        $vault->update($validated);
    }
}
