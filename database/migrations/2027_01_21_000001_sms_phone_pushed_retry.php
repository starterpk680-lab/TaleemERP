<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS that travelled inside a wake-up and were never reported: wake the phone again, and notice a phone that cannot open them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->timestamp('pushed_at')->nullable(); // when it travelled inside a wake-up; empty when the phone collected it
        });
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->timestamp('sms_contact_at')->nullable()->after('sms_woken_at'); // first contact after the last wake-up with SMS inside
            $table->timestamp('plain_until')->nullable()->after('sms_contact_at');  // only wake-ups without SMS until then
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('pushed_at'));
        Schema::table('sms_phones', fn (Blueprint $table) => $table->dropColumn(['sms_contact_at', 'plain_until']));
    }
};
