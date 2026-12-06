<?php

namespace App\Actions\Vault;

use App\Models\User;
use App\Models\Vault;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateVaultSettings
{
    /**
     * How many idle minutes before the vault locks itself (1, 5 or 15).
     *
     * @param  array<string, mixed>  $input  auto_lock_minutes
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

        $validated = Validator::make($input, [
            'auto_lock_minutes' => ['required', 'integer', Rule::in(Vault::AUTO_LOCK_CHOICES)],
        ])->validate();

        $vault->update($validated);
    }
}
