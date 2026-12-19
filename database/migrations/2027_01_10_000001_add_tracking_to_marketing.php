<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marketing emails: delivered / opened / clicked tracking. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_messages', function (Blueprint $table) {
            $table->string('track_token', 40)->nullable()->unique()->after('message_id');
            $table->timestamp('opened_at')->nullable()->after('received_at');
            $table->timestamp('last_opened_at')->nullable()->after('opened_at');
            $table->unsignedInteger('open_count')->default(0)->after('last_opened_at');
            $table->timestamp('clicked_at')->nullable()->after('open_count');
            $table->unsignedInteger('click_count')->default(0)->after('clicked_at');
            $table->timestamp('bounced_at')->nullable()->after('click_count');
        });
        Schema::table('marketing_prospects', function (Blueprint $table) {
            $table->timestamp('opened_at')->nullable()->after('replied_at');
            $table->timestamp('clicked_at')->nullable()->after('opened_at');
        });
    }

    public function down(): void
    {
        Schema::table('marketing_messages', function (Blueprint $table) {
            $table->dropUnique(['track_token']);
            $table->dropColumn(['track_token', 'opened_at', 'last_opened_at', 'open_count', 'clicked_at', 'click_count', 'bounced_at']);
        });
        Schema::table('marketing_prospects', function (Blueprint $table) {
            $table->dropColumn(['opened_at', 'clicked_at']);
        });
    }
};
