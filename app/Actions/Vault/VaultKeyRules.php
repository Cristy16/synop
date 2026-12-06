<?php

namespace App\Actions\Vault;

use App\Enums\VaultKdf;
use App\Rules\Base64Bytes;
use App\Rules\Ciphertext;
use Illuminate\Validation\Rule;

/**
 * Validation for a locked vault key as the browser sends it (D-081).
 */
final class VaultKeyRules
{
    /** More rounds than this would freeze a phone for minutes. */
    public const MAX_ITERATIONS = 10_000_000;

    /**
     * @return array<string, mixed>
     */
    public static function master(): array
    {
        return [
            'kdf_iterations' => ['required', 'integer', 'min:'.VaultKdf::Pbkdf2Sha256->minimumIterations(), 'max:'.self::MAX_ITERATIONS],
            'salt' => ['required', 'string', new Base64Bytes(16)],
            'wrapped_key' => ['required', 'string', Ciphertext::wrappedKey()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function setup(): array
    {
        return [
            'version' => ['required', 'string', Rule::in(['v1'])],
            'kdf' => ['required', 'string', Rule::enum(VaultKdf::class)],
            ...self::master(),
            'recovery_salt' => ['required', 'string', new Base64Bytes(16), 'different:salt'],
            'recovery_wrapped_key' => ['required', 'string', Ciphertext::wrappedKey()],
        ];
    }
}
