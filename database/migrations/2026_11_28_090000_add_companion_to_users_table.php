<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The companion character that sets the app's colours (App\Enums\Companion).
            $table->string('companion', 20)->default('cat')->after('morning_summary_sent_on');
            $table->string('companion_name', 30)->nullable()->after('companion');
            // When the user finished or skipped the companion setup. Null = show it.
            $table->timestamp('onboarded_at')->nullable()->after('companion_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['companion', 'companion_name', 'onboarded_at']);
        });
    }
};
