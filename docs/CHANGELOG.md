# Changelog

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
