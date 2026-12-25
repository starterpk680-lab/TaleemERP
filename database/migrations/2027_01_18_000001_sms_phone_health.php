<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS phone: was the last wake-up answered, the daily self-test, and one alert per incident. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->timestamp('silent_since')->nullable()->after('silent_sweeps');      // first wake-up without any contact after it
            $table->boolean('wake_ok')->nullable()->after('silent_since');              // the last wake-up was answered in time
            $table->timestamp('wake_answered_at')->nullable()->after('wake_ok');        // last time one was
        });
        Schema::table('message_providers', function (Blueprint $table) {
            $table->timestamp('alert_opened_at')->nullable(); // the owner was told that the phone is silent
            $table->timestamp('alert_closed_at')->nullable(); // and that it works again
        });
        Schema::create('sms_phone_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sms_phone_id')->constrained('sms_phones')->cascadeOnDelete();
            $table->date('day'); // Pakistan time
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamp('answered_at')->nullable();
            $table->unique(['sms_phone_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_phone_checks');
        Schema::table('message_providers', fn (Blueprint $table) => $table->dropColumn(['alert_opened_at', 'alert_closed_at']));
        Schema::table('sms_phones', fn (Blueprint $table) => $table->dropColumn(['silent_since', 'wake_ok', 'wake_answered_at']));
    }
};
