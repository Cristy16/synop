<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One fresh start (D-070): the transactions and debts it moved into the archive,
 * and a snapshot of the accounts before and after. Created and removed only by
 * the StartFresh and UndoFreshStart Actions, so nothing is fillable.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $started_on
 * @property string|null $note
 * @property array{accounts: list<array{id: int, name: string, opening_before: int, balance_before: int, real: int}>, totals: array{balance_before: int, real: int, owed_to_me: int, i_owe: int}, counts: array{transactions: int, debts: int}} $snapshot
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([])]
class FinanceArchive extends Model
{
    use BelongsToUser;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_on' => 'date',
            'snapshot' => 'array',
        ];
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * The archived debts. They're hidden by Debt's archive scope, so it's lifted here.
     *
     * @return HasMany<Debt, $this>
     */
    public function debts(): HasMany
    {
        return $this->hasMany(Debt::class)->withoutGlobalScope('archived');
    }

    /**
     * The user's latest fresh start: the only one that can be undone.
     */
    public function isLatest(): bool
    {
        return ! static::forUser($this->user_id)
            ->where(fn ($q) => $q->whereDate('started_on', '>', $this->started_on->toDateString())
                ->orWhere(fn ($q) => $q->whereDate('started_on', $this->started_on->toDateString())->where('id', '>', $this->id)))
            ->exists();
    }
}
