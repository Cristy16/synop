<?php

namespace App\Actions\Vault;

use App\Actions\Fortify\ConfirmUserPassword;
use App\Models\User;
use App\Models\Vault;
use App\Models\VaultItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ResetVault
{
    public function __construct(private readonly ConfirmUserPassword $confirm) {}

    /**
     * For a user who lost both the master password and the recovery code: deletes
     * the vault and everything only it could open. Nobody, the server included,
     * can get that data back. Needs the login password (with its wrong-try limit, D-054).
     *
     * @throws ValidationException
     */
    public function handle(User $user, ?string $password): void
    {
        $vault = Vault::of($user);

        if ($vault === null) {
            return;
        }

        Gate::forUser($user)->authorize('delete', $vault);

        if (! $this->confirm->handle($user, $password)) {
            throw ValidationException::withMessages([
                'reset_password' => __('The password is incorrect.'),
            ]);
        }

        DB::transaction(function () use ($user, $vault): void {
            // Part D adds the locked journal entries here.
            VaultItem::query()->where('user_id', $user->id)->delete();
            $vault->delete();
        });
    }
}
