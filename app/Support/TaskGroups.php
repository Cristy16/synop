<?php

namespace App\Support;

use App\Enums\TaskFilter;
use Carbon\CarbonImmutable;

/**
 * Splits a Tasks tab into headed groups. Read-only; display only.
 *
 * - Upcoming: Tomorrow, Next 7 days, Later, Paused (by the row's date).
 * - Done: Today, Yesterday, Earlier this week, Older (by when it was ticked,
 *   in the user's timezone, rule 9). Weeks start on Monday.
 * - Other tabs: one group with no heading.
 */
final class TaskGroups
{
    /**
     * @param  list<TaskRow>  $rows  already in display order
     * @param  string  $today  the user's today, Y-m-d
     * @return list<array{label: ?string, rows: list<TaskRow>}> empty groups left out
     */
    public static function for(TaskFilter $filter, array $rows, string $today, string $tz): array
    {
        $bucket = match ($filter) {
            TaskFilter::Upcoming => self::upcomingBucket(CarbonImmutable::createFromFormat('!Y-m-d', $today)),
            TaskFilter::Done => self::doneBucket(CarbonImmutable::createFromFormat('!Y-m-d', $today, $tz), $tz),
            default => null,
        };

        if ($bucket === null) {
            return $rows === [] ? [] : [['label' => null, 'rows' => $rows]];
        }

        $groups = [];

        foreach ($rows as $row) {
            $groups[$bucket($row)][] = $row;
        }

        $order = $filter === TaskFilter::Upcoming
            ? ['Tomorrow', 'Next 7 days', 'Later', 'Paused']
            : ['Today', 'Yesterday', 'Earlier this week', 'Older'];

        $result = [];

        foreach ($order as $label) {
            if (isset($groups[$label])) {
                $result[] = ['label' => $label, 'rows' => $groups[$label]];
            }
        }

        return $result;
    }

    /**
     * @return \Closure(TaskRow): string
     */
    private static function upcomingBucket(CarbonImmutable $today): \Closure
    {
        $tomorrow = $today->addDay()->toDateString();
        $weekEnd = $today->addDays(7)->toDateString();

        return fn (TaskRow $row): string => match (true) {
            $row->date === null => 'Paused',
            $row->date <= $tomorrow => 'Tomorrow',
            $row->date <= $weekEnd => 'Next 7 days',
            default => 'Later',
        };
    }

    /**
     * @return \Closure(TaskRow): string
     */
    private static function doneBucket(CarbonImmutable $today, string $tz): \Closure
    {
        $todayDate = $today->toDateString();
        $yesterday = $today->subDay()->toDateString();
        $weekStart = $today->startOfWeek(CarbonImmutable::MONDAY)->toDateString();

        return function (TaskRow $row) use ($todayDate, $yesterday, $weekStart, $tz): string {
            $on = $row->task->completed_at?->setTimezone($tz)->toDateString();

            return match (true) {
                $on === null => 'Older',
                $on >= $todayDate => 'Today',
                $on === $yesterday => 'Yesterday',
                $on >= $weekStart => 'Earlier this week',
                default => 'Older',
            };
        };
    }
}
