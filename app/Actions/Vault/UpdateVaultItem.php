<?php

namespace App\Actions\Vault;

use App\Models\User;
use App\Models\VaultItem;
use App\Rules\Ciphertext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateVaultItem
{
    /**
     * Replaces a saved password with its newly encrypted version.
     * Someone else's item answers 404 (rule 11).
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $user, int $id, string $payload): VaultItem
    {
        $item = VaultItem::query()->findOrFail($id);
        Gate::forUser($user)->authorize('update', $item);

        Validator::make(['payload' => $payload], [
            'payload' => ['required', 'string', new Ciphertext(maxLength: VaultItem::MAX_PAYLOAD)],
        ])->validate();

        VaultWriteLimit::hit($user);

        $item->update(['payload' => $payload]);

        return $item;
    }
}
