<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saved passwords (Phase 16 part C, D-082). Each row is one item encrypted in the
 * browser: site, username, password, link and notes are all inside `payload`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vault_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // "v1.<iv>.<ciphertext>" (App\Rules\Ciphertext).
            $table->text('payload');
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_items');
    }
};
