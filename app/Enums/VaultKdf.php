<?php

namespace App\Enums;

/**
 * How a password becomes a key in the browser (vaults.kdf, D-081).
 * A new case would let old vaults keep working while new ones use something stronger.
 */
enum VaultKdf: string
{
    case Pbkdf2Sha256 = 'pbkdf2-sha256';

    /** The fewest rounds the server accepts (OWASP's 2023 figure for PBKDF2-SHA256). */
    public function minimumIterations(): int
    {
        return match ($this) {
            self::Pbkdf2Sha256 => 600_000,
        };
    }
}
