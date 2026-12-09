# Changelog

## Phase 4 — Institution setup, academics & users (9 Dec 2026)

- **Institution dashboard**: real counts (staff, teachers, classes, sections, subjects, user accounts) shown only to users allowed to see them, a 10-step setup checklist for administrators, "My lessons today" for teachers linked to a staff record, sections-per-class chart, recent activity.
- **Settings**: profile, school day (working days, timings, week start), receipt settings (prefix, footer, paper size, balance), fee rules (due day, late fee: none / fixed / per day with cap), default grading scale and pass mark, attendance rules, notification switches (SMS; WhatsApp marked "coming later").
- **Branches**: view and edit details; switching branch keeps working everywhere. Branch-level records (classes, periods, staff) belong to the active branch; records of another branch can't be opened.
- **Academics**: sessions (exactly one current), classes with promotion level and sections (room, seats, class teacher), subjects (with quick-add of common Pakistani subjects), class subjects per session with subject teachers, total marks and periods per week (copy from another session), periods with one-click "quick setup", **timetable builder** with teacher-clash prevention, break protection, teacher view, mobile day view and printable A4 timetable.
- **Staff directory** (core): staff number generated automatically, CNIC/phone validation, teacher flag, status with leaving date. Salaries and documents come with HR & Payroll.
- **User accounts**: create sub-users with email, username or mobile sign-in, temporary password shown once (copy or share on WhatsApp) and forced change at first sign-in, roles, branch access, link to staff record, deactivate/reactivate, reset password; plan staff limit enforced.
- **Permissions**: per-user grid (add or block any permission on top of roles) and editable roles, including custom roles. Users can never hand out permissions they don't have; the owner can't be restricted by others.
- Fixed: the active branch is now resolved before route-model binding.
- 134 automated tests (17 new).

## Phase 3 — Public website CMS, appearance & branding (9 Dec 2026)

- **All 14 public pages**: Home, Features, Solutions, For Schools, For Academies, How It Works, Pricing / Request a Quote, About Us, Contact Us, FAQ, Privacy Policy, Terms and Conditions, plus Sign in and Registration. Every page is built from CMS sections — nothing is hard-coded.
- **18 section types** (hero, page header, problems, feature cards, showcases, solutions tabs, steps, benefits, dashboard preview, reasons, statistics, plans & quote, testimonials, FAQ, contact form, call to action, image & text, Markdown article). Content is validated against each type's schema; URLs are limited to safe schemes and Markdown is escaped.
- **Plans** on the website come from Super Admin → Plans with "Contact for quote" and a Request a Quote dialog with the plan pre-selected. Prices are never shown.
- **Contact form** saves to a new Inbox and emails Super Admins (honeypot + rate limit).
- **SEO**: per-page title, description and share image, canonical URLs, Open Graph, `sitemap.xml`, `robots.txt` (search engines blocked outside production), JSON-LD.
- **Super Admin → Website**: pages (create, draft/publish, settings with Google preview), section editor (add, edit in a side panel, reorder, show/hide, duplicate, delete, image upload, icon picker), FAQs, testimonials (real quotes only — publishing needs a confirmation), header/footer menus with dropdowns, contact inbox.
- **Super Admin → Appearance**: typography (global/body/heading/dashboard fonts, 10 bundled fonts + up to 5 uploaded WOFF2 fonts, sizes, weights, line height, letter spacing), light & dark colours with WCAG contrast check, corner radius, button/card/input styles, default theme. Live preview of the dashboard and website in light/dark and desktop/mobile; Preview (own session only), Save (new version), Reset to defaults, version history with restore.
- **Branding**: main, light-background and dark-background logos and favicon, used on the website, sign-in pages and dashboards. Each upload gets a new URL so browsers never show an old logo. Institutions can upload their own logo (Settings → Logo & branding) without changing the platform branding.
- Fixed: saved appearance colours were being overridden by the stylesheet defaults; button and input style options now take effect.
- 117 automated tests (23 new).

## Phase 2 — SaaS platform core (9 Dec 2026)

- **Registration**: public `/register` application form (live address check, phone in `03…` or `+92…` format, consent, honeypot, rate limit) and `/request-quote`. No prices anywhere.
- **Approval workflow**: Super Admin reviews applications (duplicate warnings, call/WhatsApp/email shortcuts), approves (creates the institution, main branch, default roles, owner account and a 7-day trial that starts **on approval**) or rejects with a reason. The owner gets a 7-day set-password link by email, also shown once to the Super Admin for WhatsApp sharing.
- **Subscription lifecycle** computed from dated periods: trial → active (red countdown from 7 days before expiry) → 3-day read-only grace with red alert → locked (billing page only). Suspension by Super Admin. Data is never deleted.
- **Plans**: limits (students, staff, branches, storage), modules per plan, features, trial length; deactivated instead of deleted when in use.
- **Manual payments**: institutions submit JazzCash / Easypaisa / bank transfer payments with receipt upload; Super Admin verifies and approves (period stacks on remaining days, never lost) or rejects with a reason. Duplicate transaction IDs blocked.
- **Super Admin**: dashboard with action tiles and charts, institutions list and management (edit, extend by days or date, change plan, add branch — Super Admin only, within plan limit, suspend/reactivate, new owner link, "view as owner" with audit and banner), payments, quotations (private quoted amount and notes), platform settings (payment accounts, email verification switch, test email).
- **Emails** (queued, failures never undo actions): application received/approved/rejected, new application alert, payment submitted/reviewed, expiry notices (7, 3, 1 days, expired, locked — each sent once per period).
- Scheduler: `taleem:sync-subscriptions` hourly, `taleem:subscription-notices` daily 09:00 PKT.
- 94 automated tests (19 new for Phase 2).

## Public homepage redesign (9 Dec 2026)

- Content-rich marketing homepage: sticky navigation with Features/Solutions dropdowns and animated mobile menu, hero with product preview, problems & value proposition, 12 feature cards, 5 detailed feature showcases, solutions tabs (schools, academies, coaching, tuition), 4-step process, benefits, dashboard preview with Recharts, why-choose section, 12-question FAQ accordion, closing call to action and full footer.
- Server-rendered Blade for SEO and speed; ~2 KB of page script, with charts and the animated wordmark lazy-loaded.
- Copy lives in `App\Support\Marketing\HomeContent` (ready to move to the CMS in Phase 3).
- Contact details and social links come from `.env` (`CONTACT_*`, `SOCIAL_*`) and are hidden when empty — nothing is invented.
- All previews are labelled "Sample data". Respects reduced-motion; works in light and dark mode.

## Phase 1 — Foundation (9 Dec 2026)

- Laravel 13 + Inertia 3 + React 19 + TypeScript + Tailwind 4 application scaffold.
- Multi-tenancy core: tenant context, fail-closed tenant scope, `/app/{slug}` resolution, branch context, tenant-aware validation rules.
- Built-in role & permission system with tenant-scoped roles, per-user grant/deny overrides, module gating, 12 default role templates.
- Authentication: email sign-in, school sign-in by email/username/mobile, throttling, account status checks, forced password change, password reset, optional email verification, sign out other devices.
- Audit log (separate log connection, append-only), Pakistani phone normaliser, race-safe document numbering, secure file storage.
- Design-token engine (Super Admin appearance settings render to CSS variables), light/dark mode.
- UI kit, Super Admin dashboard, school dashboard, portal home, account settings, error pages, public home page.
- 69 automated tests on MariaDB; GitHub Actions CI and Hostinger deploy workflow.
