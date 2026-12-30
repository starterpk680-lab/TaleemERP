<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marketing: whether a school's number is on WhatsApp, as the Super Admin saw it there. Null = not checked. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_prospects', fn (Blueprint $table) => $table->boolean('whatsapp')->nullable()->after('sms_ok'));
    }

    public function down(): void
    {
        Schema::table('marketing_prospects', fn (Blueprint $table) => $table->dropColumn('whatsapp'));
    }
};
