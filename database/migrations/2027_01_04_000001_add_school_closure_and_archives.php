<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Closing and deleting a school:
 * - closed schools keep their data for a grace period and can be reopened in one click;
 * - every school backup file (all data, logins and uploaded files) is listed in institution_archives,
 *   so a deleted school can be restored later exactly as it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $t) {
            $t->timestamp('closed_at')->nullable()->after('suspended_at');
            $t->timestamp('purge_after')->nullable()->after('closed_at');
            $t->string('close_reason', 300)->nullable()->after('purge_after');
            $t->unsignedBigInteger('closed_by')->nullable()->after('close_reason');
            $t->string('status_before_close', 20)->nullable()->after('closed_by');
            $t->index(['status', 'purge_after']);
        });

        Schema::create('institution_archives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('original_institution_id')->index();
            $t->string('name', 150);
            $t->string('slug', 60);
            $t->string('kind', 12);            // closed | deleted | manual | uploaded
            $t->string('status', 12)->default('pending'); // pending | ready | failed
            $t->string('file', 120)->nullable();
            $t->unsignedBigInteger('bytes')->default(0);
            $t->char('checksum', 64)->nullable(); // sha256 of the file
            $t->boolean('encrypted')->default(false);
            $t->json('stats')->nullable();      // tables, rows, users, students, files
            $t->string('error', 500)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('restored_at')->nullable();
            $t->unsignedBigInteger('restored_by')->nullable();
            $t->string('restore_status', 12)->nullable(); // queued | running | done | failed
            $t->string('restore_error', 500)->nullable();
            $t->string('restore_slug', 60)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_archives');
        Schema::table('institutions', function (Blueprint $t) {
            $t->dropIndex(['status', 'purge_after']);
            $t->dropColumn(['closed_at', 'purge_after', 'close_reason', 'closed_by', 'status_before_close']);
        });
    }
};
