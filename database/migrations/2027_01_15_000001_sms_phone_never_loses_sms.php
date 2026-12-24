<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS phone: an SMS that has to wait (no signal) says until when, a silent phone is woken less
 * often, and a Firebase address that Google calls dead is remembered (only its hash).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->unsignedSmallInteger('postponed')->default(0)->after('attempts'); // times "try later"
            $table->timestamp('next_try_at')->nullable()->after('postponed');
            $table->unsignedBigInteger('postponed_by')->nullable()->after('next_try_at'); // only this phone waits; null = no phone may send it before
            $table->timestamp('expires_at')->nullable()->after('postponed_by'); // too late after this
            $table->index(['status', 'expires_at']);
        });
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->timestamp('sms_woken_at')->nullable()->after('woken_at');        // last wake-up that carried SMS and got no answer yet
            $table->unsignedSmallInteger('unanswered_sms_wakes')->default(0)->after('sms_woken_at');
            $table->unsignedSmallInteger('silent_sweeps')->default(0)->after('unanswered_sms_wakes');
            $table->string('dead_push_hash', 64)->nullable()->after('push_token');
        });
        // Until now every hand-out counted as a try. From now on only real tries do, so waiting SMS start at none.
        DB::table('messages')->whereIn('status', ['queued', 'sending'])
            ->whereIn('provider_id', DB::table('message_providers')->where('driver', 'taleem_phone')->select('id'))
            ->update(['attempts' => 0]);
        // SMS waiting now, some perhaps for weeks: an absence alert ends with its day in Pakistan (UTC+5, no summer time), others after 3 days.
        $waiting = fn () => DB::table('messages')->where('channel', 'sms')->whereIn('status', ['queued', 'sending', 'failed']);
        $absence = DB::table('message_batches')->where('source', 'absent_alert')->select('id');
        $waiting()->update(['expires_at' => DB::raw('DATE_ADD(created_at, INTERVAL 3 DAY)')]);
        $waiting()->whereIn('batch_id', $absence)->update(['expires_at' => DB::raw('DATE_SUB(DATE_ADD(DATE(DATE_ADD(created_at, INTERVAL 5 HOUR)), INTERVAL 1 DAY), INTERVAL 5 HOUR)')]);
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn(['postponed', 'next_try_at', 'postponed_by', 'expires_at']);
        });
        Schema::table('sms_phones', function (Blueprint $table) {
            $table->dropColumn(['sms_woken_at', 'unanswered_sms_wakes', 'silent_sweeps', 'dead_push_hash']);
        });
    }
};
