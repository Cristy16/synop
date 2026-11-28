<?php

namespace App\Actions\Settings;

use App\Enums\Companion;
use App\Models\User;

class SkipOnboarding
{
    /**
     * Skip the companion setup: keep the default cat (no custom name) and
     * mark the setup as done so it isn't shown again.
     *
     * Does nothing once the setup is done, so a stale tab's "Skip" can't
     * undo a companion the user already picked.
     */
    public function handle(User $user): void
    {
        if ($user->onboarded_at !== null) {
            return;
        }

        $user->companion = Companion::Cat;
        $user->companion_name = null;
        $user->onboarded_at = now();
        $user->save();
    }
}
