<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS phone: Android's limit of about 30 SMS parts in 30 minutes (see SmsPace). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->unsignedSmallInteger('pace')->nullable()->after('daily_limit');    // parts in 30 minutes, chosen in the app; null = 28
            $table->timestamp('limited_until')->nullable()->after('pace');             // the phone may not send before this
        });
    }

    public function down(): void
    {
        Schema::table('sms_phones', fn (Blueprint $table) => $table->dropColumn(['pace', 'limited_until']));
    }
};
