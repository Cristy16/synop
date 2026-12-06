<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The private vault (Phase 16, D-081): one row per user holding the vault key,
 * locked by the master password and, separately, by the recovery code. The
 * browser does all the encryption; nothing here can be read without one of those.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vaults', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // Format of the stored values ("v1"), so it can change later.
            $table->string('version', 10);
            // App\Enums\VaultKdf (rule 14).
            $table->string('kdf', 20);
            $table->unsignedInteger('kdf_iterations');
            // Base64 of 16 random bytes each.
            $table->string('salt', 32);
            $table->string('recovery_salt', 32);
            // "v1.<iv>.<ciphertext>": the 32-byte vault key, wrapped with AES-GCM.
            $table->string('wrapped_key', 120);
            $table->string('recovery_wrapped_key', 120);
            $table->unsignedTinyInteger('auto_lock_minutes')->default(5);
            $table->boolean('journal_locked')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vaults');
    }
};
