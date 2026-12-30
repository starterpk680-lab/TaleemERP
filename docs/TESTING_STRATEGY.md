# TaleemERP — Testing Strategy

> Phase 0 planning document

## 1. Test levels

| Level | Tool | What | When |
|---|---|---|---|
| Static | Pint, Larastan (PHPStan), ESLint, TypeScript `--strict` | Style, types, obvious bugs | Every push (CI) |
| Unit | PHPUnit / Pest | Pure logic: phone normaliser, fee calculator, late-fee rules, result & position calculator (ties), subscription state machine, sequence generator, payroll calculator | Every push |
| Feature / API | Pest + Laravel HTTP tests on MariaDB (same engine and major version as production) | Endpoints, validation, permissions, transactions, events | Every push |
| Tenant isolation | Dedicated Pest suite | Cross-tenant access attempts on every resource | Every push (blocking) |
| Frontend unit | Vitest + Testing Library | Form validation, DataTable, chart sizing helper, confirm/toast APIs | Every push |
| End-to-end | Playwright | Critical user journeys in a real browser at 360 px, 768 px, 1440 px | Before each phase sign-off; nightly on staging |
| PDF / export | Pest + text extraction (pdftotext) + visual snapshot review | Receipts, report cards, papers, Excel/CSV validity | Phases 5, 7, 8, 9, 12 |
| Performance | Laravel Debugbar/Telescope locally, query count assertions, k6 light load on staging, Lighthouse | N+1, slow queries, bundle size, LCP | Each phase (smoke), Phase 12 (full) |
| Security | See `SECURITY_PLAN.md §4` | | Each phase + Phase 12 |
| Manual exploratory | Checklist per phase | UX, animation smoothness, copy | Each phase |

Test data comes from factories with realistic Pakistani names, phones (03xx), PKR amounts; two tenants ("School A", "Academy B") always seeded for isolation tests.

## 2. Critical workflows (end-to-end)

### SaaS
1. Visitor submits registration (phone entered as `0300 1234567` and as `+92 300 1234567` → both stored `+923001234567`) → status Pending.
2. Super Admin views full application → approves → institution, admin user, roles, main branch created; trial = 7 days starting at approval; welcome email queued.
3. Rejection with reason → email.
4. Time-travel tests (Carbon::setTestNow): day −7 shows countdown; day 0 → grace: GET works, POST returns 423, payment submission still allowed; day +3 → locked: only billing pages; data intact.
5. Payment submitted with receipt → Super Admin approves → subscription extended from correct date → state active.
6. Suspend → users see suspension page; reactivate → normal.
7. Plan limits: adding student #N+1 over plan limit is blocked with clear message.
8. Quotation request with plan preselected → appears in admin with plan; status/notes/private amount saved.

### Institution
Setup → session → classes/sections/subjects → timetable (clash detected) → admission (roll no. auto, father missing → guardian required) → individual fee change with history → attendance (mark, lock, sub-user cannot edit, admin edits with reason, previous-absence counts correct) → bulk fee generation (re-run creates 0 duplicates) → partial payment across two months → receipt PDF correct values → reversal → cashbook consistent → expense with approval → employee & salary change history → payroll run → payslip → exam → marks → results with tied positions → publish → report card PDF → question paper with Urdu → print preview/PDF.

### Users
Login/logout for each role; role-based redirect; forgot/reset; deactivated user is logged out on next request; custom permission grant/revoke takes effect immediately; parent sees only linked children (direct URL to another child → 404); student sees only self.

## 3. Permission matrix tests

A generated test iterates over every protected route × every system role and asserts allow/deny against the matrix in `USER_ROLES_AND_PERMISSIONS.md`. Adding a route without a permission fails CI (route lint test).

## 4. Tenant isolation suite

For every tenant resource route (index, show, update, delete, export, PDF, file download):
- User of School A requests School B's record ids → **404**.
- Posting School B's foreign ids (class_id, student_id…) in School A's forms → **validation error**.
- Index/list/report/export endpoints never return rows with another `institution_id` (asserted on response data).
- Queued job executed for School A cannot touch School B rows.
- Changing the slug in the URL to another institution → 404.

## 5. Non-functional checks per phase

| Check | Target |
|---|---|
| Mobile | No horizontal overflow at 360 px on any page (Playwright script scrolls every route and asserts `scrollWidth ≤ clientWidth`); modals fit; touch targets ≥ 44 px |
| Browsers | Latest Chrome, Edge, Firefox, Safari (iOS) and Chrome Android |
| Performance | Dashboard API < 300 ms server time on staging with 2,000-student tenant; ≤ 15 queries per page; initial JS for app shell < 200 KB gzipped; public home LCP < 2.5 s |
| Accessibility | axe-core automated scan: no critical violations |
| Animations | Smooth at 60 fps on a mid-range Android (manual), reduced-motion respected |
| Errors | No console errors; graceful messages for 403/404/419/423/500; unconfigured integrations show configuration message |

## 6. Phase sign-off checklist

A phase is complete only when:
- [ ] All automated suites green in CI.
- [ ] E2E journeys for the phase pass on staging at 3 widths.
- [ ] Tenant isolation & permission tests updated for new routes.
- [ ] Every new button/form/table/export verified to hit real data.
- [ ] Docs updated; migrations reversible; seeders updated.
- [ ] Code pushed to GitHub (SHA recorded), staging deployed.
- [ ] Completion report delivered, including known limitations.

## 7. Bug handling

Severity: **Critical** (data leak, money error, data loss) → fix immediately, blocks phase · **High** (feature broken) → fix before sign-off · **Medium/Low** → fix or list in report under known limitations. Every fixed bug gets a regression test.
