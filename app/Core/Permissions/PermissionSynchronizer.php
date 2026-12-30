<?php

namespace App\Core\Permissions;

use App\Models\Permission;

/** Makes the permissions table match PermissionRegistry (idempotent). */
class PermissionSynchronizer
{
    public function sync(): int
    {
        $rows = [];
        foreach (PermissionRegistry::tenant() as $module => $permissions) {
            foreach ($permissions as $name => $label) {
                $rows[] = ['name' => $name, 'module' => $module, 'label' => $label, 'scope' => 'tenant'];
            }
        }
        foreach (PermissionRegistry::platform() as $name => $label) {
            $rows[] = ['name' => $name, 'module' => 'platform', 'label' => $label, 'scope' => 'platform'];
        }

        $now = now();
        Permission::query()->upsert(
            array_map(fn ($r) => $r + ['created_at' => $now, 'updated_at' => $now], $rows),
            ['name'],
            ['module', 'label', 'scope', 'updated_at'],
        );

        Permission::query()->whereNotIn('name', array_column($rows, 'name'))->delete();

        return count($rows);
    }
}
