<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a user cascades to finance_archives and to transactions and debts at the
 * same time. With "restrict" on finance_archive_id, the result would depend on the
 * order the database runs those cascades. "Set null" removes that risk. UndoFreshStart
 * already clears the links before deleting an archive row, so nothing else changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['transactions', 'debts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropForeign(['finance_archive_id']);
                $table->foreign('finance_archive_id')->references('id')->on('finance_archives')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['transactions', 'debts'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropForeign(['finance_archive_id']);
                $table->foreign('finance_archive_id')->references('id')->on('finance_archives')->restrictOnDelete();
            });
        }
    }
};
