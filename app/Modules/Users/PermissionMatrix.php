<?php

namespace App\Modules\Users;

use App\Core\Permissions\PermissionRegistry;
use App\Models\Institution;
use App\Models\User;

/**
 * Turns the permission registry into the grid shown on the role and user
 * permission screens: module → resource → actions.
 */
class PermissionMatrix
{
    private const ACTION_ORDER = ['view', 'create', 'edit', 'delete'];

    /** @return list<array{key: string, name: string, groups: list<array{resource: string, label: string, permissions: list<array{name: string, action: string, label: string}>}>}> */
    public static function for(Institution $institution): array
    {
        $modules = PermissionRegistry::modules();
        $enabled = $institution->enabledModules();
        $out = [];

        foreach (PermissionRegistry::tenant() as $module => $permissions) {
            if (! in_array($module, $enabled, true) || $module === 'portal') {
                continue;
            }
            $groups = [];
            foreach ($permissions as $name => $label) {
                $resource = str_contains($name, '.') ? substr($name, 0, strrpos($name, '.')) : $name;
                $action = substr($name, strrpos($name, '.') + 1);
                // CRUD actions of a resource go in one row; everything else gets its own row.
                $isCrud = in_array($action, self::ACTION_ORDER, true) && ! str_contains($resource, '.');
                $rowKey = $isCrud ? $resource : $name;
                $groups[$rowKey] ??= ['resource' => $rowKey, 'label' => $isCrud ? self::resourceLabel($resource) : $label, 'permissions' => []];
                $groups[$rowKey]['permissions'][] = ['name' => $name, 'action' => $isCrud ? $action : 'allow', 'label' => $label];
            }
            $out[] = ['key' => $module, 'name' => $modules[$module]['name'], 'groups' => array_values($groups)];
        }

        return $out;
    }

    /** Permissions a user may hand out: owners anything, others only what they have. @return list<string> */
    public static function grantable(User $actor): array
    {
        return array_keys($actor->effectivePermissions());
    }

    private static function resourceLabel(string $resource): string
    {
        return [
            'users' => 'Users', 'roles' => 'Roles', 'employees' => 'Staff records', 'sessions' => 'Academic sessions', 'classes' => 'Classes',
            'sections' => 'Sections', 'subjects' => 'Subjects', 'timetable' => 'Timetable', 'students' => 'Students', 'attendance' => 'Attendance',
            'expenses' => 'Expenses', 'income' => 'Other income', 'exams' => 'Exams', 'question_papers' => 'Question papers', 'question_bank' => 'Question bank', 'notices' => 'Notices',
            'homework' => 'Homework', 'library' => 'Library', 'certificates' => 'Certificates', 'inventory' => 'Inventory', 'events' => 'Events',
            'dashboard' => 'Dashboard', 'settings' => 'Settings', 'branches' => 'Branches', 'billing' => 'Subscription', 'reports' => 'Reports',
            'fees' => 'Fees', 'payroll' => 'Payroll', 'leave' => 'Leave', 'staff_attendance' => 'Staff attendance', 'messages' => 'Messages',
        ][$resource] ?? ucfirst(str_replace('_', ' ', $resource));
    }
}
