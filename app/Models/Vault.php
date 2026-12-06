<?php

namespace App\Models;

use App\Enums\VaultKdf;
use App\Models\Concerns\BelongsToUser;
use Carbon\CarbonImmutable;
use Database\Factories\VaultFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A user's private vault (D-081): the vault key, locked twice (master password,
 * recovery code). The server can't open it; the browser does (resources/js/vault).
 *
 * @property int $id
 * @property int $user_id
 * @property string $version
 * @property VaultKdf $kdf
 * @property int $kdf_iterations
 * @property string $salt
 * @property string $wrapped_key
 * @property string $recovery_salt
 * @property string $recovery_wrapped_key
 * @property int $auto_lock_minutes
 * @property bool $journal_locked
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['version', 'kdf', 'kdf_iterations', 'salt', 'wrapped_key', 'recovery_salt', 'recovery_wrapped_key', 'auto_lock_minutes'])]
class Vault extends Model
{
    /** @use HasFactory<VaultFactory> */
    use BelongsToUser, HasFactory;

    /** Auto-lock choices in Settings → Vault, in minutes. */
    public const AUTO_LOCK_CHOICES = [1, 5, 15];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'auto_lock_minutes' => 5,
        'journal_locked' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kdf' => VaultKdf::class,
            'kdf_iterations' => 'integer',
            'auto_lock_minutes' => 'integer',
            'journal_locked' => 'boolean',
        ];
    }

    /**
     * What the browser needs to unlock: never the plain key, which the server doesn't have.
     *
     * @return array{version: string, kdf: string, kdf_iterations: int, salt: string, wrapped_key: string, recovery_salt: string, recovery_wrapped_key: string, auto_lock_minutes: int}
     */
    public function forBrowser(): array
    {
        return [
            'version' => $this->version,
            'kdf' => $this->kdf->value,
            'kdf_iterations' => $this->kdf_iterations,
            'salt' => $this->salt,
            'wrapped_key' => $this->wrapped_key,
            'recovery_salt' => $this->recovery_salt,
            'recovery_wrapped_key' => $this->recovery_wrapped_key,
            'auto_lock_minutes' => $this->auto_lock_minutes,
        ];
    }

    /**
     * The user's vault, or null if they haven't set one up.
     */
    public static function of(User $user): ?self
    {
        return static::query()->where('user_id', $user->id)->first();
    }
}
