<?php

namespace App\Models;

use App\Enums\Mood;
use App\Models\Concerns\BelongsToUser;
use Carbon\CarbonImmutable;
use Database\Factories\JournalEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One journal entry (D-084). Several per day are allowed.
 *
 * Unlocked: `title` and `body` are encrypted at rest with the app key (the
 * `encrypted` cast) and `mood` is plain. Locked: those three are null and live,
 * encrypted in the browser, inside `payload`. Only `entry_on` is readable.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $entry_on
 * @property bool $is_locked
 * @property string|null $title
 * @property string|null $body
 * @property Mood|null $mood
 * @property string|null $payload
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['entry_on', 'is_locked', 'title', 'body', 'mood', 'payload'])]
class JournalEntry extends Model
{
    /** @use HasFactory<JournalEntryFactory> */
    use BelongsToUser, HasFactory;

    public const MAX_TITLE = 150;

    public const MAX_BODY = 20_000;

    /** A locked entry: up to 20,000 characters of text, encrypted and base64'd. */
    public const MAX_PAYLOAD = 120_000;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_locked' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_on' => 'immutable_date',
            'is_locked' => 'boolean',
            'title' => 'encrypted',
            'body' => 'encrypted',
            'mood' => Mood::class,
        ];
    }

    /**
     * What the page gets. Locked: the date and the still-encrypted payload.
     * Unlocked: the date and the text (decrypted from the app key).
     *
     * @return array{id: int, entry_on: string, locked: bool, payload: string|null, title: string|null, body: string|null, mood: string|null}
     */
    public function forBrowser(): array
    {
        return [
            'id' => $this->id,
            'entry_on' => $this->entry_on->toDateString(),
            'locked' => $this->is_locked,
            'payload' => $this->is_locked ? $this->payload : null,
            'title' => $this->is_locked ? null : $this->title,
            'body' => $this->is_locked ? null : $this->body,
            'mood' => $this->is_locked ? null : $this->mood?->value,
        ];
    }
}
