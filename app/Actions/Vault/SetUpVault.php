<?php

namespace App\Actions\Vault;

use App\Models\User;
use App\Models\Vault;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SetUpVault
{
    /**
     * Saves a new vault made in the browser (D-081). The server only gets the
     * salts and the vault key locked twice; never the master password, the
     * recovery code or the key itself. A user has at most one vault.
     *
     * @param  array<string, mixed>  $input  version, kdf, kdf_iterations, salt, wrapped_key, recovery_salt, recovery_wrapped_key
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $input): Vault
    {
        if (Vault::of($user) !== null) {
            throw ValidationException::withMessages([
                'vault' => __('You already have a vault. Change its master password instead.'),
            ]);
        }

        $validated = Validator::make($input, VaultKeyRules::setup())->validate();

        return Vault::create($validated);
    }
}
