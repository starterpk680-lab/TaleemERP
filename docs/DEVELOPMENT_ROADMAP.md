# TaleemERP — Development Roadmap

> Phase 0 planning document · Status: Awaiting approval

## 1. How phases work

Each phase follows the same loop and then **stops**:

1. Build the phase's features (backend + frontend + migrations + permissions + tests).
2. Run automated tests (unit, feature, tenant-isolation) and manual checks on desktop and mobile widths.
3. Fix everything found; code review pass.
4. Update `docs/` (these files + changelog).
5. Commit with meaningful messages and push to GitHub (only report "pushed" if the push succeeds).
6. Deploy to staging on Hostinger (from Phase 1 onward) and smoke-test.
7. Deliver the completion report (format in the master instruction §30).
8. **Wait for "GO PHASE N".**

A phase may include small fixes to earlier phases when a dependency is discovered; these are listed in the report.

## 2. Phase overview

| # | Phase | Main outcome | Depends on |
|---|---|---|---|
| 0 | Planning | These 10 documents | — |
| 1 | Foundation | Clean repo, Laravel + React scaffold, design-token UI kit, auth, tenancy core, RBAC core, audit, CI/CD to Hostinger | 0 + repo access + Hostinger answers |
| 2 | SaaS Platform Core | Registration applications, Super Admin dashboard, institutions, plans, subscriptions lifecycle, payments, quotations | 1 |
| 3 | Public Website, CMS, Appearance & Branding | All 14 public pages CMS-driven, Appearance & Typography with live preview, logos/favicon | 1, 2 (plans & quote form) |
| 4 | Institution Setup, Academics & Users | Tenant dashboard shell, settings, branches, sessions, classes, sections, subjects, timetable, sub-users & custom permissions | 2 |
| 5 | Student Management | Admissions, profiles, guardians, documents, import/export, ID cards, promotion/transfer/withdrawal, individual fee profile & history | 4 |
| 6 | Attendance | Mobile-first student attendance with locking, staff attendance, reports & printable sheets | 5 (students), 8-lite (employees table created in 4) |
| 7 | Fees & Accounts | Fee heads/defaults, monthly/bulk generation, collection, receipts, installments, late fees, expenses, cashbook, financial reports, fee messaging | 5 |
| 8 | HR & Payroll | Employees (full), salary history, payroll, payslips, advances, leave | 4 |
| 9 | Examinations & Question Papers | Exams, schedules, marks entry, grading, positions, results, report cards, question paper editor with Urdu + PDF | 5, 6 (attendance summary) |
| 10 | Communication & Optional Modules | SMS providers, Android gateway, notices, homework, library, certificates, inventory, events | 5, 7 |
| 11 | Portals & Role Dashboards | Teacher dashboard, student portal, parent portal, role-specific dashboards | 6, 7, 9, 10 |
| 12 | Reports, Hardening & Launch | Central reports hub, exports everywhere, performance tuning, security review, full QA, production launch | all |

## 3. Phase details

### Phase 1 — Foundation
**Repository**
- Tag old code `legacy-final`, push branch `legacy/main-backup`; work on `rebuild/v1`, merge to `main` at phase end (see `HOSTINGER_DEPLOYMENT_PLAN.md §6`).
- Laravel 13 skeleton, modular folder layout, `.env.example`, `.editorconfig`, Pint (PHP style), ESLint + Prettier, TypeScript strict.

**Core**
- Tenancy core: `institutions` table, `TenantContext`, `BelongsToTenant` scope, `ResolveTenant` middleware, tenant-aware validation rules, isolation test harness.
- Identity: users, login (email or username+institution), logout, forgot/reset password, email verification (configurable), throttling, account status checks, role-based redirect, session table.
- RBAC: built-in tenant-scoped roles & permissions (grant/deny overrides), module permission registry, `permission:` & `module:` middleware, `auth.can` shared prop.
- Audit log (Auditable trait), file service (secure upload), phone normaliser, sequence generator.

**UI kit (design-token driven)**
- `tokens.css` defaults + server-side token injection; light/dark mode.
- Components: Button, Input, Textarea, Select/Combobox, DatePicker, Checkbox, Switch, Radio, Dialog/Modal, Sheet (mobile drawer), Dropdown menu, Popover, Tooltip, Tabs, Badge, Card, StatCard, DataTable (desktop table ↔ mobile cards), EmptyState, Skeleton, Pagination, PageHeader, Toast API, Confirm dialog API, FormField with animated validation, ResponsiveBarChart wrapper.
- Layouts: AdminLayout and TenantLayout with collapsible animated sidebar, header, branch switcher placeholder, mobile navigation.

**DevOps**
- GitHub Actions: lint + tests on push; build assets; deploy to Hostinger staging over SSH.
- Health page `/up`; error pages (404/419/423/500) styled.

**Exit criteria**: Super Admin can log in at `/admin`; a seeded test institution admin can log in at `/app/{slug}`; cross-tenant access tests pass; UI kit page renders on 360 px and 1440 px; staging deploy works.

### Phase 2 — SaaS Platform Core
- Public registration application form (phone required; 03…/+923… normalised), slug availability check, honeypot + rate limit.
- Super Admin dashboard: KPIs (institutions by state, pending applications, users, students, quotations, payments), Recharts (signups over time, subscriptions by plan/state), recent activity.
- Applications: list/filter, **full detail view** with click-to-call `tel:` and WhatsApp link, approve (provisions institution + admin user + 7-day trial + welcome email with set-password link) / reject with reason.
- Institutions: list/search/filter, detail (usage vs limits, users, payment history, subscription timeline), edit, suspend/reactivate, extend subscription, change plan, impersonate (audited).
- Plans CRUD with limits and module toggles (no public prices).
- Subscription engine: state calculation, `SubscriptionGate` read-only mode, expiring countdown banner (animated, red, from 7 days), grace red alert, locked screen, hourly sync, expiry emails.
- Tenant Billing page: plan, status, payment instructions (from platform settings), submit payment (method, ref, receipt upload), history.
- Payment verification queue (approve → extends subscription; reject with notes).
- Quotation requests management (status, notes, private quoted amount).
- Platform settings (payment accounts, defaults, SMTP test).

### Phase 3 — Public Website, CMS, Appearance & Branding
- 14 public pages in Blade, all sections from `cms_*` tables; SEO meta, OpenGraph, sitemap.xml, robots.txt.
- Homepage sections per spec, including dashboard previews (screenshots/illustrations), plan cards with **Request for Quote** (modal form, plan pre-selected), testimonials, FAQ, contact form.
- CMS editor in Super Admin: pages, sections (reorder, toggle, edit content/images/buttons), testimonials, FAQs, menus, contact messages inbox.
- **Appearance & Design Settings**: all typography & colour controls, style variants, light/dark/default theme, **live preview pane** (sandboxed preview of public page + dashboard components), Preview / Save / Reset to defaults, version history & rollback.
- Branding: main/dark/light logo, favicon uploads with versioned URLs; institution-level logo override.

### Phase 4 — Institution Setup, Academics & Users
- Tenant dashboard shell with widgets that light up as modules ship.
- Settings: profile, logo, contact, working days, timings, receipt settings, notification preferences (SMS toggle), grading defaults.
- Branches: Super Admin creates (plan limit); tenant admin edits details and **switches** active branch.
- Academic sessions, classes, sections, subjects, class-subject-teacher mapping, periods, timetable builder with clash detection; printable timetable.
- Basic `employees` record (name, phone, designation) so teachers can be assigned (full HR in Phase 8).
- Users & roles: create sub-users, assign roles, **per-user custom permission grid** (view/create/edit/delete per module), branch access, reset password, deactivate.

### Phase 5 — Student Management
- Admission form (all fields; father/mother → guardian fallback rule; auto roll number per class/section; auto admission number).
- Individual fee profile at admission (pre-filled from class defaults, editable).
- Student list (search, filters, server pagination, mobile cards), full profile with tabs (info, academics, fees, attendance, documents, history).
- Edit, documents upload, photo crop/compress, inactive/withdraw/transfer with history, promotion wizard (bulk by class, with repeaters), student ID card PDF (single & bulk), import (CSV/XLSX template, validation report), export.
- Fee change dialog with reason → `student_fee_history`.
- Guardian linking; optional generation of student/parent portal logins.
- Plan limit enforcement (max students).

### Phase 6 — Attendance
- Mobile-first marking: choose class/section/date → list with big tap targets (P/A/L/Lv), "mark all present", previous-days absence count and streak badge per student, save → sheet locked for sub-users; admin edit with reason (audited).
- View previous days' attendance during marking.
- Staff attendance (daily grid, check-in/out optional).
- Reports: daily summary, monthly register (printable A4 landscape), student-wise %, section-wise %, staff monthly summary; exports.
- Optional absent SMS hook (activated in Phase 10).

### Phase 7 — Fees & Accounts
- Fee heads, class defaults per session, scholarships.
- Generation: monthly bulk (all/class/section), individual, one-off (exam/admission); duplicate protection; progress bar via queued batch.
- Collection screen: search student → open invoices → allocate payment (partial, multi-month), discount with reason, method/ref, receipt print/download/reprint (mPDF, A5/thermal-friendly layout option).
- Reversal workflow (no edits/deletes of payments).
- Installments, late fee rule (daily job), due-date reminders.
- **Fee message button** on each student fee record: renders template → "Send SMS" (if provider configured) or "Open WhatsApp" (`wa.me` prefilled) or "Copy".
- Expenses with categories, attachments, optional approval; other income.
- Cashbook; reports: daily/monthly/annual collection, pending fees, defaulters, expense, income, financial summary.

### Phase 8 — HR & Payroll
- Full employee registration, documents, salary history with reason.
- Salary components, advances with recovery schedule.
- Monthly payroll run (draft → finalize → pay), absent deductions from staff attendance (configurable), bonuses, payslip PDF, salary payment recording (cashbook), payroll reports.
- Leave types, balances, application & approval workflow, leave history.

### Phase 9 — Examinations & Question Papers
- Urdu PDF spike (first task).
- Exams & tests, class/subject schedules, date sheet print.
- Marks entry grid (keyboard-friendly, mobile-friendly, autosave, absent flag, validation against total).
- Grading scales, result calculation (total, %, grade, pass/fail, positions with ties), publish/unpublish.
- Report cards (single/bulk PDF) with attendance summary and remarks; result history per student.
- Question paper editor: header with logo & exam info, instructions, sections, MCQ/short/long/etc., marks, images, drag-to-reorder, rich text, **optional Urdu text per question/option (RTL, Nastaliq)**, live A4 preview, save draft, duplicate, edit, print, PDF download.

### Phase 10 — Communication & Optional Modules
- Messaging providers: generic HTTP SMS driver (configurable endpoint/params for Pakistani gateways), **self-hosted Android SMS gateway** driver (secure token API), delivery status webhooks where supported; WhatsApp remains click-to-send (official API driver interface prepared, not activated).
- Templates manager (English/Urdu), bulk messaging to class/defaulters with preview & cost estimate, outbox with statuses.
- Notices & announcements (institution/class/parents/students), in-app notifications.
- Homework, Library, Certificates (templates + PDF), Inventory, Events calendar (with exam calendar feed).

### Phase 11 — Portals & Role Dashboards
- Teacher dashboard: today's timetable, attendance to mark, marks pending, homework.
- Accountant/Principal/Receptionist dashboard variants driven by permissions.
- Student portal: profile, timetable, attendance, results, report card download, homework, fee status, announcements.
- Parent portal: child switcher (only linked children), attendance, fees & receipts download, results, homework, notices.
- Mobile-first portal design.

### Phase 12 — Reports, Hardening & Launch
- Reports hub: every report with graph/table toggle, search, filters, date range, sorting, pagination, PDF/Excel/CSV/print.
- Performance pass: query review (N+1), index audit, bundle analysis, image optimisation, caching review, Lighthouse on public pages.
- Security pass: OWASP checklist, dependency audit, permission matrix test, tenant isolation full suite, penetration-style manual tests.
- Backup/restore drill; production deploy; monitoring; owner handover guide (admin manual).

## 4. Risk register

| Risk | Impact | Mitigation |
|---|---|---|
| Repo access not granted | Blocks Phase 1 push | Owner links GitHub before Phase 1 |
| Hostinger PHP < 8.3 | Laravel 13 unusable | Use Laravel 12 (supported on Hostinger auto-installer) |
| No SSH / Composer on plan | Harder deploys | Deploy fully built artefact (vendor included) via GitHub Actions FTP/SFTP |
| Cron limited to > 1 min | Slower queues | Make jobs tolerant; run critical actions synchronously |
| Urdu Nastaliq in PDF | Poor paper output | Browser-print path for papers; spike in Phase 9 |
| Scope size | Long timeline | Strict phase gates; optional modules kept lean |
| SMS costs / provider APIs | Messaging delays | Provider-agnostic driver; core works without SMS |
