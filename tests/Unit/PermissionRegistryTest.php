<?php

namespace Tests\Unit;

use App\Core\Permissions\PermissionRegistry;
use App\Core\Permissions\RoleTemplates;
use PHPUnit\Framework\TestCase;

class PermissionRegistryTest extends TestCase
{
    public function test_every_role_template_permission_exists(): void
    {
        $all = PermissionRegistry::allTenantNames();

        foreach (RoleTemplates::all() as $key => $role) {
            foreach ($role['permissions'] as $permission) {
                $this->assertContains($permission, $all, "Role [$key] references unknown permission [$permission]");
            }
        }
    }

    public function test_every_permission_module_is_registered(): void
    {
        $modules = array_keys(PermissionRegistry::modules());

        foreach (array_keys(PermissionRegistry::tenant()) as $module) {
            $this->assertContains($module, $modules);
        }
    }

    public function test_permission_names_are_unique(): void
    {
        $names = [];
        foreach (PermissionRegistry::tenant() as $permissions) {
            $names = [...$names, ...array_keys($permissions)];
        }

        $this->assertSame(count($names), count(array_unique($names)));
    }
}
