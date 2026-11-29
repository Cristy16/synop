<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fresh start (D-070): old transactions and debts move into an archive the user
 * can still read. Adds the archive table and a link from transactions and debts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_archives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The user's local date of the fresh start (rule 9).
            $table->date('started_on');
            $table->string('note', 255)->nullable();
            // Accounts' openings and balances before, the real amounts typed, and totals.
            $table->json('snapshot');
            $table->timestamps();

            $table->index(['user_id', 'started_on']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('finance_archive_id')->nullable()->after('source_id')->constrained()->restrictOnDelete();
            $table->index(['user_id', 'finance_archive_id']);
        });

        Schema::table('debts', function (Blueprint $table) {
            $table->foreignId('finance_archive_id')->nullable()->after('settled_at')->constrained()->restrictOnDelete();
            $table->index(['user_id', 'finance_archive_id']);
        });
    }

    public function down(): void
    {
        Schema::table('debts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'finance_archive_id']);
            $table->dropConstrainedForeignId('finance_archive_id');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'finance_archive_id']);
            $table->dropConstrainedForeignId('finance_archive_id');
        });

        Schema::dropIfExists('finance_archives');
    }
};
