<?php

namespace App\Core\Permissions;

/**
 * Default roles copied into every new institution. Each institution can then
 * edit its own copies without affecting anyone else.
 *
 * The Owner/Admin is not a role here: users with is_owner = true always have
 * every permission of the modules in their plan.
 */
class RoleTemplates
{
    /**
     * @return array<string, array{name: string, description: string, permissions: list<string>}>
     */
    public static function all(): array
    {
        $crud = fn (string $r, array $actions = ['view', 'create', 'edit', 'delete']) => array_map(fn ($a) => "{$r}.{$a}", $actions);

        return [
            'principal' => [
                'name' => 'Principal',
                'description' => 'Academic head: students, attendance, exams, reports and approvals.',
                'permissions' => [
                    'dashboard.view', 'dashboard.finance_widgets', 'settings.view', 'branches.view', 'users.view', 'audit.view', 'records.edit_locked', 'users.reset_password',
                    'reports.view', 'reports.export', 'chat.monitor',
                    ...$crud('sessions'), ...$crud('classes'), ...$crud('sections'), ...$crud('subjects'), 'timetable.view', 'timetable.edit', ...$crud('diary'), 'diary.all',
                    ...$crud('students', ['view', 'create', 'edit']), 'students.promote', 'students.transfer', 'students.withdraw',
                    'students.documents', 'students.id_cards', 'students.medical.view', 'students.export',
                    'attendance.view', 'attendance.mark', 'attendance.mark_all', 'attendance.reports', 'staff_attendance.view', 'staff_attendance.mark',
                    'fees.view', 'fees.reports', 'expenses.view', 'expenses.approve',
                    'employees.view', 'leave.view', 'leave.approve',
                    ...$crud('exams'), 'marks.enter_all', 'results.calculate', 'results.publish', 'results.correct', 'report_cards.print', ...$crud('question_papers'), ...$crud('question_bank'), 'question_bank.approve',
                    ...$crud('notices'), 'messages.send', 'messages.bulk', 'templates.edit', ...$crud('homework'), 'homework.all', ...$crud('events'), 'certificates.view', 'certificates.create',
                ],
            ],
            'vice_principal' => [
                'name' => 'Vice Principal',
                'description' => 'Supports the principal; no approvals by default.',
                'permissions' => [
                    'dashboard.view', 'settings.view', 'branches.view', 'reports.view', 'chat.monitor',
                    'sessions.view', 'classes.view', 'sections.view', 'subjects.view', 'timetable.view', 'timetable.edit', 'diary.view', 'diary.create', 'diary.edit', 'diary.all',
                    ...$crud('students', ['view', 'create', 'edit']), 'students.documents', 'students.id_cards',
                    'attendance.view', 'attendance.mark', 'attendance.mark_all', 'attendance.reports', 'staff_attendance.view', 'staff_attendance.mark',
                    'exams.view', 'marks.enter_all', 'report_cards.print', 'question_papers.view', 'question_bank.view', 'question_bank.create', 'question_bank.edit', 'question_bank.approve',
                    'notices.view', 'notices.create', 'homework.view', 'events.view',
                ],
            ],
            'accountant' => [
                'name' => 'Accountant',
                'description' => 'Fees, receipts, expenses and accounts.',
                'permissions' => [
                    'dashboard.view', 'dashboard.finance_widgets', 'reports.view', 'reports.export',
                    'students.view', 'students.fee_profile.edit',
                    'fees.view', 'fees.structure.edit', 'fees.generate', 'fees.collect', 'fees.discount', 'fees.receipt.print',
                    'fees.cancel_invoice', 'fees.message', 'fees.reports',
                    ...$crud('expenses'), ...$crud('income'), 'cashbook.view', 'accounts.reports',
                    'employees.view', 'employees.salary.view', 'payroll.view', 'payroll.pay',
                ],
            ],
            'admission_officer' => [
                'name' => 'Admission Officer',
                'description' => 'Admissions, student records and documents.',
                'permissions' => [
                    'dashboard.view', 'classes.view', 'sections.view', 'sessions.view',
                    ...$crud('students', ['view', 'create', 'edit']), 'students.documents', 'students.id_cards', 'students.import',
                    'students.export', 'students.fee_profile.edit', 'fees.view',
                ],
            ],
            'teacher' => [
                'name' => 'Teacher',
                'description' => 'Own classes: attendance, marks, homework and question papers.',
                'permissions' => [
                    'dashboard.view', 'timetable.view', 'students.view', 'diary.view', 'diary.create', 'diary.edit',
                    'attendance.view', 'attendance.mark', 'leave.apply', 'leave.view',
                    'exams.view', 'marks.enter', ...$crud('question_papers', ['view', 'create', 'edit']), 'question_bank.view', 'question_bank.create',
                    ...$crud('homework', ['view', 'create', 'edit']), 'notices.view', 'events.view', 'chat.use',
                ],
            ],
            'class_teacher' => [
                'name' => 'Class Teacher',
                'description' => 'Teacher plus own-section attendance and report-card remarks.',
                'permissions' => [
                    'dashboard.view', 'timetable.view', 'students.view', 'students.documents', 'diary.view', 'diary.create', 'diary.edit',
                    'attendance.view', 'attendance.mark', 'attendance.reports', 'leave.apply', 'leave.view',
                    'exams.view', 'marks.enter', 'report_cards.print', ...$crud('question_papers', ['view', 'create', 'edit']), 'question_bank.view', 'question_bank.create',
                    ...$crud('homework', ['view', 'create', 'edit']), 'notices.view', 'events.view', 'chat.use',
                ],
            ],
            'exam_controller' => [
                'name' => 'Examination Controller',
                'description' => 'Exams, marks, results and question papers.',
                'permissions' => [
                    'dashboard.view', 'reports.view', 'classes.view', 'sections.view', 'subjects.view', 'students.view',
                    'attendance.view', ...$crud('exams'), 'marks.enter_all', 'results.calculate', 'results.publish',
                    'report_cards.print', ...$crud('question_papers'), ...$crud('question_bank'), 'question_bank.approve', 'events.view', 'events.create',
                ],
            ],
            'hr_manager' => [
                'name' => 'HR Manager',
                'description' => 'Employees, staff attendance, leave and payroll preparation.',
                'permissions' => [
                    'dashboard.view', 'reports.view', ...$crud('employees'), 'employees.salary.view', 'employees.salary.edit',
                    'staff_attendance.view', 'staff_attendance.mark', 'payroll.view', 'payroll.generate',
                    'leave.view', 'leave.approve',
                ],
            ],
            'librarian' => [
                'name' => 'Librarian',
                'description' => 'Library module.',
                'permissions' => ['dashboard.view', 'students.view', 'employees.view', ...$crud('library'), 'library.issue'],
            ],
            'receptionist' => [
                'name' => 'Receptionist',
                'description' => 'Front desk: student lookup, notices and fee messages.',
                'permissions' => ['dashboard.view', 'students.view', 'notices.view', 'events.view', 'fees.view', 'fees.message', 'messages.send'],
            ],
            'student' => [
                'name' => 'Student',
                'description' => 'Portal access to own records.',
                'permissions' => ['portal.access'],
            ],
            'parent' => [
                'name' => 'Parent / Guardian',
                'description' => 'Portal access to linked children only.',
                'permissions' => ['portal.access'],
            ],
        ];
    }
}
