# Project Requirements — School & Academy Management ERP (Multi-Tenant SaaS)

> **Status:** Planning & Requirements Confirmed (Ready for Phase 0)  
> **Tech Stack:** React + TypeScript + Vite + Tailwind CSS + Framer Motion + Recharts + TanStack Query (Frontend) | Laravel 11 / PHP 8.3 + MariaDB 10.5 (Backend)  
> **Hosting Target:** Hostinger Unlimited Web Hosting (`trafiloop.org`) — Cron Jobs + Authenticated SMTP (1,000 emails/day)  
> **Temporary Brand Name:** `TaleemERP` (centralized in Branding Settings; never hardcoded)  
> **Default Currency:** PKR (Configurable for multi-currency support in future)  
> **Primary URL Pattern:** `yourdomain.store/app/<institution-slug>`  

---

## 1. Core Business Model & Multi-Tenancy
- **Multi-Tenant Architecture:** Single platform serving multiple educational institutions with strict `institution_id` data isolation.
- **Supported Institution Types:** Schools, Private Academies, Coaching Centres, Tuition Centres, Educational Institutes.
- **Multi-Branch / Campus Support:** A single institution can operate multiple branches/campuses, with branch-wise isolation and consolidated institution-level reporting for:
  - Students & Admissions
  - Staff & Employees
  - Fees & Financial Ledgers
  - Attendance
  - Academic & Operational Reports

---

## 2. Confirmed SaaS Lifecycle & Business Rules

### 2.1 Institution Registration & Approval
- Prospective institutions submit a registration application via the public website.
- Applications remain in `pending` status until reviewed by the **Super Admin**.
- Super Admin can **Approve** or **Reject** applications.
- Applicants receive automated status notifications upon submission, approval, or rejection.

### 2.2 Free Trial Policy
- Newly approved institutions receive a **7-day free trial**.
- Trial activation occurs **only after Super Admin approval**.
- The 7-day countdown begins from the exact activation timestamp.
- Remaining trial days are prominently displayed in the Institution Dashboard.
- Automated notifications warn institutions before trial expiry.

### 2.3 Institution URL Structure
- Format: `yourdomain.store/app/<school-name-slug>`
- Slugs are unique, validated, URL-safe, and checked against duplicates on registration and update.

### 2.4 Subscription Expiry, Grace Period & Read-Only Mode
- **Grace Period:** **3 days** after subscription/trial expiry. Institutions continue operating normally with persistent expiry warning banners.
- **Post-Grace Read-Only Mode:**
  - Institution users can still log in and view/export all existing data.
  - All records remain safely stored (never deleted or overwritten due to expiry).
  - **All write operations are blocked at the backend API level:** users cannot create, edit, update, delete records, or process new financial transactions.
  - **Exception:** Institution Owner/Admin can still submit a subscription renewal payment.
- **Automatic Restoration:** Once Super Admin verifies the renewal payment, normal read/write access is restored automatically.

### 2.5 Manual Payment & Subscription Verification (Initial Launch)
- No third-party online payment gateway required for launch.
- **Supported Methods:** `JazzCash`, `Easypaisa`, `Bank Transfer`.
- **Workflow:**
  1. Institution selects a subscription plan (Monthly or Annual).
  2. System displays payment instructions configured by Super Admin.
  3. Institution submits payment details, transaction reference ID, and optional payment proof screenshot/receipt.
  4. Payment appears in the Super Admin Verification Queue.
  5. Super Admin approves or rejects the payment.
  6. Subscription activates or renews **only after successful verification**.
  7. Institution receives a verification result notification.

---

## 3. Centralized Dynamic Branding & Logo Management
- Use a **temporary brand name** during development; **never hardcode** the platform name or logo anywhere.
- **Super Admin Branding / Website Settings:**
  - Upload, preview, and replace platform logo.
  - Upload/replace favicon.
  - Update platform name and tagline.
- **Global Propagation:** Updating the logo/name in Super Admin updates it everywhere dynamically (Public Website header/footer, Login/Register/Forgot Password/OTP pages, Super Admin, Institution/Teacher/Parent/Student portals, sidebars, and generated PDFs/reports).
- **Cache-Busting & Layout Safety:** Append version/timestamp query strings to logo URLs so cached images refresh immediately. UI containers must adapt cleanly to varying logo dimensions and aspect ratios.

---

## 4. Core Functional Modules & Enhancements
1. **Public Marketing Website (CMS-Managed):** 12 homepage sections, **Pricing cards displaying "Contact for Quote" / "Request for Quote" (no public prices shown)**, institution registration, demo previews (clearly labeled), testimonials, FAQ, legal pages.
2. **Authentication & 10 User Roles:** Email/username login, 6-digit OTP verification, password reset, session & login history, optional 2FA, granular RBAC + custom roles.
3. **Super Admin Dashboard (18 Tabs):** Institutions, Applications, Plans & Limits, Subscriptions, Manual Payments, Revenue Analytics, Users, Tickets, Announcements, Notifications, Website/Branding, CMS Editor, Coupons, Reports, Audit Logs, Settings, Profile.
4. **Student Registration & Management:**
   - 7-step form with draft autosave, live fee breakdown, **configurable custom fields**, and **required/optional field settings** per institution.
   - **Admission Statuses:** `pending`, `approved`, `rejected`, `enrolled`, `transferred`, `withdrawn`.
   - 13-tab Student Profile, sibling linking, bulk Excel import/export, promotions, ID cards, certificates.
5. **Staff & Employee Management:**
   - 7-step form with **configurable custom fields** and **required/optional field settings**.
   - **Lifecycle Statuses:** `joining`, `probation`, `confirmation`, `resignation`, `termination`, `rejoining`.
   - Individual salary configuration, effective dates, revisions, historical agreements, 12-tab Employee Profile.
6. **Fee Management & Payroll (PKR Default):**
   - Customizable fee components, salary components, allowances, deductions, discounts, scholarships, and payment schedules.
   - Immutable financial ledger, database transactions, server-side validation, partial payments, installments, late fines, receipts, payroll snapshots, advances, loans.
7. **Academic Management:** Dual School (Classes/Sections) & Academy (Courses/Batches) support, Subjects, Chapters, Topics, Timetable (conflict detection), Homework, Study Materials.
8. **Attendance Management:** Branch-wise Student & Staff attendance, leave management, corrections, absence alerts.
9. **Examinations & A4 Paper Generator:** Question Bank (MCQs, Short/Long, Math, Images), Drag-and-drop & Auto Paper Generator, multiple versions, answer keys, A4 PDF export, Marks Entry, Results, Report Cards, Merit Lists. **Urdu RTL / Nastaliq support is scoped strictly to the Paper Generation tab** (allowing English, Urdu, or bilingual English+Urdu questions on the same exam paper).
10. **Parent & Student Portals:** Strictly scoped to linked children / own records.
11. **Extended Modules:** Library, Inventory, Transport, Certificates, Communication (in-app & email notifications via Authenticated SMTP; no WhatsApp integration), Comprehensive PDF/Excel Reports.
12. **Institution Settings (20 Tabs):** Including Custom Fields, Field Rules, Branding, Backup & Data Export, Roles & Permissions, and Audit Logs.

---

## 5. Non-Functional, UX & Security Requirements
- **Live SPA Updates:** Zero full-page reloads on CRUD, financial, or dashboard actions; targeted state updates and component-level loading states.
- **Mobile Responsiveness:** Every portal (Public, Super Admin, Institution, Parent, Student) must be fully responsive on mobile, tablet, and desktop.
- **Visual Design & Animations:** Deep Navy, Royal Blue, Violet, Cyan palette; smooth 150–400ms animations respecting `prefers-reduced-motion`.
- **Audit Logs:** Detailed logs tracking who created, modified, approved, or deleted records (with before/after values).
- **Backup & Recovery:** Secure database backup scheduling/export and recovery plan.
- **PDF & Printing:** Professional A4/card printing for registration forms, employee forms, fee invoices, receipts, salary slips, ID cards, certificates, report cards, and exam papers.
