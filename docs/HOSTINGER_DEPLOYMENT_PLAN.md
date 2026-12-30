# TaleemERP — Hostinger Deployment Plan

> Phase 0 planning document · Target: Hostinger **Unlimited** web hosting (shared)

## 1. Compatibility summary

**Hostinger's AI assistant checked the live account (9 Dec 2026) and recommended exactly this design:** Laravel 13 + MariaDB + a static React/Vite/Tailwind frontend, with short background jobs run by cron and email sent over SMTP. It advised against relying on WebSockets, Redis, persistent queue workers or Docker on this plan; none of these are in our design.

| Requirement | Needed for | Hostinger answer | Our handling |
|---|---|---|---|
| PHP 8.3 / 8.4 | Laravel 13 | ✅ Both selectable | Use **PHP 8.3** in production, local and CI; test the full dependency set before go-live (no official "Laravel 13 certification" from Hostinger). |
| PHP extensions (mbstring, intl, gd, zip, bcmath, pdo_mysql, fileinfo, openssl, curl, xml, exif) | Laravel, mPDF, images, Excel | ✅ Required extensions enabled | Verify `imagick` in Phase 1; GD is enough if missing. |
| Database | Data | ✅ **MariaDB**, **3,072 MB cap per database** | Target MariaDB (CI runs on MariaDB); database size strategy in §8. |
| Web root | Security | ⚠️ `public_html` is the site root; custom document-root override not confirmed | App code outside `public_html`; Laravel `public/` contents deployed into `public_html` (§3). |
| Node.js / Next.js / Express | — | ⚠️ Usable but shares CPU/memory/process limits; no persistent workers, custom ports, Docker or inbound WebSockets | **Node used only to build assets**; not used at runtime. |
| React / Vite / Tailwind static builds | Frontend | ✅ Can deploy from GitHub | Built in GitHub Actions, uploaded as static files. |
| Redis / Memcached | Cache, queue | ❌ Avoid | `file` cache, `database` queue. |
| WebSockets / real-time | Live notifications | ❌ Not supported | Light polling (e.g. notification bell every 60 s, only while tab visible). |
| Persistent queue workers | Background jobs | ❌ Not supported | Cron → `schedule:run` → `queue:work --stop-when-empty --max-time=50`. Jobs kept short and chunked. |
| Outbound HTTPS / incoming webhooks | SMS gateways, Twilio, delivery reports | ✅ Regular HTTPS webhooks supported | Laravel webhook routes, signed/secret-protected. |
| Email | Notifications | ⚠️ Mailbox SMTP: **1,000 emails/day per mailbox**. PHP `mail()`: only **10/min, 100/day** | **Always SMTP**, never PHP `mail()`; queued and throttled (§9). |
| SSH, Composer, Git, 1-minute cron, symlinks, `exec`, PHP limits | Deployment, scheduler | ❔ Not shown in the summary received | Confirm from Hostinger's item-by-item list (see §10). Fallbacks: SFTP upload with `vendor/` included; 5-minute cron; controller-served uploads. |
| SSL | HTTPS | ✅ Free | — |

**When to move to a VPS** (per Hostinger and our own plan): real-time WebSockets, Redis, persistent workers, a database larger than the cap, or high sustained concurrency. The code needs no rewrite for this — only `.env` changes (cache/queue → Redis, workers → Supervisor).

## 2. Prompt for the Hostinger AI assistant (Kodee)

Copy and send this as-is, then paste the reply back to me:

```
Hi, I'm on the Hostinger Unlimited (Business) web hosting plan. I'm building a multi-tenant school management SaaS and want to choose the best tech stack for my plan. For each item answer "Supported", "Not supported" or "Supported with limits" (give the limit):

LANGUAGES & FRAMEWORKS
1. PHP — which versions can I select (8.3, 8.4)? Laravel 13 supported?
2. PHP extensions: mbstring, intl, gd, imagick, zip, bcmath, pdo_mysql, fileinfo, openssl, curl, xml, exif
3. Node.js — which versions? How many Node apps on my plan?
4. Next.js (full app with server-side rendering and API routes) — can it run 24/7 on my plan? Memory/process limits?
5. React / Vite / Tailwind CSS static builds — can Hostinger build them from GitHub automatically?
6. Express.js API server running permanently?
7. Can a PHP (Laravel) site and a Node.js app run together on the same domain (e.g. one on a subdomain)?
8. Python, WebSockets, or any other runtime?

DATABASE & SERVER
9. MySQL or MariaDB version, max databases, max size per database?
10. Redis or Memcached?
11. SSH, Composer, Git deploy from GitHub
12. Cron jobs every 1 minute?
13. Symlinks ("php artisan storage:link"); exec / proc_open allowed?
14. memory_limit, max_execution_time, upload_max_filesize — can I raise them?
15. Can I set the domain's document root to a /public folder?

EXTERNAL APIs & EMAIL
16. Outbound HTTPS calls from PHP and Node.js to external APIs (Twilio SMS/WhatsApp, Pakistani SMS gateways, payment APIs) — allowed? Any blocked ports?
17. Incoming webhooks (e.g. Twilio delivery reports) — supported?
18. SMTP email sending limits per hour/day

LIMITS
19. Free SSL, backups, CPU / RAM / process / inode limits

Finally: for this kind of app, would you recommend Laravel (PHP) or Next.js (Node.js) on my plan, and why?
Thank you.
```

## 3. Server layout

```
/home/uXXXX/
├── domains/yourdomain.store/
│   ├── taleemerp/              # application (outside web root)
│   │   ├── app/ bootstrap/ config/ database/ routes/ storage/ vendor/ …
│   │   └── .env                # secrets, chmod 600, never in Git
│   └── public_html/            # web root = contents of Laravel's public/ folder only
│       ├── index.php           # bootstraps ../taleemerp
│       ├── .htaccess  build/  favicon.ico  robots.txt
│       └── media/              # (only if symlinks are blocked: nothing here; uploads served by controller)
```
Confirmed by Hostinger: `public_html` is the website root and a custom document root could not be confirmed. So the deploy copies the contents of `public/` into `public_html/`, and `public_html/index.php` is adjusted to load `../taleemerp/vendor/autoload.php` and `../taleemerp/bootstrap/app.php`. Laravel's `public_path()` is rebound to `public_html` in `bootstrap/app.php`. The application code, `.env`, `storage/` and `vendor/` are never inside the web root.

## 4. Environments

| Env | URL | Branch | Notes |
|---|---|---|---|
| Local | `taleemerp.test` | feature branches | Docker or Laravel Herd |
| Staging | `staging.yourdomain.store` | `develop` | Separate DB, `APP_DEBUG=false`, noindex |
| Production | `yourdomain.store` | `main` (tagged releases) | |

## 5. Deployment pipeline (GitHub Actions)

```
push to develop/main
  ├─ CI job: composer install, npm ci, pint --test, eslint, tsc, phpunit (MariaDB service, same major version as Hostinger), npm run build
  └─ Deploy job (if CI green):
       1. composer install --no-dev --optimize-autoloader
       2. npm run build  → public/build (hashed filenames)
       3. Pack artefact (excluding .env, storage contents, node_modules, tests)
       4. Upload via SSH/rsync (or SFTP if no SSH) to releases/<timestamp>
       5. Link shared storage/.env into the release; sync release's public/ contents into public_html/
       6. php artisan down --render=maintenance (only if migrations pending)
       7. php artisan migrate --force
       8. php artisan optimize (config/route/view/event cache)
       9. Switch `current` → new release (atomic rename/symlink); fallback: overwrite in place
      10. php artisan up ; hit /up health check ; on failure roll back to previous release
```
Secrets (SSH key, host, paths) live in **GitHub Actions encrypted secrets** only.

**Cron (hPanel)**: `* * * * * /usr/bin/php /home/uXXXX/domains/yourdomain.store/taleemerp/artisan schedule:run >> /dev/null 2>&1`

**Backups**: Hostinger daily backups + app-level nightly `mysqldump` (gzip) to `storage/app/backups` (kept 14 days) + weekly off-site copy (e.g. Google Drive/S3, configurable). Restore drill in Phase 12.

## 6. GitHub repository replacement strategy

Runs at the start of Phase 1, only after approval and once push access is granted.

1. Clone the repository; audit (fills `SYSTEM_ARCHITECTURE.md §12`). Scan history for leaked secrets (gitleaks); if found, report and advise rotation.
2. **Preserve history**: create tag `legacy-final` and branch `legacy/main-backup` at the current `main` HEAD; push both. Also attach a zip of the old code to a GitHub Release "Legacy backup".
3. Create branch `rebuild/v1` from `main`.
4. In one commit, remove old application files (`chore: remove legacy application (preserved in legacy-final)`).
5. Scaffold the new application in following commits (`feat(core): laravel 13 skeleton…`, etc.), Conventional Commits style.
6. At the end of Phase 1, open a PR `rebuild/v1 → main`, merge after the phase report; `develop` branch created for ongoing work.
7. Protect `main` (require CI green). Never commit `.env`, tokens or passwords; `.gitignore` and a pre-commit secret scan enforce this.

Push status is reported truthfully in each completion report (commit SHA, files changed, push result).

## 7. Production checklist

- `APP_ENV=production`, `APP_DEBUG=false`, strong `APP_KEY`, `SESSION_SECURE_COOKIE=true`, HTTPS forced, HSTS.
- `.env` permissions 600; `storage/` and `bootstrap/cache` writable (755/775), nothing else writable.
- `.htaccess`: deny dotfiles, disable directory listing, gzip/brotli, long cache headers for `/build/*` (hashed) and branding assets with `?v=`.
- OPcache enabled (default on Hostinger).
- Mail SPF/DKIM/DMARC records set for the domain.
- Error monitoring: Laravel log channel `daily` + optional Sentry free tier.
- Upgrade path: if load grows, move to Hostinger Cloud/VPS with no code changes (switch cache/queue to Redis via `.env`).

## 8. Database size strategy (3,072 MB cap per database)

A typical 500-student school is expected to use roughly 30–80 MB of database space per year (attendance and audit logs are the largest tables). The cap is therefore enough for the first stage of the business, but it must be managed from day one.

| Measure | Detail |
|---|---|
| No files in the database | Photos, receipts, documents and PDFs live on disk; the DB stores only paths/metadata. |
| Separate log database | `audit_logs`, `messages` (outbox), `activity_feed`, `login_attempts` and `jobs`/`failed_jobs` go into a **second MariaDB database** (`taleemerp_logs`) via a separate Laravel connection. Core business data keeps the full 3 GB. |
| Compact data types | Attendance status as `TINYINT`, dates as `DATE`, no unnecessary `TEXT`/JSON on high-volume tables. |
| Pruning | Sessions and cache in files (not DB); `jobs` cleared on success; failed jobs kept 30 days; login attempts 90 days; outbox bodies trimmed after 12 months; audit logs archived to compressed files after 2 years. |
| Monitoring | Daily job records database size and per-tenant row counts in Super Admin → Platform Health; email alert at **70%** and **85%** of the cap. |
| Growth path | When the main DB passes ~70%: (1) move to Hostinger Cloud/VPS (no cap), or (2) shard by placing new tenants in an additional database — the tenancy layer keeps a `db_connection` field on `institutions` reserved for this. |

## 9. Email strategy

- Laravel mail driver: **SMTP** through a Hostinger mailbox (e.g. `no-reply@yourdomain.store`). PHP `mail()`/`sendmail` is disabled in config because it is capped at 10/min and 100/day.
- All mail is queued and rate-limited to stay under **1,000/day per mailbox**; overflow waits for the next day's quota with a warning to Super Admin.
- Volume is low by design: emails go to admins and staff (approvals, password resets, subscription notices, receipts on request). Parents are reached by SMS.
- If volume grows: add a second mailbox for bulk notices, or plug in a transactional email service (e.g. Brevo, Amazon SES) by changing `.env` only.

## 10. Still to confirm with Hostinger

The summary received did not include these items. They have safe fallbacks, but the answers decide the deployment method:

1. SSH access and Composer availability.
2. Cron frequency: is every 1 minute allowed?
3. Symlinks (`php artisan storage:link`) and whether `exec`/`proc_open` are disabled.
4. `memory_limit`, `max_execution_time`, `upload_max_filesize` values and whether they can be raised.
5. MariaDB exact version.
