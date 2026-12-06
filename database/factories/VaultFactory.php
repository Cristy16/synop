<?php

namespace Database\Factories;

use App\Enums\VaultKdf;
use App\Models\Vault;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Random bytes in the stored shapes. They don't open anything: the real
 * wrapping happens in the browser (tests/js/vault-crypto.test.js).
 *
 * @extends Factory<Vault>
 */
class VaultFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'version' => 'v1',
            'kdf' => VaultKdf::Pbkdf2Sha256,
            'kdf_iterations' => 600_000,
            'salt' => self::salt(),
            'wrapped_key' => self::wrappedKey(),
            'recovery_salt' => self::salt(),
            'recovery_wrapped_key' => self::wrappedKey(),
            'auto_lock_minutes' => 5,
        ];
    }

    /** Base64 of 16 random bytes. */
    public static function salt(): string
    {
        return base64_encode(random_bytes(16));
    }

    /** "v1.<12-byte iv>.<48-byte ciphertext>", the shape of a wrapped 32-byte key. */
    public static function wrappedKey(): string
    {
        return 'v1.'.base64_encode(random_bytes(12)).'.'.base64_encode(random_bytes(48));
    }

    /**
     * "v1.<12-byte iv>.<ciphertext>" for an encrypted item of the given size.
     *
     * @param  positive-int  $bytes
     */
    public static function ciphertext(int $bytes = 64): string
    {
        return 'v1.'.base64_encode(random_bytes(12)).'.'.base64_encode(random_bytes($bytes));
    }
}
