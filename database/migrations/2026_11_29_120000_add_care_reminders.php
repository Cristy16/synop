<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personal Care reminders (D-075): a time per routine, an on/off per vitamin dose,
 * two switches per user, and a log so each item is reminded once a day (plus snoozes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routines', function (Blueprint $table) {
            // Local time for the routine's reminder (rule 9); null = off.
            $table->time('remind_at')->nullable()->after('name');
        });

        Schema::table('vitamin_doses', function (Blueprint $table) {
            $table->boolean('remind')->default(true)->after('meal_note');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('care_reminders')->default(true)->after('morning_summary_sent_on');
            $table->boolean('care_alerts')->default(true)->after('care_reminders');
        });

        Schema::create('reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // dose · routine · care_alert (App\Enums\ReminderKind)
            $table->string('kind', 20);
            // The dose or routine id; null for the daily care alert.
            $table->unsignedBigInteger('remindable_id')->nullable();
            // The user's local date (rule 9).
            $table->date('on_date');
            $table->timestamp('sent_at');
            $table->timestamp('snoozed_until')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'kind', 'remindable_id', 'on_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_logs');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['care_reminders', 'care_alerts']);
        });

        Schema::table('vitamin_doses', function (Blueprint $table) {
            $table->dropColumn('remind');
        });

        Schema::table('routines', function (Blueprint $table) {
            $table->dropColumn('remind_at');
        });
    }
};
