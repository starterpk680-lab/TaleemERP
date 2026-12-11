<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The school's own Android phone(s) sending SMS through their SIM (TaleemERP
 * SMS Phone app). The phone collects queued messages from the website, sends
 * them, and reports back sent / delivered / failed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained('message_providers')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('token_hash', 64)->unique();
            $table->json('device')->nullable();   // brand, model, android, app_version
            $table->json('sims')->nullable();     // [{slot, carrier, number?}]
            $table->unsignedTinyInteger('sim_slot')->nullable(); // which SIM to send from (null = phone default)
            $table->unsignedTinyInteger('battery')->nullable();
            $table->boolean('charging')->default(false);
            $table->string('network', 20)->nullable();
            $table->unsignedSmallInteger('daily_limit')->default(200);
            $table->date('sent_day')->nullable();
            $table->unsignedSmallInteger('sent_today')->default(0);
            $table->boolean('paused')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('sms_phone_id')->nullable()->after('provider_id')->constrained('sms_phones')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sms_phone_id');
            $table->dropColumn('claimed_at');
        });
        Schema::dropIfExists('sms_phones');
    }
};
