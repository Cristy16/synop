<?php

namespace App\Enums;

/**
 * reminder_logs.kind (D-075).
 */
enum ReminderKind: string
{
    case Dose = 'dose';
    case Routine = 'routine';
    case CareAlert = 'care_alert';

    /**
     * Whether its notification has Done / Snooze buttons.
     */
    public function hasActions(): bool
    {
        return $this !== self::CareAlert;
    }
}
