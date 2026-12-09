# Changelog

## Phase 1 — Foundation (9 Dec 2026)

- Laravel 13 + Inertia 3 + React 19 + TypeScript + Tailwind 4 application scaffold.
- Multi-tenancy core: tenant context, fail-closed tenant scope, `/app/{slug}` resolution, branch context, tenant-aware validation rules.
- Built-in role & permission system with tenant-scoped roles, per-user grant/deny overrides, module gating, 12 default role templates.
- Authentication: email sign-in, school sign-in by email/username/mobile, throttling, account status checks, forced password change, password reset, optional email verification, sign out other devices.
- Audit log (separate log connection, append-only), Pakistani phone normaliser, race-safe document numbering, secure file storage.
- Design-token engine (Super Admin appearance settings render to CSS variables), light/dark mode.
- UI kit, Super Admin dashboard, school dashboard, portal home, account settings, error pages, public home page.
- 69 automated tests on MariaDB; GitHub Actions CI and Hostinger deploy workflow.
