<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-in tokens for the TaleemERP mobile apps (Laravel Sanctum).
 * One token per phone; the extra columns describe the device so users can
 * see and sign out their phones from the website.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->string('platform', 20)->nullable();     // android
            $table->string('device_model', 100)->nullable(); // e.g. Samsung SM-A125F
            $table->string('os_version', 30)->nullable();    // e.g. Android 13
            $table->string('app_version', 20)->nullable();   // e.g. 1.0.0 (1)
            $table->string('ip', 45)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
