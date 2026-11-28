<?php

namespace App\Actions\Settings;

use App\Enums\Companion;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateCompanion
{
    public const MAX_NAME_LENGTH = 30;

    /**
     * Save the user's companion and its name, and mark the setup as done.
     * A blank name is stored as null; the companion's default name is shown instead.
     *
     * @param  array<string, mixed>  $input  companion (Companion value), companion_name (optional)
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $input): void
    {
        $input['companion_name'] = trim((string) ($input['companion_name'] ?? ''));

        $validated = Validator::make($input, [
            'companion' => ['required', 'string', Rule::enum(Companion::class)],
            'companion_name' => ['nullable', 'string', 'max:'.self::MAX_NAME_LENGTH],
        ])->validate();

        $user->companion = Companion::from($validated['companion']);
        $user->companion_name = $validated['companion_name'] ?: null;
        $user->onboarded_at ??= now();
        $user->save();
    }
}
