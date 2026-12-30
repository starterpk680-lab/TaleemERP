# TaleemERP — Modules & Features

> Phase 0 planning document · Each module lists: purpose · features · key workflows · business rules · dependencies · phase.

Module keys (used in `plan_modules` and the `module:` middleware) are shown in `code`. **Core** modules are always on; others can be toggled per plan.

---

## A. Platform layer (Super Admin)

### A1. Institution Applications & Onboarding — Phase 2
**Workflow**
```
Visitor fills /register ─► application (pending) ─► Super Admin reviews full details
   (calls applicant via tel:/WhatsApp link) ─► Approve ─► InstitutionProvisioner:
   create institution + main branch + settings + default roles + grading scale + fee heads
   + message templates + sequences + admin user ─► start 7-day trial (only now)
   ─► welcome email/SMS with secure set-password link ─► admin configures institution
                                            └─► Reject (reason) ─► email to applicant
```
**Rules**
- Phone is **required**. Accepted inputs: `03001234567`, `0300-1234567`, `+923001234567`, `923001234567`, `00923001234567`, with spaces/dashes. Normalised to `+923001234567`; must match `^\+923\d{9}$`. Raw input also kept. Displayed as `0300-1234567`.
- Desired slug: lowercase, 3–60 chars, `a-z0-9-`, reserved words blocked (`admin`, `api`, `app`, `login`…), unique.
- Trial never starts before approval. Duplicate pending application with the same phone/email shows a warning to Super Admin.

### A2. Institutions — Phase 2
List, search, filter (state, plan, city, type), detail page (profile, usage vs. limits bars, subscription timeline, payments, users, activity), edit, suspend (reason) / reactivate, extend subscription (days or to a date), change plan, impersonate ("View as admin", banner + audit), create branch for the institution (plan limit).

### A3. Plans — Phase 2
CRUD; name, description, features list, limits (students, staff, branches, storage MB), trial days, duration days, modules, visibility, status, order. Public site shows plan cards with **"Contact for Quote"** — never amounts. Deleting a plan in use is blocked (deactivate instead).

### A4. Subscriptions & Lifecycle — Phase 2
States: trial → active → expiring (≤7 days) → grace (3 days, read-only) → locked; suspended (manual). See `SYSTEM_ARCHITECTURE.md §6`.
- **Expiring**: animated red countdown card on tenant dashboard (days : hours : minutes, smooth number transitions) + "Renew now" button.
- **Grace**: persistent red alert bar on every tenant page; write actions disabled with tooltip "Subscription expired — read-only"; server returns 423 if forced.
- **Locked/Suspended**: login lands on Billing page; data untouched.
- Data is never deleted automatically.
- Notifications: email (and SMS when configured) at 7, 3, 1 days before expiry, on expiry, at grace end.

### A5. Subscription Payments — Phase 2
Tenant submits: plan, period, amount, method (JazzCash / Easypaisa / Bank transfer), transaction ID, date, payer, receipt image/PDF. Super Admin: queue, view receipt, approve (creates subscription row extending from current end or now) / reject with notes. All actions audited. Tenant sees history and status.

### A6. Quotation Requests — Phase 2 (form in Phase 3)
Public modal with selected plan preloaded; fields: institution, contact person, phone (normalised), email, city, estimated students, branches, message. Super Admin: list/filter, details, status (new / contacted / pending / accepted / rejected), internal notes, private quoted amount, convert to application.

### A7. CMS — Phase 3
Pages, ordered sections with typed content blocks, images, buttons, SEO meta, testimonials, FAQs, menus, contact inbox. Changes publish instantly (cache cleared per page).

### A8. Appearance, Typography & Branding — Phase 3 (token engine Phase 1)
Controls listed in `UI_UX_GUIDELINES.md §3`. Live preview, Save, Reset to defaults, version rollback. Logo/dark logo/light logo/favicon with cache-busting. Institution admins may set their own logo (shown in their dashboard, receipts, report cards, papers) without changing platform identity.

### A9. Platform Reports — Phase 2 / 12
Institutions by state/plan/city, signups trend, renewals, payment totals by method, trial conversion, users & students totals, quotation funnel. Export PDF/Excel/CSV.

---

## B. Institution layer

### B1. Institution Setup `core` — Phase 4
Profile, logo, address, contacts, academic year, working days, timings, receipt settings (prefix, footer, paper size), fee settings (due day, late fee rule), grading default, attendance settings, notification preferences (SMS on/off; WhatsApp "later"). **Branches**: view/edit details and switch; creation by Super Admin only.

### B2. Users, Roles & Permissions `core` — Phase 4
Create sub-users, assign roles, custom per-user permission grid, branch access, activate/deactivate, reset password, view sessions. Details in `USER_ROLES_AND_PERMISSIONS.md`.

### B3. Academics `core` — Phase 4
Sessions (one current), classes (with level for promotion), sections, subjects, class-subject-teacher mapping, class teachers, periods, timetable grid with teacher-clash detection, weekly schedule views (class / teacher), print.

### B4. Students `core` — Phase 5
**Admission form** (fields per spec). Rules:
- Student name required; photo optional.
- Father name required **unless** "Father not available → use guardian" is ticked, which then requires guardian name/relation/phone. Same for mother.
- Roll number auto-generated as next number in the selected class/section for the current session (editable by authorised users, uniqueness enforced).
- Admission number from sequence (prefix configurable).
- Fee section pre-fills monthly/admission fee from class defaults; user can change per student; discount and other charges per head.

**Features**: list with filters (class, section, status, gender, branch), search (name, admission no, roll, phone, B-Form), profile tabs, edit, documents, ID cards (PDF, bulk by class), promote (wizard: from class → to class, select repeaters, new roll numbers, history kept), transfer (branch/out), inactive, withdrawal (reason, date, leaving certificate link), import (template download, row-level error report), export (Excel/CSV/PDF).

**Individual fees**: each student's own amounts; change any time via dialog (new amount, effective from, reason required) → history row with previous amount, new amount, effective date, reason, user.

### B5. Attendance `core` — Phase 6
**Student marking (mobile-first)**
1. Pick class → section → date (defaults to today).
2. List shows each student: photo/initials, roll, name, segmented P / A / L / Lv control, badge "Absent 3 of last 7 days", streak warning if absent consecutive days.
3. "All present" shortcut; counters update live.
4. Save → confirmation → sheet **locked**. Sub-users can view but not change; Admin (permission `attendance.edit_locked`) can edit with reason (audited in `attendance_corrections`).
5. A "previous days" toggle shows the last 7 days as mini-columns.

Bulk attendance, holiday awareness (working days/events), late/leave statuses, monthly reports, printable register.
**Staff attendance**: daily grid, statuses, optional times, monthly summary; feeds payroll deductions.

### B6. Fees `fees` — Phase 7
Fee heads; class defaults; individual profiles override defaults; scholarships; discounts; late fees; misc charges.
**Generation**: monthly bulk/individual/one-off; unique constraint prevents duplicates (skipped count reported); due dates; queued for big batches with progress.
**Collection**: partial and multi-month allocation; discounts with reason; methods (cash, bank, JazzCash, Easypaisa, cheque, other); receipt with logo, institution details, student, father, class, roll no, month(s), fee, discount, paid, balance, date, receipt no, received by; print/download/reprint (reprints marked "Duplicate").
**Integrity**: DB transaction + row locks; payments never edited/deleted — reversals only; full audit.
**Fee message**: button on each student's fee record → personalised message from template (student, parent, monthly fee, month, paid, remaining, due date, institution) → Send SMS / Open WhatsApp / Copy; logged in outbox.

### B7. Accounts `fees` — Phase 7
Expense categories & entries (date, amount, description, attachment, optional approval), other income, cashbook (auto from fees/expenses/salaries), reports: daily/monthly/annual collection, pending, defaulters, expense, income, cashbook, summary.

### B8. HR & Payroll `payroll` — Phase 8
Employee registration (fields per spec), documents, individual salaries with history, components, advances, monthly payroll (draft → finalize → paid), payslips PDF, payments → cashbook, leave types/balances/applications/approvals/history, payroll reports.

### B9. Examinations `exams` — Phase 9
Exams/tests, class & subject schedules, total/passing marks, marks entry grid, grading scales, percentage, grade, pass/fail, positions (section & class, ties), publish, result history, report cards (student info, class/section, exam, subject marks, totals, %, grade, position, teacher & principal remarks, attendance summary) as PDF/print.

### B10. Question Paper Builder `exams` — Phase 9
Teachers create papers: header (logo, institution, exam, class, subject, time, total marks, name/roll lines), instructions (EN/UR), sections, question types (MCQ, short, long, fill-in, true/false, custom), marks per question, images, rich text formatting, drag reorder, optional **Urdu** text for any question/option (RTL editor with Nastaliq font; bilingual layout shows English then Urdu), live A4 preview, save draft, edit, duplicate, print, download PDF with proper margins/page breaks.

### B11. Communication `communication` — Phase 7 (fee messages) / 10
Templates (EN/UR), providers (HTTP SMS gateway, self-hosted Android SMS gateway; WhatsApp click-to-send; official WhatsApp API interface reserved for later), outbox with status/delivery reports, bulk sends with preview, email notifications, internal announcements, notices, parent communication. When no provider is configured, buttons show "SMS not configured — set up in Settings" rather than pretending.

### B12. Optional modules — Phase 10
- `homework`: create, assign to class/section/subject, due date, submission tracking, remarks.
- `library`: books, categories, issue/return, borrowing history, overdue & fines.
- `certificates`: character, leaving, bonafide, custom templates, numbered, PDF.
- `inventory`: items, categories, purchases, stock, issue tracking, low-stock alerts.
- `events`: events, holidays, exam calendar, important dates, calendar view.
Kept lean; no transport module.

### B13. Portals `portal` — Phase 11
Student portal and parent portal (scope rules in `USER_ROLES_AND_PERMISSIONS.md §6`).

### B14. Reports & Analytics `core` (finance reports need `fees`) — Phase 12 (module reports ship with each module)
Enrolment, attendance, monthly/yearly fees, expenses, outstanding, exam performance, staff attendance, salary summaries. Graph ↔ table toggle, search, filters, date ranges, sorting, pagination, PDF/Excel/CSV/print. Tables are used where they're clearer than charts.

### B15. Institution Dashboard `core` — Phase 4 onward
Total/active students, new admissions, teachers, employees, today's attendance (present/absent), today's & monthly collection, pending fees, upcoming exams, recent activity; Recharts with responsive bar sizing; subscription banners. Widgets appear only for modules in the plan and permitted to the user.

---

## C. Cross-module dependency map

```
Platform ──► Institution Setup ──► Academics ──► Students ──┬─► Attendance ──┐
                     │                              │       ├─► Fees ─► Accounts
                     └──► Users/Roles               │       ├─► Exams ◄──────┘(attendance summary)
                                                    │       ├─► Homework, Library, Certificates
HR (employees) ─► Academics (teachers), Attendance(staff), Payroll ─► Accounts
Communication ◄── Fees, Attendance, Exams, Notices
Portal ◄── Students, Attendance, Fees, Exams, Homework, Notices
Reports ◄── all
```
