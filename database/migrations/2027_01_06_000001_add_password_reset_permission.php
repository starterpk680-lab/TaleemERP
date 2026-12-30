<?php

use App\Core\Permissions\PermissionSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Principals may reset passwords of staff, parents and students (never the owner). */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionSynchronizer::class)->sync();
        $id = DB::table('permissions')->where('name', 'users.reset_password')->value('id');
        if ($id) {
            foreach (DB::table('roles')->where('key', 'principal')->pluck('id') as $roleId) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'users.reset_password')->delete();
    }
};
