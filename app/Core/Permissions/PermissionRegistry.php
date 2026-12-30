<?php

namespace App\Core\Permissions;

/**
 * Single source of truth for modules and permissions.
 * Synced into the `permissions` table by PermissionsSeeder (idempotent).
 *
 * Naming: {resource}.{action}. CRUD resources expand to view/create/edit/delete.
 */
class PermissionRegistry
{
    private const CRUD = ['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete'];

    /**
     * Modules available to institutions. `core` modules are always enabled.
     *
     * @return array<string, array{name: string, core: bool, description: string}>
     */
    public static function modules(): array
    {
        return [
            'core' => ['name' => 'Core', 'core' => true, 'description' => 'Dashboard, settings, users and roles.'],
            'academics' => ['name' => 'Academics', 'core' => true, 'description' => 'Sessions, classes, sections, subjects and timetable.'],
            'students' => ['name' => 'Students', 'core' => true, 'description' => 'Admissions, profiles, guardians and documents.'],
            'attendance' => ['name' => 'Attendance', 'core' => true, 'description' => 'Student and staff attendance.'],
            'fees' => ['name' => 'Fees & Accounts', 'core' => false, 'description' => 'Fee structures, collection, receipts, expenses.'],
            'payroll' => ['name' => 'HR & Payroll', 'core' => false, 'description' => 'Employees, salaries, payroll and leave.'],
            'exams' => ['name' => 'Examinations', 'core' => false, 'description' => 'Exams, marks, results, report cards, question papers.'],
            'communication' => ['name' => 'Communication', 'core' => false, 'description' => 'SMS, notices and message templates.'],
            'homework' => ['name' => 'Homework', 'core' => false, 'description' => 'Homework and submissions.'],
            'library' => ['name' => 'Library', 'core' => false, 'description' => 'Books, issue and return.'],
            'certificates' => ['name' => 'Certificates', 'core' => false, 'description' => 'Character, leaving and custom certificates.'],
            'inventory' => ['name' => 'Inventory', 'core' => false, 'description' => 'Items, stock and issue tracking.'],
            'events' => ['name' => 'Events', 'core' => false, 'description' => 'Events and calendar.'],
            'portal' => ['name' => 'Student & Parent Portal', 'core' => false, 'description' => 'Portal access for students and parents.'],
        ];
    }

    /**
     * Tenant permissions grouped by module.
     *
     * @return array<string, array<string, string>> module => [permission => label]
     */
    public static function tenant(): array
    {
        return [
            'core' => [
                'dashboard.view' => 'View dashboard',
                'dashboard.finance_widgets' => 'See finance widgets on dashboard',
                'settings.view' => 'View institution settings',
                'settings.edit' => 'Edit institution settings',
                'records.edit_locked' => 'Correct locked records (with a reason, logged)',
                'branches.view' => 'View branches',
                'branches.edit' => 'Edit branch details',
                ...self::crud('users', 'users'),
                'users.permissions' => 'Manage individual user permissions',
                'users.reset_password' => 'Reset passwords of staff, parents and students (not the owner)',
                ...self::crud('roles', 'roles'),
                // Basic staff directory is core (teachers must exist to be assigned); salaries are in HR & Payroll.
                ...self::crud('employees', 'staff records'),
                'audit.view' => 'View audit log',
                'billing.view' => 'View subscription & billing',
                'billing.pay' => 'Submit subscription payments',
                'reports.view' => 'View reports',
                'reports.export' => 'Export reports',
            ],
            'academics' => [
                ...self::crud('sessions', 'academic sessions'),
                ...self::crud('classes', 'classes'),
                ...self::crud('sections', 'sections'),
                ...self::crud('subjects', 'subjects'),
                'timetable.view' => 'View timetable',
                'timetable.edit' => 'Edit timetable',
                // Daily diary / classwork (core: every plan)
                ...self::crud('diary', 'diary entries'),
                'diary.all' => 'Manage the diary of all classes',
            ],
            'students' => [
                ...self::crud('students', 'students'),
                'students.import' => 'Import students',
                'students.export' => 'Export students',
                'students.promote' => 'Promote students',
                'students.transfer' => 'Transfer students',
                'students.withdraw' => 'Withdraw students',
                'students.documents' => 'Manage student documents',
                'students.id_cards' => 'Print student ID cards',
                'students.medical.view' => 'View medical notes',
                'students.fee_profile.edit' => 'Change individual student fees',
            ],
            'attendance' => [
                'attendance.view' => 'View student attendance',
                'attendance.mark' => 'Mark student attendance (own sections)',
                'attendance.mark_all' => 'Mark attendance for any section',
                'attendance.edit_locked' => 'Edit locked (submitted) attendance',
                'attendance.rules' => 'Change attendance and record-locking rules',
                'attendance.reports' => 'Attendance reports',
                'staff_attendance.view' => 'View staff attendance',
                'staff_attendance.mark' => 'Mark staff attendance',
            ],
            'fees' => [
                'fees.view' => 'View fees',
                'fees.structure.edit' => 'Edit fee structures',
                'fees.generate' => 'Generate fee invoices',
                'fees.collect' => 'Collect fees',
                'fees.discount' => 'Apply discounts',
                'fees.receipt.print' => 'Print receipts',
                'fees.reverse' => 'Reverse payments',
                'fees.cancel_invoice' => 'Cancel invoices',
                'fees.message' => 'Send fee messages',
                'fees.reports' => 'Fee reports',
                ...self::crud('expenses', 'expenses'),
                'expenses.approve' => 'Approve expenses',
                ...self::crud('income', 'other income'),
                'cashbook.view' => 'View cashbook',
                'accounts.reports' => 'Accounts reports',
            ],
            'payroll' => [
                'employees.salary.view' => 'View salaries',
                'employees.salary.edit' => 'Change salaries',
                'payroll.view' => 'View payroll',
                'payroll.generate' => 'Generate payroll',
                'payroll.finalize' => 'Finalize payroll',
                'payroll.pay' => 'Record salary payments',
                'leave.view' => 'View leave',
                'leave.apply' => 'Apply for leave',
                'leave.approve' => 'Approve leave',
            ],
            'exams' => [
                ...self::crud('exams', 'exams'),
                'marks.enter' => 'Enter marks (own subjects)',
                'marks.enter_all' => 'Enter marks (all subjects)',
                'results.calculate' => 'Calculate results',
                'results.publish' => 'Publish results',
                'results.correct' => 'Correct marks after results are published, and unpublish',
                'report_cards.print' => 'Print report cards',
                ...self::crud('question_papers', 'question papers'),
                ...self::crud('question_bank', 'question bank questions'),
                'question_bank.approve' => 'Approve question bank questions',
            ],
            'communication' => [
                'messages.send' => 'Send individual messages',
                'messages.bulk' => 'Send bulk messages',
                'templates.edit' => 'Edit message templates',
                'providers.edit' => 'Configure SMS providers',
                'chat.use' => 'Chat with parents of own classes',
                'chat.monitor' => 'Read all parent–teacher chats',
                ...self::crud('notices', 'notices'),
            ],
            'homework' => [...self::crud('homework', 'homework'), 'homework.all' => 'Manage homework of all classes'],
            'library' => [...self::crud('library', 'library records'), 'library.issue' => 'Issue and return books'],
            'certificates' => self::crud('certificates', 'certificates'),
            'inventory' => self::crud('inventory', 'inventory'),
            'events' => self::crud('events', 'events'),
            'portal' => [
                'portal.access' => 'Access student/parent portal',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function platform(): array
    {
        return [
            'platform.applications.manage' => 'Review institution applications',
            'platform.institutions.manage' => 'Manage institutions',
            'platform.institutions.delete' => 'Close, delete, erase and restore schools (school backups)',
            'platform.plans.manage' => 'Manage plans',
            'platform.payments.manage' => 'Verify subscription payments',
            'platform.quotations.manage' => 'Manage quotation requests',
            'platform.marketing.manage' => 'Email schools to introduce TaleemERP (Marketing)',
            'platform.cms.manage' => 'Manage website content',
            'platform.appearance.edit' => 'Edit appearance & branding',
            'platform.reports.view' => 'View platform reports',
            'platform.impersonate' => 'Impersonate institution users',
            'platform.settings.edit' => 'Edit platform settings',
            'platform.audit.view' => 'View platform audit log',
            'platform.question_bank.manage' => 'Manage the shared question bank',
        ];
    }

    /** @return list<string> */
    public static function allTenantNames(): array
    {
        return array_keys(array_merge(...array_values(self::tenant())));
    }

    /** @return list<string> */
    public static function coreModuleKeys(): array
    {
        return array_keys(array_filter(self::modules(), fn ($m) => $m['core']));
    }

    /** Module key that owns a permission, or null if unknown. */
    public static function moduleOf(string $permission): ?string
    {
        foreach (self::tenant() as $module => $permissions) {
            if (array_key_exists($permission, $permissions)) {
                return $module;
            }
        }

        return null;
    }

    /** @return array<string, string> */
    private static function crud(string $resource, string $noun): array
    {
        $out = [];
        foreach (self::CRUD as $action => $verb) {
            $out["{$resource}.{$action}"] = "{$verb} {$noun}";
        }

        return $out;
    }
}
