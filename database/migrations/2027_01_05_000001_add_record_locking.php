<?php

use App\Core\Permissions\PermissionSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Record locking (Settings → Record locking). The old "Lock attendance after it is submitted"
 * switch becomes the student attendance rule; principals may correct locked records.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('institutions')->whereNotNull('settings')->get(['id', 'settings']) as $i) {
            $s = json_decode((string) $i->settings, true);
            if (! is_array($s) || ! array_key_exists('lock_after_submit', (array) ($s['attendance'] ?? []))) {
                continue;
            }
            $s['locking'] = ['student_attendance' => $s['attendance']['lock_after_submit'] ? 'on_save' : 'open'] + (array) ($s['locking'] ?? []);
            unset($s['attendance']['lock_after_submit']);
            DB::table('institutions')->where('id', $i->id)->update(['settings' => json_encode($s)]);
        }

        app(PermissionSynchronizer::class)->sync();
        $id = DB::table('permissions')->where('name', 'records.edit_locked')->value('id');
        if ($id) {
            foreach (DB::table('roles')->where('key', 'principal')->pluck('id') as $roleId) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'records.edit_locked')->delete();
    }
};
