<?php

use App\Actions\Notifications\SavePushSubscription;
use App\Actions\Notifications\SendCareReminders;
use App\Actions\PersonalCare\AddRoutineStep;
use App\Actions\PersonalCare\AddVitaminDose;
use App\Actions\PersonalCare\CreateProduct;
use App\Actions\PersonalCare\CreateStarterCareData;
use App\Enums\ScheduleLogStatus;
use App\Models\ReminderLog;
use App\Models\Routine;
use App\Models\ScheduleLog;
use App\Models\User;
use App\Notifications\CareReminder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/*
 * D-075: the Done / Snooze buttons on a reminder push.
 */

beforeEach(function () {
    config(['webpush.vapid.public_key' => 'test-public', 'webpush.vapid.private_key' => 'test-private']);
    Notification::fake();

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 07:00', 'Asia/Manila'));
    app(SavePushSubscription::class)->handle($this->user, ['endpoint' => 'https://fcm.googleapis.com/fcm/send/handle', 'keys' => ['p256dh' => str_repeat('B', 87), 'auth' => str_repeat('a', 22)]]);
    app(CreateStarterCareData::class)->handle($this->user);

    $this->vitamin = app(CreateProduct::class)->handle($this->user, ['type' => 'vitamin', 'name' => 'Vitamin C', 'status' => 'in_use', 'units_left' => 30]);
    $this->dose = app(AddVitaminDose::class)->handle($this->user, ['product_id' => $this->vitamin->id, 'dose_time' => '07:00', 'units' => 2]);

    // Send the reminder like the scheduler does (nobody logged in), and keep its links.
    $this->links = function () {
        auth()->logout();
        app(SendCareReminders::class)->handle();
        $links = [];
        Notification::assertSentTo($this->user, CareReminder::class, function (CareReminder $n) use (&$links) {
            $links[] = ['done' => $n->doneUrl, 'snooze' => $n->snoozeUrl, 'title' => $n->title];

            return true;
        });

        return $links;
    };
});

test('Done from the notification marks the dose taken, with no login', function () {
    [$links] = ($this->links)();

    $this->post($links['done'])->assertOk()->assertJson(['ok' => true]);

    $this->actingAs($this->user);
    expect(ScheduleLog::sole()->status)->toBe(ScheduleLogStatus::Done)
        ->and($this->vitamin->fresh()->units_left)->toBe(28)
        ->and(ReminderLog::sole()->handled_at)->not->toBeNull();

    // A second tap changes nothing.
    auth()->logout();
    $this->post($links['done'])->assertStatus(422);
    $this->actingAs($this->user);
    expect($this->vitamin->fresh()->units_left)->toBe(28);
});

test('Done on a routine marks every one of today\'s undone steps', function () {
    $this->dose->forceFill(['remind' => false])->save();
    $am = Routine::where('period', 'am')->sole();
    $am->forceFill(['remind_at' => '07:00:00'])->save();
    foreach (['Cleanser', 'Serum'] as $name) {
        app(AddRoutineStep::class)->handle($this->user, $am, ['product_id' => app(CreateProduct::class)->handle($this->user, ['type' => 'skincare', 'name' => $name, 'status' => 'in_use'])->id]);
    }

    [$links] = ($this->links)();
    $this->post($links['done'])->assertOk();

    $this->actingAs($this->user);
    expect(ScheduleLog::where('status', ScheduleLogStatus::Done->value)->count())->toBe(2);
});

test('Snooze brings the reminder back ten minutes later', function () {
    [$links] = ($this->links)();

    $this->post($links['snooze'])->assertOk();

    $this->actingAs($this->user);
    $log = ReminderLog::sole();
    expect($log->snoozed_until?->toDateTimeString())->toBe(now()->addMinutes(10)->toDateTimeString())
        ->and($log->handled_at)->toBeNull()
        ->and(ScheduleLog::count())->toBe(0);
});

test('a link without a valid signature, expired, or for another reminder is refused', function () {
    [$links] = ($this->links)();
    $log = ReminderLog::query()->withoutGlobalScope('user')->sole();

    // No signature.
    $this->post(route('reminders.done', ['log' => $log->id], absolute: false))->assertForbidden();
    // Tampered id with someone else's signature.
    $this->post(str_replace("/reminders/{$log->id}/", '/reminders/'.($log->id + 1).'/', $links['done']))->assertForbidden();

    // Expired after 12 hours.
    $this->travel(13)->hours();
    $this->post($links['done'])->assertForbidden();

    $this->actingAs($this->user);
    expect(ScheduleLog::count())->toBe(0);
});

test('a reminder from another day can\'t be acted on', function () {
    ($this->links)();
    $log = ReminderLog::query()->withoutGlobalScope('user')->sole();
    $this->travelTo(CarbonImmutable::parse('2026-11-20 06:00', 'Asia/Manila'));

    $this->post(URL::temporarySignedRoute('reminders.done', now()->addHour(), ['log' => $log->id], absolute: false))
        ->assertStatus(422);
});

test('one user\'s reminder never touches another user\'s doses', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    app(CreateStarterCareData::class)->handle($other);
    $theirs = app(CreateProduct::class)->handle($other, ['type' => 'vitamin', 'name' => 'Theirs', 'status' => 'in_use', 'units_left' => 10]);
    app(AddVitaminDose::class)->handle($other, ['product_id' => $theirs->id, 'dose_time' => '07:00']);
    $this->actingAs($this->user);

    [$mine] = ($this->links)();
    $this->post($mine['done'])->assertOk();

    $this->actingAs($other);
    expect($theirs->fresh()->units_left)->toBe(10)
        ->and(ScheduleLog::count())->toBe(0);
});

test('every reminder route is signed', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($route) => str_contains($route->getActionName(), 'ReminderActionController'));

    expect($routes)->toHaveCount(2);
    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain('signed:relative');
    }
});

test('the links need no CSRF token but other posts still do', function () {
    [$links] = ($this->links)();

    expect(app(ValidateCsrfToken::class)->getExcludedPaths())->toContain('reminders/*');
    $this->post($links['snooze'])->assertOk();
});
