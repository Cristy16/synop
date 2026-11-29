<?php

use App\Actions\Notifications\SavePushSubscription;
use App\Actions\Notifications\SendCareReminders;
use App\Actions\PersonalCare\AddRoutineStep;
use App\Actions\PersonalCare\AddVitaminDose;
use App\Actions\PersonalCare\CreateProduct;
use App\Actions\PersonalCare\CreateStarterCareData;
use App\Actions\PersonalCare\TakeVitaminDose;
use App\Actions\Schedules\MarkOccurrence;
use App\Enums\ReminderKind;
use App\Enums\ScheduleLogStatus;
use App\Models\ReminderLog;
use App\Models\Routine;
use App\Models\User;
use App\Notifications\CareReminder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

/*
 * D-075: Personal Care reminders by push.
 */

function careSub(string $id = 'abc'): array
{
    return ['endpoint' => "https://fcm.googleapis.com/fcm/send/{$id}", 'keys' => ['p256dh' => str_repeat('B', 87), 'auth' => str_repeat('a', 22)]];
}

beforeEach(function () {
    config(['webpush.vapid.public_key' => 'test-public', 'webpush.vapid.private_key' => 'test-private']);
    Notification::fake();

    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    $this->at = fn (string $manila) => $this->travelTo(CarbonImmutable::parse($manila, 'Asia/Manila'));
    ($this->at)('2026-11-19 06:00'); // Thursday
    app(SavePushSubscription::class)->handle($this->user, careSub());
    app(CreateStarterCareData::class)->handle($this->user);

    $this->vitamin = app(CreateProduct::class)->handle($this->user, ['type' => 'vitamin', 'name' => 'Vitamin C 500mg', 'status' => 'in_use', 'units_left' => 30, 'low_stock_threshold' => 5]);
    $this->dose = fn (string $time = '08:00', array $o = []) => app(AddVitaminDose::class)->handle($this->user, ['product_id' => $this->vitamin->id, 'dose_time' => $time, ...$o]);
    // The scheduler runs with nobody logged in.
    $this->send = function () {
        auth()->logout();
        $sent = app(SendCareReminders::class)->handle();
        $this->actingAs($this->user);

        return $sent;
    };
    $this->sent = function (int $times = 1, ?callable $check = null) {
        Notification::assertSentToTimes($this->user, CareReminder::class, $times);
        if ($check) {
            Notification::assertSentTo($this->user, CareReminder::class, $check);
        }
    };
});

test('the scheduler runs it every minute', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'synop:care-reminders'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('* * * * *');
});

// Doses

test('a dose is reminded at its local time, not before, and only once', function () {
    ($this->dose)('08:00', ['meal_note' => 'After breakfast']);

    ($this->at)('2026-11-19 07:59');
    expect(($this->send)())->toBe(0);

    ($this->at)('2026-11-19 08:00');
    expect(($this->send)())->toBe(1);
    ($this->sent)(1, fn (CareReminder $n) => $n->title === '💊 Vitamin C 500mg'
        && $n->body === '1 tablet'
        && $n->doneUrl !== null && $n->snoozeUrl !== null
        && str_starts_with($n->doneUrl, '/reminders/'));

    ($this->at)('2026-11-19 08:10');
    expect(($this->send)())->toBe(0);
});

test('a dose more than an hour late is not sent', function () {
    ($this->dose)('08:00');

    ($this->at)('2026-11-19 09:01');
    expect(($this->send)())->toBe(0);
});

test('a dose already taken or skipped, switched off, or not scheduled today is not reminded', function () {
    $taken = ($this->dose)('08:00');
    $off = ($this->dose)('08:00', ['remind' => false]);
    ($this->dose)('08:00', ['frequency' => 'weekly', 'weekdays' => [1]]); // Mondays only
    app(TakeVitaminDose::class)->handle($this->user, $taken->currentRule(), ScheduleLogStatus::Done);

    ($this->at)('2026-11-19 08:05');
    expect(($this->send)())->toBe(0);
    expect($off->fresh()->remind)->toBeFalse();
});

test('the master switch turns dose and routine reminders off', function () {
    ($this->dose)('08:00');
    $this->user->forceFill(['care_reminders' => false])->save();

    ($this->at)('2026-11-19 08:05');
    expect(($this->send)())->toBe(0);
});

test('a snoozed reminder comes again once the snooze runs out', function () {
    ($this->dose)('08:00');
    ($this->at)('2026-11-19 08:00');
    ($this->send)();

    $log = ReminderLog::sole();
    $log->snoozed_until = now()->addMinutes(10)->toImmutable();
    $log->save();

    ($this->at)('2026-11-19 08:05');
    expect(($this->send)())->toBe(0);

    ($this->at)('2026-11-19 08:11');
    expect(($this->send)())->toBe(1)
        ->and(ReminderLog::sole()->snoozed_until)->toBeNull();
});

test('no push setup or no device means nothing is sent', function () {
    ($this->dose)('08:00');
    ($this->at)('2026-11-19 08:05');

    config(['webpush.vapid.private_key' => null]);
    expect(($this->send)())->toBe(0);

    config(['webpush.vapid.private_key' => 'test-private']);
    $this->user->pushSubscriptions()->delete();
    expect(($this->send)())->toBe(0);
});

// Routines

test('a routine is reminded at its time with today\'s undone steps only', function () {
    $am = Routine::where('period', 'am')->sole();
    // Its own name stays off the lock screen: the push says "Morning routine".
    $am->forceFill(['remind_at' => '07:00:00', 'name' => 'Glow time'])->save();
    $p = fn (string $name) => app(CreateProduct::class)->handle($this->user, ['type' => 'skincare', 'name' => $name, 'status' => 'in_use']);
    $done = app(AddRoutineStep::class)->handle($this->user, $am, ['product_id' => $p('Cleanser')->id]);
    app(AddRoutineStep::class)->handle($this->user, $am, ['product_id' => $p('Serum')->id]);
    app(AddRoutineStep::class)->handle($this->user, $am, ['product_id' => $p('SPF')->id]);
    app(AddRoutineStep::class)->handle($this->user, $am, ['product_id' => $p('Mask')->id, 'frequency' => 'weekly', 'weekdays' => [1]]); // not today
    app(MarkOccurrence::class)->handle($this->user, $done->currentRule(), '2026-11-19', ScheduleLogStatus::Done);

    ($this->at)('2026-11-19 07:00');
    expect(($this->send)())->toBe(1);
    ($this->sent)(1, fn (CareReminder $n) => $n->title === '☀️ Morning routine' && $n->body === '2 steps this morning');
});

test('a routine with nothing left today, or no time set, is not reminded', function () {
    $pm = Routine::where('period', 'pm')->sole();
    $pm->forceFill(['remind_at' => '21:00:00'])->save();

    ($this->at)('2026-11-19 21:00');
    expect(($this->send)())->toBe(0);
});

// Running low / expiring

test('the daily alert names what runs low or expires, once, at the morning summary time', function () {
    $this->vitamin->forceFill(['units_left' => 3])->save();
    app(CreateProduct::class)->handle($this->user, ['type' => 'skincare', 'name' => 'Serum', 'status' => 'in_use', 'printed_expiry_on' => '2026-11-21', 'price' => '650']);
    $this->user->forceFill(['morning_summary_time' => '07:30:00'])->save();

    ($this->at)('2026-11-19 07:29');
    expect(($this->send)())->toBe(0);

    ($this->at)('2026-11-19 07:31');
    expect(($this->send)())->toBe(1);
    ($this->sent)(1, fn (CareReminder $n) => str_contains($n->body, 'Running low: Vitamin C 500mg')
        && str_contains($n->body, 'Expiring soon: Serum')
        && ! str_contains($n->body, '650')
        && $n->doneUrl === null);

    ($this->at)('2026-11-19 09:00');
    expect(($this->send)())->toBe(0)
        ->and(ReminderLog::sole()->kind)->toBe(ReminderKind::CareAlert);
});

test('no alert when nothing is low or expiring, or the alert is off', function () {
    ($this->at)('2026-11-19 09:05');
    expect(($this->send)())->toBe(0);

    $this->vitamin->forceFill(['units_left' => 3])->save();
    $this->user->forceFill(['care_alerts' => false])->save();
    expect(($this->send)())->toBe(0);
});

// Other users

test('each user gets only their own reminders', function () {
    ($this->dose)('08:00');
    $other = User::factory()->create();
    $this->actingAs($other);
    app(SavePushSubscription::class)->handle($other, careSub('xyz'));
    app(CreateStarterCareData::class)->handle($other);
    $theirs = app(CreateProduct::class)->handle($other, ['type' => 'vitamin', 'name' => 'Their Secret Pill', 'status' => 'in_use']);
    app(AddVitaminDose::class)->handle($other, ['product_id' => $theirs->id, 'dose_time' => '08:00']);
    $this->actingAs($this->user);

    ($this->at)('2026-11-19 08:00');
    expect(($this->send)())->toBe(2);

    Notification::assertSentTo($this->user, CareReminder::class, fn (CareReminder $n) => $n->title === '💊 Vitamin C 500mg');
    Notification::assertSentTo($other, CareReminder::class, fn (CareReminder $n) => $n->title === '💊 Their Secret Pill');
    Notification::assertNotSentTo($this->user, CareReminder::class, fn (CareReminder $n) => str_contains($n->title, 'Their Secret Pill'));
});
