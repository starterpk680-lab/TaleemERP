# Database Architecture & Entity Plan

> **Isolation Strategy:** Shared Database, Shared Schema with strict `institution_id` (and `branch_id` where applicable) foreign keys and composite indexes.  
> **Financial Precision:** `DECIMAL(12, 2)` for all monetary amounts; default currency `PKR`.

---

## 1. Platform, Branding & SaaS Billing
- `platform_branding`: `id`, `platform_name`, `tagline`, `logo_path`, `logo_version` (cache-buster), `favicon_path`, `updated_at`
- `platform_settings`: `id`, `key`, `value`, `group` (payment instructions for JazzCash/Easypaisa/Bank, trial_days=7, grace_days=3, smtp_config)
- `cms_pages` & `cms_sections`: Dynamic public website content, stats, testimonials, FAQs
- `subscription_plans`: `id`, `name`, `slug`, `price_monthly_pkr`, `price_yearly_pkr`, `max_students`, `max_staff`, `max_branches`, `features_json`, `is_active`
- `institution_applications`: `id`, `institution_name`, `slug`, `type`, `owner_name`, `email`, `phone`, `city`, `status` (`pending`, `approved`, `rejected`), `reviewed_by`, `reviewed_at`, `rejection_reason`
- `institutions`: `id`, `name`, `slug` (unique, used in `/app/<slug>`), `type` (`school`, `academy`, `coaching`, `tuition`, `institute`), `logo_path`, `currency` (default `PKR`), `status` (`active`, `suspended`), `created_at`
- `subscriptions`: `id`, `institution_id`, `plan_id`, `billing_cycle` (`monthly`, `yearly`), `status` (`trial`, `active`, `grace_period`, `read_only`, `suspended`), `trial_starts_at`, `trial_ends_at`, `starts_at`, `ends_at`, `grace_ends_at`
- `subscription_payments`: `id`, `institution_id`, `subscription_id`, `plan_id`, `amount`, `currency`, `payment_method` (`jazzcash`, `easypaisa`, `bank_transfer`), `transaction_ref`, `proof_path`, `status` (`pending`, `approved`, `rejected`), `verified_by`, `verified_at`, `notes`
- `coupons`, `support_tickets`, `platform_announcements`, `database_backups`

## 2. Multi-Branch, Auth & RBAC
- `branches`: `id`, `institution_id`, `name`, `code`, `address`, `phone`, `is_main`, `status`
- `users`: `id`, `institution_id` (nullable for Super Admin), `default_branch_id`, `name`, `email`, `username`, `password_hash`, `role_id`, `is_active`, `email_verified_at`, `two_factor_enabled`
- `roles` & `permissions` & `role_permissions` & `user_permissions`: Supports 10 built-in roles + custom institution roles
- `user_sessions`, `login_history`, `otp_codes`
- `audit_logs`: `id`, `institution_id`, `branch_id`, `user_id`, `action` (`create`, `update`, `approve`, `delete`, `login`), `entity_type`, `entity_id`, `old_values_json`, `new_values_json`, `ip_address`, `created_at`

## 3. Configurable Custom Fields
- `custom_field_definitions`: `id`, `institution_id`, `entity_type` (`student`, `employee`), `step_name`, `field_key`, `label`, `field_type` (`text`, `number`, `date`, `select`, `file`), `options_json`, `is_required`, `is_enabled`, `sort_order`
- `custom_field_values`: `id`, `institution_id`, `definition_id`, `entity_id`, `value`

## 4. Academics (Dual School & Academy)
- `academic_sessions`: `id`, `institution_id`, `branch_id`, `name`, `start_date`, `end_date`, `is_current`
- `classes` & `sections`: School hierarchy (`institution_id`, `branch_id`)
- `courses` & `batches`: Academy hierarchy (`institution_id`, `branch_id`, `shift`)
- `subjects`, `chapters`, `topics`, `teacher_assignments`
- `timetables`, `homework`, `homework_submissions`, `study_materials`

## 5. Students & Parents
- `parents`: `id`, `institution_id`, `user_id`, `father_name`, `father_cnic`, `father_phone`, `mother_name`, `guardian_name`, `address`
- `students`: `id`, `institution_id`, `branch_id`, `user_id`, `admission_no`, `registration_no`, `full_name`, `dob`, `gender`, `b_form`, `photo_path`, `status` (`pending`, `approved`, `rejected`, `enrolled`, `transferred`, `withdrawn`)
- `student_parents`: Links multiple siblings to one parent account
- `student_enrollments`: Session, class/section or course/batch, roll_no, status history
- `student_documents`, `certificates`

## 6. Staff, HR & Payroll (Immutable History)
- `employees`: `id`, `institution_id`, `branch_id`, `user_id`, `employee_code`, `category`, `full_name`, `cnic`, `joining_date`, `lifecycle_status` (`joining`, `probation`, `confirmation`, `resignation`, `termination`, `rejoining`), `employment_type`
- `employee_qualifications`, `employee_documents`
- `salary_components`: Institution-customizable allowances & deductions
- `salary_structures` & `salary_revisions`: Individual agreements with `effective_from`, `effective_to`, `is_current` (never overwrite history)
- `payrolls` & `payroll_items`: Monthly locked snapshots per branch/institution
- `salary_advances` & `employee_loans`

## 7. Fees & Immutable Financial Ledger
- `fee_components`: Institution-customizable fee heads
- `fee_templates`: Class/batch default templates
- `student_fee_agreements`: Individual student fee terms, discounts, scholarships, installment rules, `effective_from`
- `fee_invoices` & `fee_invoice_items`
- `fee_payments`: `id`, `institution_id`, `branch_id`, `invoice_id`, `student_id`, `receipt_no`, `amount`, `method`, `paid_at`, `recorded_by`
- `fee_ledger_entries`: Append-only debit/credit ledger (never deleted or silently edited)
- `fee_refunds` & `installment_plans`

## 8. Attendance, Exams, Question Bank & Operations
- `attendance_records` (student & employee, branch-scoped), `leave_requests`
- `exam_types`, `exams`, `exam_schedules`, `grading_systems`, `exam_marks`
- `questions` (subject, chapter, topic, difficulty, type, language `en`/`ur`, math/image support)
- `question_papers` & `question_paper_items` (versions, answer keys, approval status)
- `library_books`, `book_issues`, `inventory_items`, `stock_transactions`, `transport_vehicles`, `transport_routes`, `notifications`
