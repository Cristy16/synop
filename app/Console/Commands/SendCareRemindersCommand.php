<?php

namespace App\Console\Commands;

use App\Actions\Notifications\SendCareReminders;
use App\Actions\Notifications\SendMorningSummaries;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('synop:care-reminders')]
#[Description('Send Personal Care reminder pushes (vitamin doses, routines, low stock / expiring) that are due now')]
class SendCareRemindersCommand extends Command
{
    public function handle(SendCareReminders $send): int
    {
        if (! SendMorningSummaries::isConfigured()) {
            $this->components->warn('Web push is not set up: add VAPID keys to .env (php artisan webpush:vapid).');

            return self::SUCCESS;
        }

        $this->components->info('Sent '.$send->handle().' care reminders.');

        return self::SUCCESS;
    }
}
