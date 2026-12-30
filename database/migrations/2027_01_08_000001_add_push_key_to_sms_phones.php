<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Key the SMS phone made for itself, so the website can put waiting SMS inside the wake-up
 * push, encrypted (AES-256-GCM). Stored encrypted with APP_KEY (model cast).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->text('push_key')->nullable()->after('push_token');
        });
    }

    public function down(): void
    {
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->dropColumn('push_key');
        });
    }
};
