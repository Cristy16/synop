<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal entries (Phase 16 part D, D-084). Unlocked: title/body are encrypted
 * at rest with the app key (Laravel's encrypted cast). Locked: title, body and
 * mood are encrypted in the browser into `payload`; only the date stays readable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The day the entry is about, as the user means it (rule 9).
            $table->date('entry_on');
            $table->boolean('is_locked')->default(false);
            // Unlocked entries only (encrypted cast). Null while locked.
            $table->text('title')->nullable();
            $table->mediumText('body')->nullable();
            // App\Enums\Mood (rule 14). Null while locked.
            $table->string('mood', 20)->nullable();
            // Locked entries only: "v1.<iv>.<ciphertext>" of {title, body, mood}.
            $table->mediumText('payload')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'entry_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
