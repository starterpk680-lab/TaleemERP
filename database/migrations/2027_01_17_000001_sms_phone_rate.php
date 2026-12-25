<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS settings: the school's own speed for a phone, in SMS (people) an hour or a minute. Null = as fast as Android allows. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->unsignedSmallInteger('rate_count')->nullable()->after('limited_until');
            $table->string('rate_unit', 6)->nullable()->after('rate_count'); // hour | minute
        });
    }

    public function down(): void
    {
        Schema::table('sms_phones', fn (Blueprint $table) => $table->dropColumn(['rate_count', 'rate_unit']));
    }
};
