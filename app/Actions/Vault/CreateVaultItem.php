<?php

namespace App\Actions\Vault;

use App\Models\User;
use App\Models\Vault;
use App\Models\VaultItem;
use App\Rules\Ciphertext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateVaultItem
{
    /**
     * Saves a password the browser already encrypted (D-082). The server only
     * checks the shape; it can't see the site, username or password.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $payload): VaultItem
    {
        if (Vault::of($user) === null) {
            throw ValidationException::withMessages(['payload' => __('Set up your vault first.')]);
        }

        Validator::make(['payload' => $payload], [
            'payload' => ['required', 'string', new Ciphertext(maxLength: VaultItem::MAX_PAYLOAD)],
        ])->validate();

        if (VaultItem::query()->where('user_id', $user->id)->count() >= VaultItem::MAX_PER_USER) {
            throw ValidationException::withMessages([
                'payload' => __('You can keep up to :max passwords.', ['max' => VaultItem::MAX_PER_USER]),
            ]);
        }

        VaultWriteLimit::hit($user);

        return VaultItem::create(['payload' => $payload]);
    }
}
