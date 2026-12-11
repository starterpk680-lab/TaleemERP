<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The school phone can sleep and be woken by a silent Firebase push when SMS
 * is queued (like WhatsApp), instead of staying awake all day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->string('push_token', 255)->nullable()->after('token_hash');
            $table->string('wake_mode', 10)->default('always')->after('push_token'); // always | push
            $table->timestamp('woken_at')->nullable()->after('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->dropColumn(['push_token', 'wake_mode', 'woken_at']);
        });
    }
};
