<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VaultItem;
use Illuminate\Auth\Access\Response;

class VaultItemPolicy
{
    public function view(User $user, VaultItem $item): Response
    {
        return $this->owns($user, $item);
    }

    public function update(User $user, VaultItem $item): Response
    {
        return $this->owns($user, $item);
    }

    public function delete(User $user, VaultItem $item): Response
    {
        return $this->owns($user, $item);
    }

    /**
     * Another user's item answers 404, as if it didn't exist (CLAUDE.md rule 11).
     */
    private function owns(User $user, VaultItem $item): Response
    {
        return $user->id === $item->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
