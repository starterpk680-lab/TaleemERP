# API Documentation (`/api/v1`)

> **Base URL:** `https://yourdomain.store/api/v1`  
> **Auth:** Bearer Token (Laravel Sanctum) + Server-Side Tenant & Subscription Middleware  

---

## 1. Public & Branding Endpoints
- `GET /public/branding` — Returns centralized `platform_name`, `tagline`, `logo_url` (with `?v=<logo_version>` cache-buster), `favicon_url`.
- `GET /public/cms` — Returns dynamic homepage sections, stats, testimonials, FAQs.
- `GET /public/plans` — Returns plan names, limits, and features (**no public prices**; quote-based).
- `POST /public/applications` — Submits an institution registration application (validates unique slug).

## 2. Authentication Endpoints
- `POST /auth/login` — Email/username + password login (supports `remember_me`).
- `POST /auth/forgot-password` — Sends 6-digit OTP via Authenticated SMTP.
- `POST /auth/verify-otp` — Verifies 6-digit OTP code.
- `POST /auth/reset-password` — Sets new password after OTP verification.
- `GET /auth/me` — Returns authenticated user, role, permissions, institution, branches, and subscription status.
- `POST /auth/logout` — Revokes current session token.

## 3. Super Admin Endpoints (`/super-admin/*`, Role: `super_admin`)
- `GET /super-admin/branding` & `POST /super-admin/branding` — View/upload/replace platform logo, favicon, and name.
- `GET /super-admin/applications` — List institution applications.
- `POST /super-admin/applications/{id}/approve` — Approves application, creates institution + owner + main branch, and activates **7-day free trial**.
- `POST /super-admin/applications/{id}/reject` — Rejects application with reason.
- `GET /super-admin/institutions` & `PATCH /super-admin/institutions/{id}/status` — Manage institutions.
- `GET /super-admin/payments` & `POST /super-admin/payments/{id}/verify` — Approve/reject manual JazzCash/Easypaisa/Bank Transfer payments and renew subscription.

## 4. Tenant Endpoints (`/app/{slug}/*`, Middleware: `Auth + Tenant + SubscriptionGuard`)
- `GET /app/{slug}/dashboard` — Branch-scoped or consolidated KPIs + trial/grace countdown.
- `GET /app/{slug}/branches` & `POST /app/{slug}/branches` — Multi-branch management.
- `POST /app/{slug}/subscription/payments` — Submit manual renewal payment (allowed even in `read_only` mode).
