<?php

namespace App\Actions\Vault;

use App\Models\User;
use App\Models\VaultItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class DeleteVaultItem
{
    /**
     * Deletes a saved password for good (no undo: a deleted secret should be gone).
     * Someone else's item answers 404 (rule 11).
     *
     * @throws AuthorizationException
     */
    public function handle(User $user, int $id): void
    {
        $item = VaultItem::query()->findOrFail($id);
        Gate::forUser($user)->authorize('delete', $item);

        $item->delete();
    }
}
