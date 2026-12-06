<?php

use App\Http\Controllers\ReminderActionController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// Done / Snooze on a reminder push (D-075). Called by the service worker without a
// login session: the signed link says which reminder. No CSRF token (bootstrap/app.php).
Route::middleware(['signed:relative', 'throttle:30,1'])->group(function () {
    Route::post('reminders/{log}/done', [ReminderActionController::class, 'done'])->whereNumber('log')->name('reminders.done');
    Route::post('reminders/{log}/snooze', [ReminderActionController::class, 'snooze'])->whereNumber('log')->name('reminders.snooze');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Companion setup after sign-up (Phase 10). Not behind 'onboarded', or it would loop.
    Route::livewire('welcome/companion', 'pages::onboarding.companion')->name('onboarding');
});

Route::middleware(['auth', 'verified', 'onboarded'])->group(function () {
    // Today is the home screen after login (D-038). Old /dashboard links land there.
    Route::livewire('today', 'pages::today.index')->name('today');
    Route::redirect('dashboard', 'today')->name('dashboard');

    Route::livewire('tasks', 'pages::tasks.index')->name('tasks.index');

    // Finance: one sidebar link, four tabs (D-041).
    Route::livewire('finance', 'pages::finance.overview')->name('finance.overview');
    Route::livewire('finance/accounts', 'pages::finance.accounts')->name('finance.accounts');
    Route::livewire('finance/transactions', 'pages::finance.transactions')->name('finance.transactions');
    Route::livewire('finance/debts', 'pages::finance.debts')->name('finance.debts');
    Route::livewire('finance/archive', 'pages::finance.archive')->name('finance.archive');

    // Personal Care: one sidebar link, tabs (D-045).
    Route::livewire('care', 'pages::care.products')->name('care.products');
    Route::livewire('care/routines', 'pages::care.routines')->name('care.routines');
    Route::livewire('care/vitamins', 'pages::care.vitamins')->name('care.vitamins');
    Route::livewire('care/conflicts', 'pages::care.conflicts')->name('care.conflicts');
    Route::livewire('care/spending', 'pages::care.spending')->name('care.spending');

    // School: one sidebar link, tabs (D-048).
    Route::livewire('school', 'pages::school.courses')->name('school.courses');
    Route::livewire('school/activities', 'pages::school.activities')->name('school.activities');
    Route::livewire('school/semesters', 'pages::school.semesters')->name('school.semesters');

    // Wants list (D-049).
    Route::livewire('wants', 'pages::wants.index')->name('wants.index');

    // Private (Phase 16): saved passwords, always locked (D-082).
    Route::livewire('passwords', 'pages::vault.index')->name('vault.index');

    // Private (Phase 16): the journal; locked only when the owner turns it on (D-084).
    Route::livewire('journal', 'pages::journal.index')->name('journal.index');
});

require __DIR__.'/settings.php';
