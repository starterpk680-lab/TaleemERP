<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Big audiences get their phone notifications in waves (send_after), so thousands of
 * parents do not all open the app in the same second. Urgent notices skip the waves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_outbox', function (Blueprint $table) {
            $table->timestamp('send_after')->nullable()->after('created_at');
            $table->index(['sent_at', 'send_after']);
        });
        Schema::table('notices', function (Blueprint $table) {
            $table->boolean('is_urgent')->default(false)->after('is_pinned');
        });
    }

    public function down(): void
    {
        Schema::table('push_outbox', function (Blueprint $table) {
            $table->dropIndex(['sent_at', 'send_after']);
            $table->dropColumn('send_after');
        });
        Schema::table('notices', fn (Blueprint $table) => $table->dropColumn('is_urgent'));
    }
};
