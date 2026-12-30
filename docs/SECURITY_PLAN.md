# TaleemERP — Security Plan

> Phase 0 planning document · Baseline: OWASP Top 10 (2021/2025) and OWASP ASVS Level 2 where practical.

## 1. Assets & threats

| Asset | Main threats |
|---|---|
| Student & guardian personal data (names, B-Form, phones, addresses, medical notes) | Cross-tenant leakage, unauthorised staff access, scraping |
| Financial records (fees, salaries, subscription payments) | Tampering, silent edits, fraud by insiders |
| Accounts (Super Admin, owners) | Credential stuffing, phishing, session theft |
| Platform configuration (plans, appearance, CMS) | Defacement via compromised Super Admin |
| Uploaded files | Malware upload, path traversal, direct URL access |

## 2. Controls by area

### 2.1 Tenant isolation (highest priority)
- Global `TenantScope` on every tenant model; auto-fill `institution_id`; exception if missing context.
- Tenant derived from the authenticated user, **never** from request input; URL slug must match the user's institution (404 otherwise).
- Tenant-aware `exists` validation for every foreign key; route-model binding through scope.
- Queued jobs carry and restore tenant context.
- Automated isolation test suite runs on every CI build (see `TESTING_STRATEGY.md §4`).

### 2.2 Authentication
- Passwords hashed with **Argon2id** (bcrypt fallback), min 8 chars, breached-password check (HIBP k-anonymity) optional.
- Login rate limiting (per email+IP and per IP), progressive delays, lockout notifications; generic error text.
- Session: database driver, `HttpOnly`, `Secure`, `SameSite=Lax` cookies, ID regeneration on login/privilege change, idle timeout, logout everywhere.
- Optional TOTP 2FA; recommended for Super Admin/Owners.
- Password reset tokens hashed, single use, 60-minute expiry. No passwords sent by email/SMS — set-password links only.
- Super Admin area under `/admin` with separate middleware group; optional IP allow-list via `.env`.

### 2.3 Authorization
- Middleware (`permission:`, `module:`, `subscription`) + Policies + service-level checks for sensitive operations.
- Read-only enforcement during grace both in middleware and in services.
- Field-level filtering of sensitive attributes in API Resources.
- Impersonation restricted to Super Admin, fully audited, visible banner.

### 2.4 Input / output
- **SQL injection**: Eloquent/Query Builder bindings only; raw SQL forbidden except reviewed, parameterised report queries.
- **XSS**: React escapes by default; Blade `{{ }}`; `dangerouslySetInnerHTML` only for rich text sanitised server-side with HTML Purifier (allow-list tags) — applies to CMS content, question papers, notices, certificates.
- **CSRF**: Laravel token on all state-changing requests (Inertia sends `X-XSRF-TOKEN`).
- Validation: Form Requests for every endpoint (types, lengths, enums, tenant-aware exists); phone normalisation; money as decimal strings.
- Mass-assignment protection: explicit `$fillable`; `institution_id`, `created_by`, status fields never fillable from requests.

### 2.5 File uploads
- Allow-list per purpose (images: jpg/png/webp; documents: pdf, jpg, png; imports: csv/xlsx).
- Validate real MIME (finfo) and extension; size limits (images 2 MB, docs 5 MB, imports 10 MB; configurable); images re-encoded (strips EXIF/payloads).
- Stored outside web root in `storage/app/private/tenants/{id}/…` with random names; served through authorised controller with `Content-Disposition` and `X-Content-Type-Options: nosniff`; signed temporary URLs for previews.
- Plan storage quota enforced.
- SVG uploads disallowed (except Super Admin logo, sanitised).

### 2.6 Financial integrity
- DB transactions with row locks for fee collection, payroll payments, sequence numbers, subscription approvals.
- Append-only ledgers: payments and salary payments are reversed, never edited or deleted; invoices cancelled with reason.
- Every financial action writes `audit_logs` (old/new values, user, IP).
- Duplicate protection via unique constraints (monthly invoice per student/period, payroll per period).
- Daily reconciliation check job (invoice balances = items − allocations) alerts on mismatch.

### 2.7 HTTP & infrastructure
- HTTPS only, HSTS, secure headers: `Content-Security-Policy` (self + nonce; no third-party scripts by default), `X-Frame-Options: DENY` (preview iframe same-origin exception), `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`.
- Rate limiting: public forms (register, quote, contact) 5/min/IP + honeypot + optional Cloudflare Turnstile; API widgets 60/min/user; exports 10/min/user.
- `APP_DEBUG=false` in production; custom error pages; no stack traces to users.
- Secrets only in `.env` (600) and GitHub encrypted secrets; messaging provider credentials encrypted at rest (Laravel `encrypted` cast).
- Dependencies: `composer audit` and `npm audit` in CI; Dependabot alerts.
- Webhooks (SMS delivery reports): signed (HMAC) or secret token, idempotent.

### 2.8 Privacy & data handling
- Collect only needed fields; medical notes and salaries restricted by permission.
- Data export for an institution (owner request) and documented deletion procedure on contract end (manual, Super Admin, with confirmation) — never automatic on expiry.
- Logs exclude passwords, tokens, full CNIC/B-Form (masked).
- Backups encrypted if stored off-site.

## 3. Audit logging

Logged: logins (success/failure), logouts, password changes, role/permission changes, impersonation, application approvals/rejections, subscription changes, payments (subscription & fee) and reversals, salary payments, locked-attendance edits, result publication, student fee changes, deletions/restores, exports of personal data. Viewable by Owner (`audit.view`) for their tenant and by Super Admin platform-wide. Retained ≥ 2 years.

## 4. Security testing

- Automated: tenant isolation suite, permission matrix tests (each role × each protected route), CSRF/validation tests, upload tests with malicious files.
- Static analysis: Larastan level 6+, ESLint security rules.
- Manual (Phase 12): OWASP checklist walk-through, IDOR attempts, privilege escalation attempts, session tests, header scan (securityheaders.com), dependency review.
- Any critical finding blocks the phase from being declared complete.

## 5. Phase 12 security review (10 Dec 2026)

OWASP Top 10 (2021) walk-through:

| Risk | Status |
|---|---|
| A01 Broken access control | Every tenant route has `auth`, `tenant`, `subscription` and a `permission:` check, and every admin route needs `platform` — enforced by `SecurityMatrixTest`, which reads the live route list (only home, login and the user's own notifications are exempt). Users without permissions and parent/student logins get 403/404 on every staff page; another school's owner gets 404. Tenant and branch global scopes plus `TenantRules::exists` validation cover IDOR (tenant isolation tests in every module suite). Tenant ID is never taken from the request. |
| A02 Cryptographic failures | HTTPS + HSTS in production, secure/HttpOnly/SameSite cookies, bcrypt passwords, webhook and calendar tokens compared with `hash_equals`. Backups stay in private storage and download only for Super Admins. |
| A03 Injection | Eloquent/query builder bindings everywhere; report sorting and search are client-side, report filters are validated and cast. Backup names are whitelisted by regex before touching the filesystem. |
| A04 Insecure design | Money is reversed, not deleted; locked attendance; audit log is append-only. |
| A05 Security misconfiguration | Security headers (nosniff, frame options, referrer, permissions policy, CSP `object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`); System status warns when debug is on or mail is not configured; directory listing off. |
| A06 Vulnerable components | `composer audit`: no advisories. `npm audit --omit=dev`: 0 vulnerabilities. Both run in CI. |
| A07 Identification & authentication | Login throttled (5 attempts, tested), forced password change for new logins, session regeneration on login, password reset tokens expire. |
| A08 Software & data integrity | Releases built by GitHub Actions from reviewed `main`; `update.sh` takes a backup before migrating. |
| A09 Logging & monitoring | Audit log for sign-ins, money, roles, impersonation, backups; System status shows errors, cron, queue and backup age; token-protected `/health/{token}` for uptime monitors. |
| A10 SSRF | Only outbound calls are to SMS/WhatsApp gateways configured by the school; no user-supplied URL fetching. |

Manual checks done: cross-tenant URL tampering (404), role escalation by URL (403), backup path traversal (`..%2F.env` → 404), login brute force (throttled), cookie flags and response headers inspected. No critical findings open.
