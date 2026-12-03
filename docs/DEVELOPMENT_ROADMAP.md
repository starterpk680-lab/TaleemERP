# Development Roadmap — Phase-by-Phase Plan

> **Process Rule:** Each phase must be completed, tested, documented, and approved before starting the next phase.

---

## Phase 0: Project Setup, Documentation & Core Architecture
- Initialize repository, linting, formatting, and environment configuration.
- Finalize all 10 project management documents (`PROJECT_REQUIREMENTS.md`, `DEVELOPMENT_ROADMAP.md`, `DATABASE_SCHEMA.md`, `MODULE_STRUCTURE.md`, `PERMISSIONS_MATRIX.md`, `API_DOCUMENTATION.md`, `DESIGN_SYSTEM.md`, `DEPLOYMENT_GUIDE.md`, `DEVELOPMENT_PROGRESS.md`, `CHANGELOG.md`).
- Implement Design System tokens (Deep Navy, Royal Blue, Violet, Cyan), typography, reusable UI primitives, animated Modal/Drawer/Toast/Table skeletons, and `prefers-reduced-motion` support.
- Implement core multi-tenant middleware (`institution_id` scoping), `branch_id` context switcher, RBAC + Permission Guard, and Subscription Read-Only Guard.
- Implement centralized **Platform Branding** service & API (dynamic name, logo, favicon with cache-busting).

## Phase 1: Public Marketing Website, Auth & Institution Applications
- Build CMS-driven Public Marketing Website (12 homepage sections, Solutions pages, dynamic PKR Pricing, FAQ, Contact, Legal pages).
- Build **Institution Registration Application** form with live slug validation (`yourdomain.store/app/<slug>`).
- Build split-screen Auth UI (matching reference designs): Login, Forgot Password, 6-digit Email/OTP Verification, Reset Password, Session & Login History.

## Phase 2: Super Admin Control Panel & Subscription Lifecycle
- Build all 18 Super Admin sidebar tabs.
- Implement **Institution Application Review** (Approve/Reject + automatic 7-day trial activation on approval).
- Implement **Subscription Plans & Feature/Limit Matrix** (monthly/annual PKR pricing).
- Implement **Manual Payment Verification** (JazzCash, Easypaisa, Bank Transfer + proof upload + approve/reject + invoice generation).
- Implement **3-Day Grace Period**, **Post-Grace Read-Only Mode**, and automatic restoration on renewal.
- Implement **Branding / Website Settings** (upload/preview/replace logo & favicon, update platform name), CMS Editor, Coupons, Support Tickets, and Announcements.
- **Phase 2 Tests:** Trial activation, payment submission & verification, expiry warnings, 3-day grace period, read-only write-blocking, renewal restoration, and dynamic logo replacement across portals.

## Phase 3: Institution Core, Multi-Branch, Academics & Student Management
- Build Institution Dashboard (live KPIs, trial/subscription countdown banner, chart/table toggle).
- Build **Multi-Branch / Campus Management** (create branches, branch switcher, consolidated vs. branch-filtered views).
- Build Dual Academic Structure (Schools: Sessions/Classes/Sections; Academies: Courses/Batches/Shifts; Subjects/Chapters/Topics).
- Build **Configurable Custom Fields & Required/Optional Field Settings** for Student & Employee forms.
- Build **7-Step Student Registration** (draft autosave, live individual fee calculation, document upload, printable registration form & ID card).
- Build **13-Tab Student Profile**, Admission Status workflow (`pending`, `approved`, `rejected`, `enrolled`, `transferred`, `withdrawn`), sibling linking, bulk Excel import/export, promotions, and duplicate detection.

## Phase 4: Staff & HR Management + Attendance
- Build **7-Step Employee Registration** (configurable custom fields, individual salary config, documents, ID card).
- Build **Employee Lifecycle Management** (`joining`, `probation`, `confirmation`, `resignation`, `termination`, `rejoining`).
- Build **12-Tab Employee Profile** (including salary structure & revision history).
- Build **Attendance Management** (branch-wise Student, Teacher & Staff attendance, leave requests, corrections, monthly summaries, absence alerts).

## Phase 5: Financial Engine — Fee Management & Payroll
- Build **Fee Management (15 Tabs):** Customizable fee components, class/batch templates, individual student fee agreements with effective dates, monthly fee generation, invoices, partial payments, installments, discounts/scholarships, late fines, immutable ledger, refunds, and PDF receipts.
- Build **Salary & Payroll (13 Tabs):** Customizable allowances/deductions, salary revisions with effective dates, monthly payroll processing (fixed, hourly, contract, percentage), attendance-based deductions, advances, loans, payroll snapshots, and PDF salary slips.
- **Phase 5 Tests:** Server-side financial validation, immutable ledger checks, partial payments, payroll calculation accuracy, and read-only enforcement.

## Phase 6: Examinations, Question Bank & A4 Paper Generator
- Build **Examination Management (15 Tabs):** Exam types, sessions, schedules, marks entry, approval, grading systems, report cards, merit lists.
- Build **Question Bank:** MCQs, Short/Long, True/False, Fill-in-blanks, Matching, Math formulas, Images, English LTR & Urdu RTL.
- Build **Automatic & Manual Paper Generator:** Drag-and-drop reordering, difficulty distribution, multiple versions, answer keys, A4 PDF export (LTR & RTL).

## Phase 7: Timetable, Homework, Parent & Student Portals
- Build **Timetable** (class/batch/teacher views, room allocation, teacher conflict detection).
- Build **Homework & Study Materials** (assignments, file attachments, student submissions, teacher feedback).
- Build **Parent Portal (14 Tabs)** and **Student Portal (13 Tabs)** with strict child/self data isolation.

## Phase 8: Extended Modules, Audit/Backup, Polish & Hostinger Deployment
- Build **Library**, **Inventory**, **Transport**, **Certificates** (Character, Leaving, Custom PDF), and **Communication** (`wa.me` WhatsApp reminders, email, notices).
- Build **Comprehensive PDF/Excel Reporting Suite** (branch-wise & consolidated).
- Build **Institution 20-Tab Settings**, **Audit Log Viewer**, and **Database Backup & Recovery Tools**.
- Full QA, performance optimization, security audit, and **Hostinger Production Deployment**.
