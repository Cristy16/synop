<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Carbon\CarbonImmutable;
use Database\Factories\VaultItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One saved password (D-082). Everything about it is inside `payload`, encrypted
 * in the browser with the vault key; the server can't read it, sort it or search it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $payload
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['payload'])]
class VaultItem extends Model
{
    /** @use HasFactory<VaultItemFactory> */
    use BelongsToUser, HasFactory;

    /** The most items one user can keep (a guard against runaway scripts). */
    public const MAX_PER_USER = 2000;

    /** The most characters one encrypted item can be (about 15 KB of text inside). */
    public const MAX_PAYLOAD = 20_000;

    /**
     * What the page gets: the id and the still-encrypted payload.
     *
     * @return array{id: int, payload: string, updated_at: string|null}
     */
    public function forBrowser(): array
    {
        return [
            'id' => $this->id,
            'payload' => $this->payload,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
