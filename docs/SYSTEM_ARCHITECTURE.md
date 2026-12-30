# TaleemERP — System Architecture

> Phase 0 planning document · Status: Awaiting approval

## 1. Architectural style

A **modular monolith**: one Laravel application, one MariaDB database (plus a small separate log database), organised internally into self-contained domain modules. This is the right shape for shared hosting (one PHP app, no microservices, no message brokers) and for a small team. Modules communicate through service classes and domain events, so any module could later be extracted.

```
                         ┌──────────────────────────────────────────────┐
 Browser (desktop/mobile)│  Public site (Blade, SSR)    Dashboards (React│
                         │  /, /features, /pricing…     via Inertia SPA) │
                         └───────────────┬──────────────────────────────┘
                                         │ HTTPS (session cookie + CSRF)
                         ┌───────────────▼──────────────────────────────┐
                         │ Laravel 13 (PHP 8.3+) on Hostinger            │
                         │  Middleware: auth → tenant → subscription →   │
                         │              branch → permission → module      │
                         │  Controllers (thin) → Services → Models        │
                         │  Domain events → Listeners (sync / queued)     │
                         │  Policies + Global TenantScope                  │
                         └──────┬──────────────┬───────────────┬─────────┘
                                │              │               │
                     ┌──────────▼───┐  ┌───────▼──────┐ ┌──────▼─────────┐
                     │   MariaDB    │  │ storage/ disk│ │ Cron → scheduler│
                     │ single schema│  │ private files│ │ → queue:work    │
                     │ institution_id│ │ (signed URLs)│ │ --stop-when-empty│
                     └──────────────┘  └──────────────┘ └──────┬─────────┘
                                                               │
                                          ┌────────────────────▼─────────┐
                                          │ Outbound: SMTP, SMS gateway, │
                                          │ Android SMS gateway, (future)│
                                          │ WhatsApp Business API         │
                                          └──────────────────────────────┘
```

## 2. Technology stack

| Concern | Choice | Notes |
|---|---|---|
| Language/runtime | PHP 8.3+ | Laravel 13 minimum. If Hostinger caps at 8.2, fall back to Laravel 12 (identical plan otherwise). |
| Framework | Laravel 13 | Fortify (auth backend), Sanctum not required (same-origin sessions). |
| Database | MariaDB (Hostinger) | InnoDB, utf8mb4_unicode_ci (Urdu text). Main DB + `taleemerp_logs` DB; 3,072 MB cap each. |
| Frontend (app) | React 19 + TypeScript + Inertia.js 2 | Pages lazily loaded per route (code splitting). |
| Frontend (public) | Blade + Tailwind + Alpine.js (≈15 KB) | SEO-friendly, CMS-driven. |
| Build | Vite | Runs locally / in GitHub Actions; only compiled `public/build` is deployed. |
| CSS | Tailwind CSS 4, CSS custom properties | All colours/typography reference tokens. |
| Components | Radix UI primitives (shadcn/ui pattern), lucide-react icons | Portals avoid clipping; keyboard support built in. |
| Animation | CSS transitions + Motion (tree-shaken `m` + `LazyMotion`) | `prefers-reduced-motion` respected. |
| Toasts | Sonner | Centralised notification API. |
| Forms | react-hook-form + zod (client) · Laravel Form Requests (server, authoritative) | |
| Tables | TanStack Table (headless) + server-side pagination | Card layout on mobile. |
| Charts | Recharts | Responsive container; bar size computed from width. |
| Data fetching | Inertia partial reloads + small `fetch` wrapper for widgets | Only the changed region reloads. |
| Permissions | **Built-in RBAC** (`app/Core/Permissions`, tables `roles`, `permissions`, `permission_role`, `role_user`, `permission_user`) | Implemented in Phase 1 instead of spatie/laravel-permission: native tenant-scoped roles, per-user grant **and deny** overrides, module gating, and fewer third-party dependencies on shared hosting. |
| PDF | mPDF (receipts, report cards, certificates, slips) + browser print CSS (question papers) | See §9. |
| Excel/CSV | OpenSpout (streaming, low memory) | Imports & exports. |
| Images | Intervention Image (resize/compress on upload) | WebP output where supported. |
| Queue | `database` driver | Worked by cron. |
| Cache | `file` (or `database`) driver | Redis not assumed. |
| Mail | Hostinger mailbox **SMTP only** | 1,000/day per mailbox; PHP `mail()` disabled (10/min, 100/day cap). Queued + throttled. |
| Audit | Custom `audit_logs` (model observers) | Financial records append-only. |

## 3. Folder structure (target)

```
TaleemERP/
├── app/
│   ├── Core/                    # cross-cutting
│   │   ├── Tenancy/             # TenantContext, TenantScope, BelongsToTenant trait, middleware
│   │   ├── Subscription/        # SubscriptionGate, state machine, read-only guard
│   │   ├── Permissions/         # permission registry, module gate
│   │   ├── Audit/               # Auditable trait, observers
│   │   ├── Settings/            # platform & tenant settings repository (cached)
│   │   ├── Numbering/           # race-safe sequences (receipts, invoices, admission no.)
│   │   ├── Phone/               # Pakistani phone normaliser
│   │   ├── Files/               # secure upload service
│   │   ├── Pdf/                 # PdfRenderer (mPDF) + font config
│   │   └── Messaging/           # Messenger + provider drivers
│   ├── Modules/
│   │   ├── Platform/            # Applications, Institutions, Plans, Subscriptions, Payments, Quotations
│   │   ├── Cms/                 # Pages, sections, FAQs, testimonials, SEO
│   │   ├── Appearance/          # Design tokens, branding assets
│   │   ├── Identity/            # Users, roles, permissions, auth flows
│   │   ├── InstitutionSetup/    # Settings, branches, working days, timings
│   │   ├── Academics/           # Sessions, classes, sections, subjects, timetable
│   │   ├── Students/            # Admissions, profiles, guardians, documents, promotion
│   │   ├── Attendance/          # Student & staff attendance
│   │   ├── Fees/                # Heads, structures, invoices, payments, receipts
│   │   ├── Accounts/            # Expenses, cashbook, financial reports
│   │   ├── HR/                  # Employees, salary, payroll, leave
│   │   ├── Exams/               # Exams, marks, grading, results, report cards
│   │   ├── QuestionPapers/      # Editor, sections, questions, print/PDF
│   │   ├── Communication/       # Templates, outbox, notices
│   │   ├── Homework/ Library/ Certificates/ Inventory/ Events/
│   │   ├── Portal/              # Student & parent read-only views
│   │   └── Reports/             # Report registry, exports
│   │      (each module: Controllers/, Requests/, Models/, Services/, Events/, Listeners/,
│   │       Policies/, Resources/, routes.php, permissions.php)
├── database/migrations/  seeders/  factories/
├── resources/
│   ├── css/tokens.css           # CSS variables (defaults); runtime overrides injected
│   ├── views/public/            # Blade marketing pages
│   ├── views/pdf/               # PDF templates
│   └── js/
│       ├── app.tsx  ssr-free bootstrap
│       ├── components/ui/       # Button, Input, Select, Dialog, Sheet, Toast, DataTable, Chart…
│       ├── layouts/             # AdminLayout, TenantLayout, PortalLayout
│       ├── pages/admin/…  pages/tenant/…  pages/portal/…
│       ├── hooks/  lib/  types/
├── routes/ web.php  admin.php  tenant.php  portal.php  public.php
├── tests/ Feature/  Unit/  Browser/
├── docs/                        # these planning documents
└── .github/workflows/ ci.yml  deploy.yml
```

## 4. Multi-tenancy design

### 4.1 Model: shared database, shared schema, `institution_id` discriminator

| Option | Verdict |
|---|---|
| Database per tenant | ✗ Shared hosting limits DB count; migrations across hundreds of DBs are fragile. |
| Schema per tenant | ✗ Not available in MariaDB in a useful way. |
| **Shared schema + `institution_id`** | ✓ One migration path, cheap, scales to thousands of small schools; isolation enforced in code and verified by tests. |

### 4.2 Tenant resolution

1. Route group `/app/{institution:slug}/…`.
2. `ResolveTenant` middleware loads the institution by slug (cached 5 min).
3. It verifies the **authenticated user's own `institution_id` equals the resolved institution's id**. Mismatch → 404 (not 403, to avoid confirming existence). The slug in the URL is only a locator; the authority is the user record.
4. `TenantContext::set($institution)` stores the tenant for the request. Without a tenant (and outside explicit platform mode) tenant queries return **no rows** (fail closed).
5. Super Admin never enters `/app/...` as themselves. They use **"View as institution" impersonation**, which is logged in `audit_logs` and shows a banner.

### 4.3 Enforcement layers (defence in depth)

| Layer | Mechanism |
|---|---|
| Model | `BelongsToTenant` trait adds a **global scope** `where institution_id = TenantContext::id()` on every tenant model and **auto-fills** `institution_id` on create. Creating a tenant model with no context throws an exception. |
| Validation | `Rule::exists('classes','id')->where('institution_id', tenant())` on every foreign id in requests — a user can't attach a record from another school by posting its id. |
| Route model binding | Bound models are resolved through the scope, so `/app/a/students/123` returns 404 if student 123 belongs to school B. |
| Policies | Every policy checks `$model->institution_id === $user->institution_id` in addition to permissions. |
| Raw queries / reports | Must use the `TenantQuery` helper; a CI grep check flags `DB::table(` usages in tenant modules without it. |
| Jobs | Queued jobs serialise `institution_id` and re-establish TenantContext in `handle()`. |
| Files | Stored under `tenants/{institution_id}/…`; served only via controllers that check ownership. |
| Tests | Automated isolation suite: for every tenant resource, user of school A attempts read/update/delete on school B's ids → must be 404. |

### 4.4 Branches

A branch is a sub-unit inside a tenant. Only Super Admin creates branches (respecting plan `max_branches`). Branch-level tables carry `branch_id`. The active branch is kept in the session; `ResolveBranch` validates the user can access it (`branch_user` pivot, or "all branches" for owners). Lists default to the active branch, with an "All branches" option for owners.

## 5. Request lifecycle (tenant route)

```
Request /app/al-noor/fees/collect (POST)
 → web middleware (session, CSRF, cookies)
 → auth (logged in? account active?)
 → ResolveTenant (slug → institution; user belongs?)
 → SubscriptionGate (state: trial/active/expiring → allow; grace → read-only; locked/suspended → renewal pages only)
 → ResolveBranch
 → module:fees (plan includes Fees module?)
 → permission:fees.collect (built-in RBAC, tenant-scoped)
 → FormRequest validation (tenant-aware exists rules)
 → Controller → FeeCollectionService (DB transaction, row locks, sequence number)
 → Events: FeePaymentRecorded → listeners (audit, dashboard cache bust, optional SMS)
 → Inertia response with partial props / JSON for widget
```

## 6. Subscription enforcement

State is **computed from dates** on every request (cheap, cached per request) and also persisted nightly by a scheduled job for reporting. This means expiry works correctly even if cron is late.

| State | Condition | Access |
|---|---|---|
| `trial` | approved, `now < trial_ends_at`, no paid period | Full (plan limits apply). |
| `active` | `now < ends_at` | Full. |
| `expiring` | active/trial and `ends_at − now ≤ 7 days` | Full + animated red countdown banner. |
| `grace` | `ends_at ≤ now < ends_at + 3 days` | Login + read all data; **writes blocked** except allow-list (submit payment, change own password, logout, download exports). Red alert. |
| `locked` | `now ≥ ends_at + 3 days` | Login allowed; only Billing / Renewal / Payment-submission pages. Data preserved. |
| `suspended` | manual by Super Admin | As `locked`, with suspension message. |

Read-only enforcement: `SubscriptionGate` rejects non-GET requests outside the allow-list with HTTP 423 and a friendly toast; services also call `Subscription::assertWritable()` as a second guard (covers jobs/imports).

## 7. How modules communicate

Rules: (1) controllers call **only their own module's services**; (2) a module may call another module's **public service interface**, never its models directly for writes; (3) side-effects across modules go through **domain events**.

| Producer → Event | Consumers |
|---|---|
| Platform: `ApplicationApproved` | Identity (create admin user), Subscription (start trial), Communication (welcome email), Audit |
| Platform: `SubscriptionPaymentApproved` | Subscription (extend `ends_at`), Communication (receipt email) |
| Students: `StudentAdmitted` | Fees (create fee profile, admission invoice), Identity (optional student/parent logins), Academics (enrolment), Dashboard cache |
| Students: `StudentFeeChanged` | Fees (history row; future invoices use new amount) |
| Students: `StudentPromoted` / `Withdrawn` | Academics (new enrolment, close old), Fees (stop future generation), Attendance |
| Attendance: `AttendanceSaved` | Communication (optional absent SMS), Dashboard cache |
| Fees: `FeeInvoiceGenerated` | Communication (fee message ready), Reports cache |
| Fees: `FeePaymentRecorded` | Accounts (cashbook entry), Audit, Communication (optional receipt SMS), Dashboard |
| HR: `SalaryPaid` | Accounts (cashbook expense), Audit |
| Exams: `ResultPublished` | Portal (visible), Communication (notify parents) |
| Library/Inventory/Expenses | Accounts / Reports |

Read-side sharing: modules expose query services (e.g. `StudentDirectory::activeInClass()`), used by Attendance, Fees, Exams. Dashboard widgets read from **`dashboard_snapshots`** (cached aggregates refreshed by events and a 10-minute schedule) so dashboard visits don't run heavy queries.

## 8. Frontend architecture

- **Inertia pages** per route, lazy-imported (`import.meta.glob` with dynamic import) so each page ships only its code.
- **Layouts** keep the sidebar/header mounted across navigations (no full reloads); page transitions animate the content region only.
- **Partial updates**: after a mutation, controllers return only changed props (`only: ['invoice','summary']`) or the widget re-fetches its own endpoint — the rest of the page is untouched, as required.
- **Design tokens** are injected server-side into `<head>` as `:root{--color-primary:…}` from cached appearance settings, with a version hash. Components only use token classes (`bg-primary`, `text-foreground`, `rounded-[var(--radius)]`).
- **Global UI services**: `toast.success/error/warning/info`, `confirm({title, danger})` promise-based dialog, `useForm` with server error mapping.
- **Permissions in UI**: the shared Inertia prop `auth.can` (flat list) drives navigation and button visibility. This is convenience only; the server re-checks.

## 9. PDF & Urdu strategy

| Output | Engine | Reason |
|---|---|---|
| Fee receipts, report cards, payslips, certificates, ID cards, invoices | **mPDF** on server | Consistent layout, downloadable, can be generated in bulk via queue. mPDF supports RTL and Arabic-script shaping; we bundle **Noto Naskh Arabic** for any Urdu text. |
| Question papers | **Print-optimised HTML** (`@page` A4 margins, `break-inside: avoid`) using **Noto Nastaliq Urdu** web font → browser "Print / Save as PDF"; plus mPDF download as secondary | Browsers render Nastaliq correctly; PHP PDF engines render Nastaliq poorly. |

A short technical spike in Phase 9 confirms Urdu output quality before the editor is finalised. This is listed as a known risk.

## 10. Background processing on shared hosting

- Cron (hPanel) every minute: `php artisan schedule:run`.
- Scheduler runs `queue:work --stop-when-empty --max-time=50` each minute (no long-running daemon), plus: subscription state sync (hourly), expiry notices (daily 09:00 PKT), dashboard snapshot refresh (10 min), late-fee application (daily), pruning of old sessions/logs (weekly), database backup dump to private storage (daily).
- Long tasks (bulk fee generation for 1,000+ students, bulk PDFs, imports) are chunked jobs with progress stored in `job_progress` and shown in UI.

## 11. Technical limitations & mitigations

| Limitation | Mitigation |
|---|---|
| No Redis / long-running workers | Database queue + per-minute cron; idempotent jobs. |
| Process/memory limits (PHP ~ 1–2 GB, execution time) | Chunked queries, streaming exports (OpenSpout), queued PDFs. |
| No Node at runtime required | Assets pre-built; no SSR. |
| Nastaliq in server PDFs | Browser print for question papers; Naskh in mPDF. |
| `storage:link` symlink may be blocked | Fallback: serve public uploads through a cached controller route. |
| WhatsApp automation | No unofficial automation. Phase 7 ships "Send via WhatsApp" (opens `wa.me` with prefilled text, user taps send) — honest and free. Official BSP driver later. |
| Email limits (1,000/day per mailbox) | SMTP only, queued and throttled; SMS for parents; add mailbox or transactional service via `.env`. |
| Database cap 3,072 MB | Files on disk, separate log DB, pruning, size alerts at 70%/85%, `db_connection` reserved for sharding, VPS path. |
| `public_html` fixed web root | Laravel `public/` contents deployed into `public_html`; code kept outside. |
| No WebSockets | Polling for notifications only while tab is visible. |
| Shared-server noisy neighbours | Caching, indexes, small bundles; documented upgrade path to Hostinger Cloud with zero code change. |

## 12. Existing repository audit

Completed at the start of Phase 1 (9 Dec 2026). The repository was already empty: its last commit ("Remove all old project files", 8 Dec 2026) deleted the previous Node.js/Express + PHP prototype (`server.js`, `index.php`, `install.php`, 11 files). Its history remains in Git if ever needed. A scan of recent history found no committed passwords or API keys. On the owner's instruction, nothing from the old version was reused; TaleemERP was rebuilt from scratch.
