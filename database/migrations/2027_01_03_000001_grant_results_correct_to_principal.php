<?php

use App\Core\Permissions\PermissionSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Principals correct marks after results are published (and are the ones who may unpublish). */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionSynchronizer::class)->sync();
        $id = DB::table('permissions')->where('name', 'results.correct')->value('id');
        if (! $id) {
            return;
        }
        foreach (DB::table('roles')->where('key', 'principal')->pluck('id') as $roleId) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'results.correct')->delete();
    }
};
