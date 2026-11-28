<?php

namespace App\Actions\Settings;

use App\Enums\Companion;
use App\Models\User;

class SkipOnboarding
{
    /**
     * Skip the companion setup: keep the default cat (no custom name) and
     * mark the setup as done so it isn't shown again.
     */
    public function handle(User $user): void
    {
        $user->companion = Companion::Cat;
        $user->companion_name = null;
        $user->onboarded_at = now();
        $user->save();
    }
}
