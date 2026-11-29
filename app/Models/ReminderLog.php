<?php

namespace App\Models;

use App\Enums\ReminderKind;
use App\Models\Concerns\BelongsToUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One reminder sent for one item on one local day (D-075). Written by
 * SendCareReminders, changed by HandleReminder (Done / Snooze), so nothing is fillable.
 *
 * @property int $id
 * @property int $user_id
 * @property ReminderKind $kind
 * @property int|null $remindable_id
 * @property CarbonImmutable $on_date
 * @property CarbonImmutable $sent_at
 * @property CarbonImmutable|null $snoozed_until
 * @property CarbonImmutable|null $handled_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([])]
class ReminderLog extends Model
{
    use BelongsToUser;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ReminderKind::class,
            'remindable_id' => 'integer',
            'on_date' => 'date',
            'sent_at' => 'datetime',
            'snoozed_until' => 'datetime',
            'handled_at' => 'datetime',
        ];
    }

    /**
     * Should it be sent (again) now? Not if it was handled; only after a snooze runs out.
     */
    public function isDueAgain(): bool
    {
        return $this->handled_at === null
            && $this->snoozed_until !== null
            && $this->snoozed_until->lessThanOrEqualTo(now());
    }
}
