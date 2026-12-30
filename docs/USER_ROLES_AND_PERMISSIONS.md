# TaleemERP — User Roles & Permissions

> Phase 0 planning document

## 1. Model

- **Permissions** are a global catalogue named `module.action` (e.g. `fees.collect`). Each module declares its permissions in `permissions.php`; a seeder syncs them.
- **Roles** are bundles of permissions. System role *templates* are copied into each institution at provisioning, so every institution can rename, edit or add roles without affecting others (`roles.institution_id`). Implemented with TaleemERP's own RBAC layer (Phase 1), not spatie/laravel-permission.
- **Direct permissions** can be granted to (or, via a deny list, removed from) an individual user — this is the "custom permissions per sub-user" requirement.
- **Effective permissions** = role permissions ∪ direct grants − direct denials, then intersected with the **modules in the institution's plan** and the **subscription state** (grace = view-only).
- **Scope** dimensions beyond permissions: tenant (always), branch (`branch_user`), ownership (teacher → own classes/subjects; parent → linked children; student → self).

## 2. Platform roles (no institution)

| Role | Description |
|---|---|
| **Super Admin** | Platform owner. Full access to `/admin`. Cannot be created from tenant side. 2FA strongly recommended. |
| Platform Staff (optional, later) | Limited Super Admin role (e.g. support agent: view applications/institutions, no plan or appearance changes). Uses the same permission system with `platform.*` permissions. |

## 3. Institution roles (system templates)

| Role | Typical access |
|---|---|
| Institution Admin / Owner | Everything in the institution, incl. users, roles, settings, billing, editing locked attendance, reversing payments. Cannot be restricted by other users. One owner per institution (transferable by Super Admin). |
| Principal | All academic & student modules, reports, approvals (leave, expenses), view finance; no billing/users unless granted. |
| Vice Principal | As Principal minus approvals by default. |
| Accountant | Fees (generate, collect, receipts, reversals request), expenses, accounts reports, view salaries / payroll. |
| Admission Officer | Students create/edit, documents, guardians, ID cards, admission fee collection (optional). |
| Teacher | Own timetable, attendance for assigned sections, marks entry for own subjects, homework, question papers, view own students. |
| Class Teacher | Teacher + attendance for own section, report-card remarks, student profiles of own section. |
| Examination Controller | Exams, schedules, marks (all), results publishing, report cards, question papers. |
| HR Manager | Employees, staff attendance, leave, payroll preparation. |
| Librarian | Library module. |
| Receptionist | Student search (limited fields), enquiries, notices view, visitor-facing info, fee message sending (optional). |
| Student | Portal: self only. |
| Parent / Guardian | Portal: linked children only. |

## 4. Permission catalogue (initial)

Pattern: each resource has `view`, `create`, `edit`, `delete` unless noted; extra actions listed.

| Module | Permissions |
|---|---|
| Dashboard | `dashboard.view`, `dashboard.finance_widgets` |
| Settings | `settings.view`, `settings.edit`, `branches.view`, `branches.edit`, `branches.switch` |
| Users | `users.view/create/edit/delete`, `users.permissions` (manage grants), `roles.view/create/edit/delete` |
| Academics | `sessions.*`, `classes.*`, `sections.*`, `subjects.*`, `timetable.view`, `timetable.edit` |
| Students | `students.view/create/edit/delete`, `students.import`, `students.export`, `students.promote`, `students.transfer`, `students.withdraw`, `students.documents`, `students.id_cards`, `students.medical.view`, `students.fee_profile.edit` |
| Attendance | `attendance.view`, `attendance.mark`, `attendance.edit_locked`, `attendance.reports`, `staff_attendance.view`, `staff_attendance.mark` |
| Fees | `fees.view`, `fees.structure.edit`, `fees.generate`, `fees.collect`, `fees.discount`, `fees.receipt.print`, `fees.reverse`, `fees.cancel_invoice`, `fees.message`, `fees.reports` |
| Accounts | `expenses.view/create/edit/delete`, `expenses.approve`, `income.*`, `cashbook.view`, `accounts.reports` |
| HR | `employees.view/create/edit/delete`, `employees.salary.view`, `employees.salary.edit`, `payroll.view`, `payroll.generate`, `payroll.finalize`, `payroll.pay`, `leave.view`, `leave.apply`, `leave.approve` |
| Exams | `exams.view/create/edit/delete`, `marks.enter`, `marks.enter_all`, `results.calculate`, `results.publish`, `report_cards.print`, `question_papers.view/create/edit/delete` |
| Communication | `messages.send`, `messages.bulk`, `templates.edit`, `providers.edit`, `notices.view/create/edit/delete` |
| Optional | `homework.*`, `library.*`, `certificates.*`, `inventory.*`, `events.*` |
| Reports | `reports.view`, `reports.export` |
| Billing | `billing.view`, `billing.pay` (Owner by default) |
| Audit | `audit.view` |

Platform: `platform.applications.*`, `platform.institutions.*`, `platform.plans.*`, `platform.payments.*`, `platform.quotations.*`, `platform.cms.*`, `platform.appearance.edit`, `platform.reports.view`, `platform.impersonate`, `platform.settings.edit`.

## 5. Default matrix (excerpt)

V = view, C = create, E = edit, D = delete, ✓ = special action granted

| Area | Owner | Principal | Accountant | Admission | Teacher | Class T. | Exam Ctrl | HR | Librarian | Reception |
|---|---|---|---|---|---|---|---|---|---|---|
| Students | VCED | VCE | V | VCE | V (own) | V (own section) | V | – | V (limited) | V (limited) |
| Fee profile edit | ✓ | – | ✓ | ✓ (at admission) | – | – | – | – | – | – |
| Attendance mark | ✓ | ✓ | – | – | ✓ (assigned) | ✓ | – | – | – | – |
| Edit locked attendance | ✓ | – | – | – | – | – | – | – | – | – |
| Fees collect | ✓ | – | ✓ | optional | – | – | – | – | – | – |
| Fees reverse | ✓ | – | request | – | – | – | – | – | – | – |
| Salaries view | ✓ | – | ✓ | – | – | – | – | ✓ | – | – |
| Payroll finalize/pay | ✓ | – | ✓ pay | – | – | – | – | ✓ generate | – | – |
| Marks entry | ✓ | ✓ | – | – | own subjects | own subjects | all | – | – | – |
| Publish results | ✓ | ✓ | – | – | – | – | ✓ | – | – | – |
| Question papers | ✓ | ✓ | – | – | VCE own | VCE own | VCED | – | – | – |
| Users & roles | ✓ | – | – | – | – | – | – | – | – | – |
| Reports | ✓ | ✓ | finance | students | own | own | exams | HR | library | – |

The Owner can change any of these per role or per user.

## 6. Scope rules (row-level)

| Who | Rule enforced in queries/policies |
|---|---|
| Everyone in tenant | `institution_id = user.institution_id` (global scope). |
| Branch-restricted users | `branch_id IN (user's branch ids)` + active branch filter. |
| Teacher | Attendance/marks/homework only for sections & subjects where they are class teacher (`sections.class_teacher_id`) or subject teacher (`class_subjects.teacher_id`, `timetable_entries`). |
| Parent | Only students in `guardian_student` for their guardian record; every portal query joins through it. Child id in URL is validated against that list. |
| Student | Only `student_id = user.student_id`. |
| Medical notes, salaries, bank details | Hidden from API responses unless the specific permission is held (API Resources filter fields). |

## 7. Enforcement points

1. **Route middleware**: `auth`, `tenant`, `subscription`, `module:{key}`, `permission:{name}`.
2. **Policies** (`StudentPolicy@update` etc.): permission + tenant + scope checks; used by controllers via `authorize()`.
3. **Form Requests**: tenant-aware `exists` rules on every foreign id.
4. **API Resources**: field-level filtering for sensitive data.
5. **Services**: sensitive actions (reversal, locked attendance edit, result publish) re-check permission and write audit entries.
6. **Frontend**: `can('fees.collect')` hides/disables UI. Convenience only.

## 8. Authentication flows

| Flow | Details |
|---|---|
| Login | `/login`: email + password (staff, admins, Super Admin). `/app/{slug}/login`: username/phone + password for students, parents, staff without email. Throttle: 5 attempts/min per email+IP, progressive lockout; generic error messages. |
| Role-based redirect | Super Admin → `/admin`; tenant staff → `/app/{slug}/dashboard`; student/parent → `/app/{slug}/portal`. |
| Account status | Inactive/locked users rejected at login and on every request (middleware), sessions invalidated on deactivation. |
| Institution status | Suspended/locked tenants → billing page only. |
| Forgot / reset | Email link (60 min, single use). For users without email, Admin resets and sets `must_change_password`. |
| Email verification | Toggle in platform settings; required for institution admins by default. |
| First login | Welcome link sets password (no plain passwords emailed). |
| Sessions | Database driver, rotate ID on login, 120-min idle timeout (configurable), "log out other devices", remember-me optional. |
| Impersonation | Super Admin only; banner; audited start/stop; cannot change the impersonated user's password. |
| 2FA | TOTP optional for all; recommended for Super Admin and Owners. |
