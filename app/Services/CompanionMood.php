<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * The companion's mood and greeting from the time of day in the user's own
 * timezone (rule 9). Reactions (happy, cheer) are played in the browser on top
 * of this base mood.
 */
class CompanionMood
{
    /** Sleepy from 22:00 up to (not including) 06:00, local time. */
    public const SLEEPY_FROM_HOUR = 22;

    public const SLEEPY_UNTIL_HOUR = 6;

    /**
     * @return 'idle'|'sleepy'
     */
    public function ambient(User $user, ?CarbonInterface $at = null): string
    {
        $hour = $this->localHour($user, $at);

        return $hour >= self::SLEEPY_FROM_HOUR || $hour < self::SLEEPY_UNTIL_HOUR ? 'sleepy' : 'idle';
    }

    /**
     * "Good morning" (6–11), "Good afternoon" (12–17), "Good evening" (18–21), "Good night" (22–5).
     */
    public function greeting(User $user, ?CarbonInterface $at = null): string
    {
        $hour = $this->localHour($user, $at);

        return match (true) {
            $this->ambient($user, $at) === 'sleepy' => __('Good night'),
            $hour < 12 => __('Good morning'),
            $hour < 18 => __('Good afternoon'),
            default => __('Good evening'),
        };
    }

    private function localHour(User $user, ?CarbonInterface $at): int
    {
        return ($at ?? now())->copy()->setTimezone($user->timezone)->hour;
    }
}
