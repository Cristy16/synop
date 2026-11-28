<?php

namespace App\Enums;

/**
 * The tabs on the Tasks page. "Today" means today in the user's timezone (rule 9).
 */
enum TaskFilter: string
{
    case Today = 'today';
    case Upcoming = 'upcoming';
    case Overdue = 'overdue';
    case NoDate = 'no-date';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Today => 'Today',
            self::Upcoming => 'Upcoming',
            self::Overdue => 'Overdue',
            self::NoDate => 'No date',
            self::Done => 'Done',
        };
    }

    public function emptyMessage(): string
    {
        return match ($this) {
            self::Today => 'Nothing due today.',
            self::Upcoming => 'Nothing coming up.',
            self::Overdue => 'Nothing overdue. Nice!',
            self::NoDate => 'No tasks without a date.',
            self::Done => 'No completed tasks yet.',
        };
    }

    /**
     * The quick-add chip picked when this tab opens (D-064): Today on Today,
     * Tomorrow on Upcoming, No date everywhere else.
     */
    public function quickAddDefault(): DuePreset
    {
        return match ($this) {
            self::Today => DuePreset::Today,
            self::Upcoming => DuePreset::Tomorrow,
            default => DuePreset::None,
        };
    }

    /**
     * The tab an open one-off task with this due date lands in.
     *
     * @param  string  $today  the user's today, Y-m-d
     */
    public static function forDueOn(?string $dueOn, string $today): self
    {
        return match (true) {
            $dueOn === null => self::NoDate,
            $dueOn === $today => self::Today,
            $dueOn > $today => self::Upcoming,
            default => self::Overdue,
        };
    }
}
