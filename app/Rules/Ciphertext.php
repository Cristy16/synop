<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A value encrypted in the browser (D-081): "v1.<iv>.<ciphertext>", both strict
 * base64, a 12-byte IV and at least a 16-byte AES-GCM tag. The server can't read
 * it, so this only checks the shape and the size.
 */
class Ciphertext implements ValidationRule
{
    private const IV_BYTES = 12;

    private const TAG_BYTES = 16;

    /**
     * @param  int|null  $exactBytes  the ciphertext must be exactly this long (a wrapped key is 48)
     * @param  int  $maxLength  the most characters accepted
     */
    public function __construct(
        private readonly ?int $exactBytes = null,
        private readonly int $maxLength = 65_536,
    ) {}

    /** A wrapped 32-byte vault key: 32 bytes + the 16-byte tag. */
    public static function wrappedKey(): self
    {
        return new self(exactBytes: 48, maxLength: 120);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || strlen($value) > $this->maxLength || ! $this->valid($value)) {
            $fail(__('The :attribute is not valid encrypted data.'));
        }
    }

    private function valid(string $value): bool
    {
        $parts = explode('.', $value);

        if (count($parts) !== 3 || $parts[0] !== 'v1') {
            return false;
        }

        $iv = Base64Bytes::decode($parts[1]);
        $ciphertext = Base64Bytes::decode($parts[2]);

        if ($iv === null || $ciphertext === null || strlen($iv) !== self::IV_BYTES) {
            return false;
        }

        return $this->exactBytes !== null
            ? strlen($ciphertext) === $this->exactBytes
            : strlen($ciphertext) >= self::TAG_BYTES;
    }
}
