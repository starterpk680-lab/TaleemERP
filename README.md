# TaleemERP

Multi-tenant school, academy and coaching-centre management SaaS for Pakistan.
Laravel 13 · Inertia 3 · React 19 · TypeScript · Tailwind CSS 4 · MariaDB.

## Status

**Phases 1–12 complete — ready for production launch.** See [`docs/DEVELOPMENT_ROADMAP.md`](docs/DEVELOPMENT_ROADMAP.md) for all phases and [`docs/CHANGELOG.md`](docs/CHANGELOG.md) for what each phase delivered.

Guides: [Owner & Super Admin manual](docs/ADMIN_MANUAL.md) · [School user guide](docs/USER_GUIDE.md) · [Launch checklist](docs/LAUNCH_CHECKLIST.md)

## Local development

Requirements: PHP 8.3+, Composer, Node 22+, MariaDB 10.6+.

```bash
composer install
npm install
cp .env.example .env     # set APP_ENV=local, APP_DEBUG=true and your DB credentials
php artisan key:generate
php artisan migrate --seed   # local/staging also seeds two demo schools
npm run build                # or `npm run dev` while editing
php artisan serve
```

Demo accounts (local/staging only, password `password`):

| Who | Where | Login |
|---|---|---|
| Super Admin | `/login` | `superadmin@taleemerp.test` |
| School owner | `/app/al-noor/login` or `/login` | `owner@alnoor.test` |
| Accountant (username) | `/app/al-noor/login` | `bilal` |
| Teacher (username) | `/app/al-noor/login` | `sana` |

## Tests

```bash
php artisan test   # needs a MariaDB database named taleemerp_test (see phpunit.xml)
```

## Deployment

Step-by-step Hostinger guide: [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md).

## Project layout

```
app/Core/           tenancy, permissions, audit, appearance tokens, files, numbering, phone
app/Http/           controllers & middleware (Admin, Tenant, Auth, Account)
app/Modules/        domain modules (grow phase by phase)
resources/js/       React pages, layouts and the UI kit (public/ = homepage scripts)
resources/views/public/  marketing homepage (sections/, mocks/, partials/)
app/Support/Marketing/   homepage copy (HomeContent)
routes/             web.php (public/auth), admin.php (/admin), tenant.php (/app/{slug})
docs/               architecture, schema, roadmap, security, testing, deployment
```
