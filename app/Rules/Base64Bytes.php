<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Strict base64 of exactly N bytes, e.g. a 16-byte salt (D-081).
 */
class Base64Bytes implements ValidationRule
{
    public function __construct(private readonly int $bytes) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $decoded = is_string($value) ? self::decode($value) : null;

        if ($decoded === null || strlen($decoded) !== $this->bytes) {
            $fail(__('The :attribute is not valid.'));
        }
    }

    /**
     * The bytes, or null unless the text is canonical base64 (no spaces, no
     * missing padding), so one value has exactly one spelling.
     */
    public static function decode(string $text): ?string
    {
        if ($text === '') {
            return null;
        }

        $decoded = base64_decode($text, true);

        return $decoded !== false && base64_encode($decoded) === $text ? $decoded : null;
    }
}
