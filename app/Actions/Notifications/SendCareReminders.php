<?php

namespace App\Actions\Notifications;

use App\Actions\PersonalCare\LowStockReminder;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\ReminderKind;
use App\Enums\RoutinePeriod;
use App\Models\Product;
use App\Models\ReminderLog;
use App\Models\Routine;
use App\Models\RoutineStep;
use App\Models\User;
use App\Models\VitaminDose;
use App\Notifications\CareReminder;
use App\Services\CareSummary;
use App\Services\ScheduledItems;
use App\Support\ScheduledItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Personal Care reminders by web push (D-075), run every minute by the scheduler.
 *
 * - A vitamin dose at its time, on days it's scheduled, unless done or skipped.
 * - A routine at the time the user set, when some of today's steps aren't done yet.
 * - Once a day (at the morning summary time, or 9 AM), what's running low or expiring.
 *
 * Times are the user's local times (rule 9); a reminder is sent up to an hour late
 * (the alert three), never earlier. Each one is logged before sending, so a failure
 * isn't retried every minute; Snooze makes it due again ten minutes later.
 */
class SendCareReminders
{
    public const WINDOW_MINUTES = 60;

    public const ALERT_WINDOW_MINUTES = 180;

    public const ALERT_DEFAULT_TIME = '09:00';

    /** How long the Done / Snooze links in a push keep working. */
    public const LINK_HOURS = 12;

    public function __construct(
        private ScheduledItems $scheduled,
        private CareSummary $care,
    ) {}

    /**
     * @return int how many reminders were sent
     */
    public function handle(): int
    {
        if (! SendMorningSummaries::isConfigured()) {
            return 0;
        }

        $sent = 0;

        User::query()
            ->where(fn ($q) => $q->where('care_reminders', true)->orWhere('care_alerts', true))
            ->whereHas('pushSubscriptions')
            ->orderBy('id')
            ->each(function (User $user) use (&$sent) {
                $sent += $this->forUser($user);
            });

        return $sent;
    }

    private function forUser(User $user): int
    {
        // User-owned models fail closed with no one logged in: read as this user, then clear.
        $previous = Auth::user();
        Auth::setUser($user);

        try {
            $now = now($user->timezone)->toImmutable();
            $pushes = [
                ...($user->care_reminders ? $this->doses($user, $now) : []),
                ...($user->care_reminders ? $this->routines($user, $now) : []),
                ...($user->care_alerts ? $this->alert($user, $now) : []),
            ];
        } finally {
            $previous === null ? Auth::forgetUser() : Auth::setUser($previous);
        }

        foreach ($pushes as $push) {
            try {
                $user->notify($push);
            } catch (Throwable $e) {
                Log::warning('Care reminder failed.', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        return count($pushes);
    }

    /**
     * @return list<CareReminder>
     */
    private function doses(User $user, CarbonImmutable $now): array
    {
        $pushes = [];

        foreach ($this->scheduled->on($user, $now->toDateString(), 'vitamin_dose') as $item) {
            $dose = $item->item;

            if (! $dose instanceof VitaminDose || ! $dose->remind || $item->status() !== null
                || ! $this->inWindow($now, $dose->dose_time, self::WINDOW_MINUTES)) {
                continue;
            }

            $log = $this->claim($user, ReminderKind::Dose, $dose->id, $now);

            if ($log !== null) {
                $product = Product::forUser($user)->withTrashed()->find($dose->product_id);
                $pushes[] = $this->push(
                    $log,
                    '💊 '.($product?->displayName() ?? __('Vitamins')),
                    // Only the count: reminders stay on the lock screen, so no free-text notes (owner's choice, D-075).
                    trans_choice(':count tablet|:count tablets', $dose->units),
                );
            }
        }

        return $pushes;
    }

    /**
     * @return list<CareReminder>
     */
    private function routines(User $user, CarbonImmutable $now): array
    {
        $routines = Routine::forUser($user)->whereNotNull('remind_at')->orderBy('period')->get()
            ->filter(fn (Routine $routine) => $this->inWindow($now, (string) $routine->remind_at, self::WINDOW_MINUTES));

        if ($routines->isEmpty()) {
            return [];
        }

        // Today's scheduled steps not done or skipped yet, counted per routine.
        $open = $this->scheduled->on($user, $now->toDateString(), 'routine_step')
            ->filter(fn (ScheduledItem $item) => $item->item instanceof RoutineStep && $item->status() === null)
            ->countBy(fn (ScheduledItem $item) => $item->item instanceof RoutineStep ? $item->item->routine_id : 0);

        $pushes = [];

        foreach ($routines as $routine) {
            $count = (int) ($open[$routine->id] ?? 0);

            if ($count === 0) {
                continue;
            }

            $log = $this->claim($user, ReminderKind::Routine, $routine->id, $now);

            if ($log !== null) {
                $night = $routine->period === RoutinePeriod::Pm;
                $pushes[] = $this->push(
                    $log,
                    // Fixed labels, not the user's own routine name (lock screen, D-075).
                    $night ? '🌙 '.__('Night routine') : '☀️ '.__('Morning routine'),
                    $night
                        ? trans_choice(':count step tonight|:count steps tonight', $count)
                        : trans_choice(':count step this morning|:count steps this morning', $count),
                );
            }
        }

        return $pushes;
    }

    /**
     * @return list<CareReminder>
     */
    private function alert(User $user, CarbonImmutable $now): array
    {
        $at = $user->morning_summary_time !== null ? substr($user->morning_summary_time, 0, 5) : self::ALERT_DEFAULT_TIME;

        if (! $this->inWindow($now, $at, self::ALERT_WINDOW_MINUTES)) {
            return [];
        }

        $low = Product::forUser($user)
            ->where('type', ProductType::Vitamin->value)
            ->whereIn('status', [ProductStatus::Unopened->value, ProductStatus::InUse->value])
            ->whereNotNull('units_left')
            ->orderBy('name')
            ->get()
            ->filter(fn (Product $product) => LowStockReminder::isProductLow($product));
        $expiring = $this->care->expiringSoon($user);

        if ($low->isEmpty() && $expiring->isEmpty()) {
            return [];
        }

        $log = $this->claim($user, ReminderKind::CareAlert, null, $now);

        if ($log === null) {
            return [];
        }

        // Product names only: never money, contacts or accounts (D-075).
        $parts = array_filter([
            $low->isEmpty() ? null : (string) __('Running low: :names', ['names' => $low->map->displayName()->take(3)->implode(', ')]),
            $expiring->isEmpty() ? null : (string) __('Expiring soon: :names', ['names' => $expiring->map->displayName()->take(3)->implode(', ')]),
        ]);

        return [$this->push($log, '🧴 '.__('Personal Care'), implode(' · ', $parts))];
    }

    /**
     * Is local now between the time and the end of its window?
     *
     * @param  string  $time  "07:30" or "07:30:00"
     */
    private function inWindow(CarbonImmutable $now, string $time, int $minutes): bool
    {
        $at = $now->setTimeFromTimeString(substr($time, 0, 5));

        return $now->greaterThanOrEqualTo($at) && $now->lessThan($at->addMinutes($minutes));
    }

    /**
     * Take today's log row for this item if it should be sent now: a new one, or one
     * whose snooze has run out. Returns null when it was already sent or handled.
     */
    private function claim(User $user, ReminderKind $kind, ?int $id, CarbonImmutable $now): ?ReminderLog
    {
        $today = $now->toDateString();

        $log = ReminderLog::forUser($user)
            ->where('kind', $kind->value)
            ->where(fn ($q) => $id === null ? $q->whereNull('remindable_id') : $q->where('remindable_id', $id))
            ->whereDate('on_date', $today)
            ->first();

        if ($log !== null && ! $log->isDueAgain()) {
            return null;
        }

        $log ??= new ReminderLog;
        $log->user_id = $user->id;
        $log->kind = $kind;
        $log->remindable_id = $id;
        $log->setAttribute('on_date', $today);
        $log->sent_at = now()->toImmutable();
        $log->snoozed_until = null;
        $log->save();

        return $log;
    }

    private function push(ReminderLog $log, string $title, string $body): CareReminder
    {
        $links = $log->kind->hasActions();
        $expires = now()->addHours(self::LINK_HOURS);

        return new CareReminder(
            $title,
            $body,
            "care-{$log->kind->value}-".($log->remindable_id ?? 0).'-'.$log->on_date->toDateString(),
            $links ? URL::temporarySignedRoute('reminders.done', $expires, ['log' => $log->id], absolute: false) : null,
            $links ? URL::temporarySignedRoute('reminders.snooze', $expires, ['log' => $log->id], absolute: false) : null,
        );
    }
}
