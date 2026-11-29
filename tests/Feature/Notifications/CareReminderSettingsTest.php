<?php

use App\Actions\Notifications\UpdateNotificationSettings;
use App\Actions\PersonalCare\AddVitaminDose;
use App\Actions\PersonalCare\CreateProduct;
use App\Actions\PersonalCare\CreateStarterCareData;
use App\Actions\PersonalCare\UpdateRoutineReminder;
use App\Models\Routine;
use App\Models\User;
use App\Models\VitaminDose;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * D-075 / D-076: where reminders are set, and the alarm-clock time picker.
 */

beforeEach(function () {
    $this->user = User::factory()->create(); // Asia/Manila
    $this->actingAs($this->user);
    $this->travelTo(CarbonImmutable::parse('2026-11-19 09:00:00', 'Asia/Manila'));
    app(CreateStarterCareData::class)->handle($this->user);
    $this->am = Routine::where('period', 'am')->sole();
});

// Time picker

test('the time picker renders bound to its property, with wheels and quick picks', function () {
    $vitamin = app(CreateProduct::class)->handle($this->user, ['type' => 'vitamin', 'name' => 'Vitamin C', 'status' => 'in_use']);

    Livewire::test('pages::care.vitamins')
        ->call('addDose', $vitamin->id)
        ->assertSeeHtml('data-time-picker')
        ->assertSeeHtml('x-modelable="value"')
        ->assertSeeHtml('wire:model="dose_time"')
        ->assertSeeHtml('data-test="wheel-hour"')
        ->assertSeeHtml('data-test="wheel-minute"')
        ->assertSeeHtml('data-test="wheel-ampm"')
        ->assertSeeHtml('data-test="time-picker-set"');
});

// Doses

test('a dose saves its picked time and reminder switch', function () {
    $vitamin = app(CreateProduct::class)->handle($this->user, ['type' => 'vitamin', 'name' => 'Vitamin C', 'status' => 'in_use']);

    Livewire::test('pages::care.vitamins')
        ->call('addDose', $vitamin->id)
        ->assertSet('remind', true)
        ->set('dose_time', '21:15')
        ->set('remind', false)
        ->call('saveDose')
        ->assertHasNoErrors();

    $dose = VitaminDose::sole();
    expect(substr($dose->dose_time, 0, 5))->toBe('21:15')
        ->and($dose->remind)->toBeFalse();

    Livewire::test('pages::care.vitamins')
        ->call('editDose', $dose->id)
        ->assertSet('remind', false)
        ->set('remind', true)
        ->call('saveDose');
    expect($dose->fresh()->remind)->toBeTrue();
});

test('doses remind by default and show a bell', function () {
    $vitamin = app(CreateProduct::class)->handle($this->user, ['type' => 'vitamin', 'name' => 'Vitamin C', 'status' => 'in_use']);
    app(AddVitaminDose::class)->handle($this->user, ['product_id' => $vitamin->id, 'dose_time' => '08:00']);

    expect(VitaminDose::sole()->remind)->toBeTrue();
    Livewire::test('pages::care.vitamins')->assertSeeHtml('data-test="dose-reminder-on"');
});

// Routines

test('a routine reminder is set from the Routines page and turned off again', function () {
    Livewire::test('pages::care.routines')
        ->assertSet('period', 'am')
        ->assertSeeHtml('data-test="routine-reminder"')
        ->assertSet('reminderTime', '')
        ->set('reminderTime', '07:30')
        ->assertHasNoErrors();

    expect($this->am->fresh()->remind_at)->toStartWith('07:30');

    Livewire::test('pages::care.routines')
        ->assertSet('reminderTime', '07:30')
        ->set('reminderTime', '');
    expect($this->am->fresh()->remind_at)->toBeNull();
});

test('switching tabs shows that routine\'s own reminder', function () {
    Routine::where('period', 'pm')->sole()->forceFill(['remind_at' => '21:30:00'])->save();

    Livewire::test('pages::care.routines')
        ->assertSet('reminderTime', '')
        ->set('period', 'pm')
        ->assertSet('reminderTime', '21:30');
});

test('the Routines page says when this device has no notifications', function () {
    $this->am->forceFill(['remind_at' => '07:00:00'])->save();

    Livewire::test('pages::care.routines')->assertSeeHtml('data-test="no-push-device"');
});

test('a bad reminder time is refused', function () {
    expect(fn () => app(UpdateRoutineReminder::class)->handle($this->user, $this->am, '25:99'))
        ->toThrow(ValidationException::class);
});

test('another user\'s routine reminder can\'t be changed', function () {
    $other = User::factory()->create();
    $this->actingAs($other);
    app(CreateStarterCareData::class)->handle($other);
    $theirs = Routine::where('period', 'am')->sole();
    $this->actingAs($this->user);

    expect(fn () => app(UpdateRoutineReminder::class)->handle($this->user, $theirs, '07:00'))
        ->toThrow(AuthorizationException::class);

    $this->actingAs($other);
    expect($theirs->fresh()->remind_at)->toBeNull();
});

// Settings

test('Settings saves the two Personal Care switches and uses the clock picker', function () {
    Livewire::test('pages::settings.notifications')
        ->assertSet('care_reminders', true)
        ->assertSet('care_alerts', true)
        ->assertSeeHtml('data-test="care-reminder-settings"')
        ->set('morning_summary_enabled', true)
        ->assertSeeHtml('wire:model="morning_summary_time"')
        ->assertSeeHtml('data-time-picker')
        ->set('care_reminders', false)
        ->set('care_alerts', false)
        ->call('save')
        ->assertHasNoErrors();

    $user = $this->user->fresh();
    expect($user->care_reminders)->toBeFalse()->and($user->care_alerts)->toBeFalse();
});

test('the switches are left alone when not given', function () {
    $this->user->forceFill(['care_alerts' => false])->save();

    app(UpdateNotificationSettings::class)->handle($this->user, ['morning_summary_enabled' => false]);

    expect($this->user->fresh()->care_alerts)->toBeFalse();
});
