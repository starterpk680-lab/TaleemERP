<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Instant phone notifications (Firebase Cloud Messaging). Each app sign-in
 * (personal access token) can carry the phone's push address; signing out
 * deletes the token and so stops pushes to that phone. The outbox keeps
 * every push until Google accepts it, so a failed send is retried by the
 * every-minute cron.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('push_token', 255)->nullable()->after('ip');
            $table->timestamp('push_updated_at')->nullable()->after('push_token');
            $table->index('push_token');
        });

        Schema::create('push_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title', 150);
            $table->string('body', 300)->nullable();
            $table->json('data')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error', 200)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->index(['sent_at', 'attempts']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_outbox');
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropIndex(['push_token']);
            $table->dropColumn(['push_token', 'push_updated_at']);
        });
    }
};
