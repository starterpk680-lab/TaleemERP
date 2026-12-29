# TaleemERP — Database Schema

> Phase 0 planning document · Engine: **MariaDB** (Hostinger, confirmed; 3,072 MB cap per database) · InnoDB · `utf8mb4_unicode_ci`

## 1. Conventions

| Rule | Detail |
|---|---|
| Table names | `snake_case`, plural (`students`, `fee_invoices`). Pivots: singular alphabetical (`branch_user`). |
| Primary key | `id BIGINT UNSIGNED AUTO_INCREMENT`. Public-facing references use a `uuid CHAR(26)` (ULID) where ids would leak counts (applications, payments, files). |
| Tenant key | `institution_id BIGINT UNSIGNED NOT NULL` + FK → `institutions.id` on **every tenant table**. Every index on a tenant table starts with `institution_id`. |
| Branch key | `branch_id BIGINT UNSIGNED NULL` on branch-level tables. |
| Money | `DECIMAL(12,2)` in PKR. Never FLOAT. |
| Dates | `DATE` for business dates, `TIMESTAMP` for events. App timezone `Asia/Karachi`; stored in UTC. |
| Audit columns | `created_by`, `updated_by` (FK users, nullable), `created_at`, `updated_at`. |
| Soft delete | `deleted_at` on master data (students, employees, classes, subjects, books…). **Never** on financial ledgers — those use reversal rows. |
| Status | `VARCHAR(20)` with PHP enums (portable, easy to extend). |
| Phones | Stored normalised E.164 `+923XXXXXXXXX` (`VARCHAR(16)`). |
| JSON | Only for genuinely flexible data (settings, options, CMS blocks). |
| Backups (new tables) | Nothing to register. The nightly full backup takes every table. A school's backup (on closing/deleting a school) takes every table with `institution_id`, plus tables linked to those by a foreign key. A **site-wide** table goes into `SchoolArchiver::PLATFORM`. `SchoolDeletionTest::test_every_table_is_in_school_backups_or_listed_as_site_wide` fails in CI for a table that is neither. |
| Backups (new columns) | Older school backups still restore: removed tables/columns are skipped, new columns get their default, and a new required column without a default gets an empty value (`restored-<id>` if it must be unique). Prefer a default or `nullable()` for new columns. |

Legend: **PK** primary key · **FK** foreign key · **UQ** unique · **IX** index · *(T)* tenant table (has `institution_id`) · *(B)* also has `branch_id`.

---

## 2. Platform (SaaS) tables — not tenant-scoped

### `plans`
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| name, slug | VARCHAR | slug UQ |
| description | TEXT | |
| features | JSON | marketing bullet list |
| max_students, max_staff, max_branches | INT NULL | NULL = unlimited |
| storage_mb | INT NULL | |
| duration_days | INT | default subscription length (e.g. 30, 365) |
| trial_days | INT | default 7 |
| is_public | BOOL | show on pricing page |
| status | active / inactive | |
| sort_order | INT | |

### `plan_modules`
`plan_id` FK, `module_key` VARCHAR(40) (e.g. `fees`, `exams`, `payroll`, `library`) — **UQ(plan_id, module_key)**.

### `modules` (registry, seeded)
`key` PK-like UQ, `name`, `description`, `is_core` (core modules can't be disabled: students, academics, attendance).

### `institution_applications`
| Column | Type | Notes |
|---|---|---|
| id, uuid | PK, UQ | |
| institution_name | VARCHAR(150) | |
| institution_type | school / academy / coaching / tuition / institute | |
| desired_slug | VARCHAR(60) | checked for availability |
| contact_person, designation | VARCHAR | |
| phone | VARCHAR(16) | **required**, normalised (03… / +923… / 923… / 0092… accepted) |
| phone_raw | VARCHAR(30) | exactly as typed |
| whatsapp_phone | VARCHAR(16) NULL | |
| email | VARCHAR(150) | |
| city, address | VARCHAR/TEXT | |
| student_count_estimate, staff_count_estimate, branch_count | INT | |
| requested_plan_id | FK plans NULL | |
| message | TEXT NULL | |
| status | pending / approved / rejected | IX |
| reviewed_by, reviewed_at, review_notes, rejection_reason | | |
| institution_id | FK NULL | set on approval |
| ip_address, user_agent | | spam tracking |

### `institutions`
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| slug | VARCHAR(60) UQ | URL `/app/{slug}` |
| db_connection | VARCHAR(30) default `mysql` | reserved for future sharding when the 3 GB cap is approached (see HOSTINGER_DEPLOYMENT_PLAN §8) |
| name, type, email, phone, city, address | | |
| logo_path | VARCHAR NULL | institution's own logo |
| settings | JSON | small prefs (see `institution_settings` for structured) |
| status | active / suspended / closed | |
| suspended_reason, suspended_at | | |
| application_id | FK | |
| owner_user_id | FK users NULL | |
| created_at… | | |

### `subscriptions`
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| institution_id | FK | IX |
| plan_id | FK | |
| type | trial / paid / manual_extension | |
| starts_at, ends_at | TIMESTAMP | |
| grace_days | TINYINT | default 3 (copied at creation) |
| status_cache | trial / active / expiring / grace / locked / suspended | updated hourly; real state computed |
| limits_snapshot | JSON | plan limits at time of purchase |
| created_by | FK | |

One institution has many subscription rows (history). Current = latest row whose `starts_at ≤ now`. An extension creates a new row starting at the previous `ends_at` (or now if already expired).

### `subscription_payments`
| Column | Type | Notes |
|---|---|---|
| id, uuid | | |
| institution_id | FK | |
| plan_id | FK | requested plan |
| period_months / duration_days | INT | |
| amount | DECIMAL(12,2) | |
| method | jazzcash / easypaisa / bank_transfer / cash / other | |
| transaction_ref, payer_name, payer_phone, paid_on | | |
| receipt_file_id | FK files | uploaded screenshot |
| status | submitted / approved / rejected | |
| verified_by, verified_at, verification_notes | | |
| subscription_id | FK NULL | created on approval |

Append-only; status changes recorded in `audit_logs`.

### `quotation_requests`
`id, uuid, plan_id (FK), institution_name, contact_person, phone, phone_raw, email, city, students_estimate, branches, message, status (new/contacted/pending/accepted/rejected), quoted_amount DECIMAL NULL (private), internal_notes TEXT, assigned_to, contacted_at, ip_address`.

### `platform_settings`
`key VARCHAR UQ, value JSON` — payment account details shown to tenants (JazzCash number, bank IBAN), SMTP sender, grace days default, trial days default, etc.

### `appearance_settings`
Single active row + history: `id, version INT, tokens JSON, is_active BOOL, created_by, created_at`. Tokens: font families (global, body, heading, dashboard), sizes (base, h1–h6 scale, small, table, button), weights, line-height, letter-spacing, colours (primary, secondary, accent, background, foreground, sidebar, header, border, success, warning, danger, info) for light and dark, radius, button/card/input style variants, default theme. Saving creates a new version (allows rollback).

### `branding_assets`
`key (main_logo/dark_logo/light_logo/favicon/og_image), file_id, version_hash`. The hash is appended to URLs (`?v=`) for cache busting.

### CMS tables
| Table | Key columns |
|---|---|
| `cms_pages` | slug UQ, title, meta_title, meta_description, og_image_id, status, published_at |
| `cms_sections` | page_id FK, type (hero, stats, features, problems, how_it_works, plans, testimonials, faq, cta, contact, rich_text, image_text), content JSON, sort_order, is_visible |
| `cms_testimonials` | name, role, institution, quote, photo_file_id, rating, is_visible, sort_order |
| `cms_faqs` | question, answer, category, sort_order, is_visible |
| `cms_menu_items` | location (header/footer), label, url, sort_order |
| `contact_messages` | name, email, phone, subject, message, status, handled_by |

---

## 3. Identity & access

### `users`
| Column | Type | Notes |
|---|---|---|
| id | PK | |
| institution_id | FK NULL | NULL only for platform staff (Super Admin) |
| user_type | super_admin / staff / teacher / student / parent | coarse type; fine-grained via roles |
| name | VARCHAR | |
| email | VARCHAR NULL | UQ(email) globally when not NULL |
| username | VARCHAR NULL | UQ(institution_id, username) — for students/parents without email |
| phone | VARCHAR(16) NULL | IX(institution_id, phone) |
| password | VARCHAR | bcrypt/argon2id |
| status | active / inactive / locked | |
| email_verified_at, last_login_at, last_login_ip | | |
| must_change_password | BOOL | for generated credentials |
| two_factor_secret / recovery_codes | NULL | optional (Super Admin recommended) |
| employee_id / student_id / guardian_id | FK NULL | link to domain profile |
| remember_token, timestamps, deleted_at | | |

### Access-control tables (built-in RBAC, implemented in Phase 1)
- `permissions` (global catalogue, seeded from module `permissions.php` files): `name` e.g. `students.view`.
- `roles`: `institution_id` NULL for platform roles, set for tenant roles; `key`, `name`, `is_system`, `description`. UQ(institution_id, key).
- `permission_role`, `role_user`, `permission_user` (`granted` = true adds, false removes: **custom per-user permissions**).

### `branch_user` *(T)*
`user_id, branch_id` UQ — which branches a sub-user may access. Owner/Admin implicitly all.

### Auth support
`password_reset_tokens`, `sessions` (database driver — lets admin see & revoke sessions), `login_attempts` (email/ip/time, for throttle & audit), `personal_access_tokens` (only if mobile API added later).

---

## 4. Institution setup *(T)*

| Table | Columns |
|---|---|
| `branches` | institution_id, name, code, address, phone, is_main, status. UQ(institution_id, code). **Created only by Super Admin.** |
| `institution_settings` | institution_id UQ, working_days JSON (Mon–Sat), school_start, school_end, currency (PKR), date_format, receipt_prefix, receipt_footer, invoice_prefix, fee_due_day, late_fee_type (fixed/per_day), late_fee_amount, attendance_lock_mode, absent_sms_enabled, sms_provider_id, default_grading_scale_id |
| `sequences` | institution_id, key (receipt, invoice, admission, employee, certificate), prefix, next_value, reset_policy (never/yearly). UQ(institution_id, key). Incremented with `SELECT … FOR UPDATE` inside the transaction. |

---

## 5. Academics *(T)*

| Table | Columns & constraints |
|---|---|
| `academic_sessions` | name ("2026–27"), starts_on, ends_on, is_current. Only one current per institution (enforced in service + partial check). |
| `classes` *(B)* | name ("Class 5", "Matric"), numeric_level (for promotion order), sort_order, status. UQ(institution_id, branch_id, name). |
| `sections` | class_id FK, name ("A"), capacity, class_teacher_id (FK employees NULL). UQ(class_id, name). |
| `subjects` | name, code, type (theory/practical), UQ(institution_id, code). |
| `class_subjects` | session_id, class_id, subject_id, teacher_id (subject teacher), total_marks_default. UQ(session_id, class_id, subject_id). |
| `periods` *(B)* | name, starts_at, ends_at, sort_order, is_break. |
| `timetable_entries` | session_id, section_id, day_of_week (1–7), period_id, subject_id, teacher_id, room. UQ(section_id, day_of_week, period_id); IX(teacher_id, day_of_week, period_id) to detect teacher clashes. |

---

## 6. Students *(T)*

### `students` *(B)*
| Column | Notes |
|---|---|
| admission_no | UQ(institution_id, admission_no), from `sequences` or manual |
| name | required |
| photo_file_id | optional |
| father_name, mother_name | nullable individually; validation: father_name required unless `guardian_id` set; mother_name likewise |
| guardian_id | FK guardians NULL |
| date_of_birth, gender | |
| b_form_no | VARCHAR(15) NULL, IX |
| phone, parent_phone, email | phones normalised |
| address, city | |
| previous_school | |
| admission_date | |
| emergency_contact_name, emergency_contact_phone | |
| medical_notes | TEXT (visible only with `students.medical.view`) |
| status | active / inactive / withdrawn / transferred / graduated |
| user_id | FK users NULL (portal login) |
| deleted_at | |

### `student_enrollments` (academic history; one row per session)
`student_id, session_id, class_id, section_id, roll_no, status (active/promoted/repeated/left), enrolled_on, left_on, assigned_teacher_id`.
- UQ(student_id, session_id).
- UQ(session_id, section_id, roll_no).
- **Roll number auto-generation**: next integer within (session, section) under a row lock; editable by admins.

### `guardians`
`name, relation, cnic, phone, alt_phone, email, occupation, address, user_id (parent portal)`. IX(institution_id, phone).

### `guardian_student`
`guardian_id, student_id, relation, is_primary`. UQ(guardian_id, student_id). Drives parent portal access.

### `student_documents`
`student_id, title, type (b_form, previous_result, photo, other), file_id`.

### `student_status_history`
`student_id, from_status, to_status, reason, effective_on, changed_by` (withdrawals, transfers).

### `student_transfers`
`student_id, type (branch / out), from_branch_id, to_branch_id, to_school_name, date, certificate_id`.

---

## 7. Fees & accounts *(T)*

### Structure
| Table | Columns |
|---|---|
| `fee_heads` | name (Tuition, Admission, Exam, Lab, Transport-free misc…), code, frequency (monthly / one_time / per_exam / ad_hoc), is_refundable, sort_order. UQ(institution_id, code). |
| `class_fee_defaults` | session_id, class_id, fee_head_id, amount. UQ(session_id, class_id, fee_head_id). **Defaults only.** |
| `student_fee_profiles` | student_id, fee_head_id, amount, discount_type (none/percent/fixed), discount_value, scholarship_id NULL, is_active, effective_from. UQ(student_id, fee_head_id). **Overrides defaults.** |
| `student_fee_history` | student_id, fee_head_id, old_amount, new_amount, old_discount, new_discount, effective_from, reason (required), changed_by, created_at. Append-only. |
| `scholarships` | name, type (percent/fixed), value, description. |

**Effective amount rule**: `student_fee_profiles.amount` if an active row exists, else `class_fee_defaults.amount` for the student's class/session, then minus discount/scholarship.

### Invoicing
`fee_invoices`
| Column | Notes |
|---|---|
| invoice_no | UQ(institution_id, invoice_no) via sequence |
| student_id, session_id, class_id, branch_id | snapshot of class at generation time |
| period | `CHAR(7)` "2026-12" for monthly; NULL for one-off |
| type | monthly / admission / exam / adhoc |
| issue_date, due_date | |
| gross_amount, discount_amount, late_fee_amount, net_amount, paid_amount, balance | balance maintained by service |
| status | unpaid / partial / paid / cancelled |
| generation_batch_id | FK |
| cancelled_by, cancelled_at, cancel_reason | no deletes |

- **UQ(institution_id, student_id, type, period)** where type = monthly → prevents duplicate monthly generation at the database level.
- IX(institution_id, status, due_date) for defaulter lists.

`fee_invoice_items`: invoice_id, fee_head_id, description, amount, discount, net.

`fee_generation_batches`: period, scope (all / class / section / student), class_id, requested_by, total_invoices, skipped_existing, status, started_at, finished_at.

`fee_installment_plans`: invoice_id, installment_no, due_date, amount, status.

### Collection
`fee_payments`
| Column | Notes |
|---|---|
| receipt_no | UQ(institution_id, receipt_no) via sequence |
| student_id, branch_id | |
| amount | total received |
| method | cash / bank / jazzcash / easypaisa / cheque / other |
| reference | bank/transaction ref |
| paid_on | DATE |
| received_by | FK users |
| remarks | |
| status | posted / reversed |
| reversed_by, reversed_at, reversal_reason, reversal_of_id | reversal is a **new negative row** — originals never edited |

`fee_payment_allocations`: payment_id, invoice_id, amount — supports one payment across several months and partial payments.

`fee_discounts_applied`: invoice_id, type (manual/scholarship/sibling), amount, reason, approved_by.

### Expenses & cashbook
| Table | Columns |
|---|---|
| `expense_categories` | name, parent_id |
| `expenses` *(B)* | category_id, date, amount, description, payee, method, reference, attachment_file_id, status (draft / pending_approval / approved / rejected), approved_by, approved_at |
| `income_entries` *(B)* | non-fee income: category, date, amount, description |
| `cashbook_entries` *(B)* | date, direction (in/out), amount, source_type (fee_payment, expense, salary_payment, income, opening_balance, reversal), source_id, method, balance_after (computed in report, not stored), narration. Written only by listeners; IX(institution_id, date). |

---

## 8. Attendance *(T)*

| Table | Columns & constraints |
|---|---|
| `student_attendance` | session_id, section_id, student_id, date, status (present/absent/late/leave), remarks, marked_by, locked_at, updated_by. **UQ(student_id, date)**; IX(institution_id, section_id, date). |
| `attendance_sheets` | section_id, date, submitted_by, submitted_at, locked (BOOL), edited_by_admin_at. UQ(section_id, date). After submission, sub-users cannot edit; users with `attendance.edit_locked` (Admin) can, and every change is audited. |
| `attendance_corrections` | attendance_id, old_status, new_status, reason, corrected_by, created_at. |
| `staff_attendance` | employee_id, date, status, check_in, check_out, remarks, marked_by. UQ(employee_id, date). |

Previous-absence counts for the marking screen come from one grouped query on `student_attendance` (last 30 days + current consecutive streak) using the `(institution_id, section_id, date)` index.

---

## 9. HR & payroll *(T)*

| Table | Columns |
|---|---|
| `departments`, `designations` | name |
| `employees` *(B)* | employee_no UQ(institution_id, employee_no), name, photo_file_id, father_name, cnic (UQ per institution, nullable), phone, email, address, designation_id, department_id, joining_date, qualification, experience_years, employment_type (permanent/contract/visiting/part_time), basic_salary, bank_name, bank_account_no, bank_iban, emergency_contact_name/phone, status (active/resigned/terminated), leaving_date, user_id, deleted_at |
| `employee_documents` | employee_id, title, type, file_id |
| `employee_salary_history` | employee_id, old_salary, new_salary, effective_from, reason, changed_by. Append-only. |
| `salary_components` | name, type (allowance/deduction), calc (fixed/percent_of_basic), default_value |
| `employee_salary_components` | employee_id, component_id, value |
| `employee_advances` | employee_id, amount, given_on, recovery_per_month, recovered_amount, status |
| `payroll_runs` *(B)* | period CHAR(7), status (draft/finalized/paid), generated_by, finalized_by. **UQ(institution_id, branch_id, period)**. |
| `payslips` | payroll_run_id, employee_id, basic, allowances_total, deductions_total, advance_recovery, bonus, absent_deduction, net_pay, paid_amount, status. UQ(payroll_run_id, employee_id). |
| `payslip_items` | payslip_id, component name, type, amount |
| `salary_payments` | payslip_id, amount, method, reference, paid_on, paid_by, status (posted/reversed), reversal_of_id |
| `leave_types` | name, days_per_year, is_paid |
| `leave_balances` | employee_id, leave_type_id, year, allocated, used. UQ(employee_id, leave_type_id, year) |
| `leave_applications` | employee_id, leave_type_id, from_date, to_date, days, reason, status (pending/approved/rejected/cancelled), approved_by, approved_at, remarks |

---

## 10. Examinations *(T)*

| Table | Columns |
|---|---|
| `grading_scales` | name, is_default |
| `grading_scale_items` | scale_id, min_percent, max_percent, grade ("A+"), grade_point, remark |
| `exams` | session_id, name ("Mid-Term 2026"), type (exam/test/quiz), start_date, end_date, grading_scale_id, status (draft/scheduled/marks_entry/published), published_at, published_by |
| `exam_classes` | exam_id, class_id |
| `exam_subjects` | exam_id, class_id, subject_id, exam_date, start_time, end_time, total_marks, passing_marks, room. UQ(exam_id, class_id, subject_id) |
| `exam_marks` | exam_subject_id, student_id, obtained_marks DECIMAL(6,2) NULL, is_absent, remarks, entered_by, locked. UQ(exam_subject_id, student_id) |
| `exam_results` | exam_id, student_id, class_id, section_id, total_marks, obtained_marks, percentage, grade, position_in_section, position_in_class, result (pass/fail), teacher_remarks, principal_remarks, attendance_present, attendance_total. UQ(exam_id, student_id). Recomputed by `ResultCalculator` (ties share position: 1,1,3). |

### Question papers
| Table | Columns |
|---|---|
| `question_papers` | title, exam_id NULL, class_id, subject_id, session_id, total_marks, duration_minutes, paper_date, instructions_en, instructions_ur, header JSON (show logo, institution name, fields like Name/Roll No lines), layout JSON (font size, columns for MCQs, paper size A4/Legal), status (draft/final), version, duplicated_from_id, created_by |
| `qp_sections` | paper_id, title_en, title_ur, instructions_en, instructions_ur, section_type (mcq/short/long/fill/true_false/matching/custom), marks_per_question, attempt_count ("attempt any 5 of 8"), sort_order |
| `qp_questions` | section_id, text_en (sanitised rich HTML), text_ur NULL (RTL rich HTML), marks, options JSON (`[{en, ur}]` for MCQ), answer_key (teacher only), image_file_id, sort_order |
| `question_bank` (optional, Phase 9+) | subject_id, class_id, chapter, type, text_en, text_ur, options, marks, difficulty — reusable questions |

---

## 11. Communication *(T)*

| Table | Columns |
|---|---|
| `message_templates` | key (fee_reminder, absent_alert, result_published, custom), channel (sms/whatsapp/email), language (en/ur), body with placeholders `{student_name} {parent_name} {month} {fee_amount} {paid_amount} {balance} {due_date} {institution_name}`, is_active. Seeded defaults per institution. |
| `messaging_providers` | institution_id NULL (NULL = platform-provided), driver (http_sms / android_gateway / whatsapp_cloud_future / smtp), name, config (encrypted JSON), is_active |
| `messages` (outbox) | channel, provider_id, recipient_phone/email, recipient_type/id, template_id, body, status (queued/sent/delivered/failed/manual_opened), provider_message_id, error, sent_at, delivered_at, related_type/id (e.g. fee_invoice), created_by. IX(institution_id, status, created_at). |
| `notices` *(B)* | title, body, audience (all/staff/students/parents/class), class_id, section_id, publish_at, expires_at, attachment_file_id, created_by |
| `notice_reads` | notice_id, user_id, read_at |
| `notifications` | Laravel standard (in-app bell) |

---

## 11b. Examinations (Phase 9, as built)

| Table | Key columns |
|---|---|
| `exams` | institution, branch, session, name, type (term/test/monthly/final/reexam), reexam_of (the final exam it belongs to), reexam_max (failed subjects allowed), start/end date, instructions, published_at/by, soft deletes |
| `exam_papers` | exam, class, subject, date, start/end time, total_marks, pass_marks (null = pass %), room · unique (exam, class, subject) |
| `exam_marks` | paper, student, marks (null = not entered), is_absent, remark, entered_by · unique (paper, student) |
| `exam_results` | exam, student, class, section, obtained, total, percentage, grade, result (pass/fail/incomplete), failed_subjects, position_class, position_section, subjects JSON, attendance JSON, remarks, calculated_at · unique (exam, student) |
| `question_papers` | institution, branch, title, class, subject, exam, header JSON, content JSON (sections → questions), total_marks, status (draft/final), created_by/updated_by, soft deletes |

## 11c. Communication & optional modules (Phase 10, as built)

| Table | Key columns |
|---|---|
| `message_providers` | institution, uuid, driver (http/android_gateway/whatsapp_cloud), name, config (encrypted JSON), webhook_token, cost_per_sms, is_active, last_tested_at/result |
| `message_templates` | institution, key (general/fee_reminder/absent_alert/result_published or null), name, body_en, body_ur |
| `message_batches` | institution, branch, title, channel (sms/whatsapp), source (bulk/single/absent_alert/notice/fee_reminder), audience JSON, total, sent, failed, segments, estimated_cost, status |
| `messages` | institution, batch, provider, channel, to (E.164), recipient type/id/name, student_id, body, segments, status (queued/sending/sent/delivered/failed/manual), provider_message_id, error, attempts, sent_at, delivered_at |
| `notices` | institution, branch (null = all), title, body, audience (everyone/staff/students/parents/classes), class_ids JSON, is_pinned, publish_on, expires_on, attachment (files), notified, notified_at |
| `user_notifications` | institution, user, type, title, body, url, read_at, created_at |
| `homework` / `homework_checks` | class, section, subject, title, description, assigned_on, due_on, attachments JSON · check: homework, student, status (done/late/not_done) |
| `library_books` / `library_issues` | accession_no, title, author, isbn, category, rack, copies · issue: book, borrower (student/employee), issued_on, due_on, returned_on, fine |
| `certificate_templates` / `certificates` | type, title, body with placeholders, is_urdu, orientation, border · issued: student, serial_no (unique), rendered title/body, issued_on |
| `inventory_items` / `inventory_movements` | name, category, unit, location, min_stock, stock · movement: type (in/out/adjust), signed quantity, unit_cost, date, party, note |
| `events` | branch (null = all), title, type (event/holiday/meeting/ptm/sports/other), starts_on, ends_on, times, location, audience |

## 12. Optional modules *(T)*

| Module | Tables |
|---|---|
| Homework | `homework` (session, class, section, subject, title, description, attachment, due_date, assigned_by) · `homework_submissions` (homework_id, student_id, status, submitted_at, remarks, marks, checked_by) |
| Library | `book_categories` · `books` (title, author, isbn, category, copies_total, copies_available, shelf) · `book_issues` (book_id, borrower_type student/employee, borrower_id, issued_on, due_on, returned_on, fine_amount, status) |
| Certificates | `certificate_templates` (type: character/leaving/bonafide/custom, body HTML with placeholders, layout) · `certificates` (template_id, student_id, certificate_no via sequence, issued_on, data JSON snapshot, issued_by) |
| Inventory | `inventory_categories` · `inventory_items` (name, unit, min_stock, current_stock) · `inventory_transactions` (item_id, type purchase/issue/return/adjust, qty, unit_cost, date, issued_to, reference) |
| Events | `events` (title, description, type: event/holiday/exam/important, start_date, end_date, audience, color) |

---

## 13. Cross-cutting

> **Two databases.** To protect the 3,072 MB cap, high-volume log tables — `audit_logs`, `activity_feed`, `messages` (outbox), `login_attempts`, `jobs`, `failed_jobs` — live in a second database `taleemerp_logs` (separate Laravel connection, no cross-database foreign keys; ids stored as plain indexed columns). Sessions and cache use files, not the database.

| Table | Columns |
|---|---|
| `files` | uuid, institution_id NULL, disk, path, original_name, mime, size_bytes, sha256, uploaded_by, attached_type/id. Storage quota = SUM(size_bytes) per institution. |
| `audit_logs` | institution_id NULL, user_id, impersonator_id, action (created/updated/deleted/restored/login/approved/reversed/exported…), auditable_type, auditable_id, old_values JSON, new_values JSON, ip, user_agent, created_at. IX(institution_id, auditable_type, auditable_id), IX(institution_id, created_at). Append-only; no update/delete routes. **Stored in the separate `taleemerp_logs` database.** |
| `activity_feed` | lightweight human-readable entries for dashboards ("Ali collected Rs 2,500 from Ahmed") |
| `dashboard_snapshots` | institution_id, key (e.g. `fees.month.2026-12`), value JSON, computed_at. UQ(institution_id, key). |
| `job_progress` | uuid, institution_id, type, total, processed, failed, status, result_file_id, message |
| `imports` | type (students/employees), file_id, status, rows_total, rows_ok, rows_failed, error_report_file_id |
| `jobs`, `failed_jobs`, `cache`, `cache_locks` | Laravel standard |

---

## 14. Key relationships (ER summary)

```
plans 1─* plan_modules
plans 1─* subscriptions *─1 institutions 1─* subscription_payments
institution_applications 1─0..1 institutions
institutions 1─* branches, users, roles(team), every tenant table

academic_sessions 1─* student_enrollments *─1 students
classes 1─* sections 1─* student_enrollments
classes *─* subjects (class_subjects, per session) ─ teacher (employees)
sections 1─* timetable_entries *─1 periods

students *─* guardians (guardian_student) ; guardians 1─0..1 users (parent login)
students 1─* student_fee_profiles *─1 fee_heads
students 1─* fee_invoices 1─* fee_invoice_items
fee_payments 1─* fee_payment_allocations *─1 fee_invoices
fee_payments / expenses / salary_payments ──(listener)──► cashbook_entries

sections 1─* attendance_sheets ; students 1─* student_attendance
employees 1─* staff_attendance, payslips, leave_applications, employee_salary_history
payroll_runs 1─* payslips 1─* salary_payments

exams 1─* exam_subjects 1─* exam_marks *─1 students
exams 1─* exam_results *─1 students
question_papers 1─* qp_sections 1─* qp_questions
```

## 15. Index & performance notes

- Composite indexes always lead with `institution_id` (and `branch_id` where filtered), then the filter/sort column.
- Lists use keyset or offset pagination capped at 100 rows/page.
- Full-text style search on students/employees: indexed `name`, `admission_no`, `phone`, `b_form_no`; `LIKE 'term%'` prefix search; optional FULLTEXT index on name (MariaDB InnoDB supports it).
- Heavy aggregates (monthly collection, attendance %) are cached in `dashboard_snapshots`.

## 16. Migrations & seeders

- One migration per table, ordered by dependency; every migration reversible.
- Seeders: `ModulesSeeder`, `PermissionsSeeder` (from module registries), `SystemRolesSeeder` (role templates), `PlansSeeder` (sample plans, editable), `AppearanceDefaultsSeeder`, `CmsDefaultsSeeder` (starter marketing content), `SuperAdminSeeder` (reads credentials from `.env` only, never hardcoded).
- `DemoInstitutionSeeder` — **local/staging only**, guarded by `app()->environment('local','staging')`.
- New tenant bootstrap (`InstitutionProvisioner`): default roles, grading scale, fee heads, message templates, sequences, settings, main branch.
