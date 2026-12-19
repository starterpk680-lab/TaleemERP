<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Account lock after repeated wrong passwords (see App\Core\Auth\AccountLock).
 * Kept apart from "status" so unlocking never changes what an admin set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('failed_logins')->default(0)->after('last_login_ip');
            $table->json('failed_login_log')->nullable()->after('failed_logins'); // last few tries: time, network, device
            $table->timestamp('locked_at')->nullable()->after('failed_login_log');
            $table->index('locked_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['locked_at']);
            $table->dropColumn(['failed_logins', 'failed_login_log', 'locked_at']);
        });
    }
};
