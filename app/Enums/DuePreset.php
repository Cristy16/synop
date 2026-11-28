<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * Due-date shortcuts: the chips under quick-add and the buttons in the edit window
 * (D-064). Dates are worked out from the user's "today" and stored as the user
 * means them, never converted (rule 9).
 */
enum DuePreset: string
{
    case Today = 'today';
    case Tomorrow = 'tomorrow';
    case NextWeek = 'next-week';
    case Pick = 'pick';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Today => 'Today',
            self::Tomorrow => 'Tomorrow',
            self::NextWeek => 'Next week',
            self::Pick => 'Date',
            self::None => 'No date',
        };
    }

    /**
     * The due date this shortcut means. `Pick` returns the picked date ('' = none).
     *
     * @param  string  $today  the user's today, Y-m-d
     */
    public function dueOn(string $today, string $picked = ''): ?string
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $today);

        return match ($this) {
            self::Today => $today,
            self::Tomorrow => $day->addDay()->toDateString(),
            self::NextWeek => $day->addWeek()->toDateString(),
            self::Pick => $picked === '' ? null : $picked,
            self::None => null,
        };
    }

    /**
     * The chips shown under quick-add, in order.
     *
     * @return list<self>
     */
    public static function quickAdd(): array
    {
        return [self::Today, self::Tomorrow, self::Pick, self::None];
    }

    /**
     * The shortcut buttons in the edit window, in order.
     *
     * @return list<self>
     */
    public static function editor(): array
    {
        return [self::Today, self::Tomorrow, self::NextWeek];
    }
}
