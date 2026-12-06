<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vault;
use Illuminate\Auth\Access\Response;

class VaultPolicy
{
    public function view(User $user, Vault $vault): Response
    {
        return $this->owns($user, $vault);
    }

    public function update(User $user, Vault $vault): Response
    {
        return $this->owns($user, $vault);
    }

    public function delete(User $user, Vault $vault): Response
    {
        return $this->owns($user, $vault);
    }

    /**
     * Another user's vault answers 404, as if it didn't exist (CLAUDE.md rule 11).
     */
    private function owns(User $user, Vault $vault): Response
    {
        return $user->id === $vault->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
