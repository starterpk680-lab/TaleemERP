# TaleemERP — Project Overview

> Phase 0 planning document · Status: **Awaiting owner approval** · Date: 9 December 2026

## 1. What TaleemERP is

TaleemERP is a **multi-tenant, subscription-based School & Academy Management SaaS** for smaller educational institutions in Pakistan: small and private schools, academies, coaching centres, tuition centres and institutes.

One installation serves many independent institutions. Each institution signs up through a public website, is reviewed and approved by the platform owner (Super Admin), gets a 7-day trial and then runs its whole operation inside its own isolated workspace at:

```
https://yourdomain.store/app/{institution-slug}
```

## 2. Product principles

| Principle | What it means in practice |
|---|---|
| **Real, not demo** | Every button, form, table, chart and export is backed by the database and the backend. No placeholder data in production dashboards. If an integration is not configured, the UI says so clearly. |
| **Built for small Pakistani institutions** | PKR currency, Pakistani phone formats (03xx / +923xx), B-Form / CNIC fields, JazzCash / Easypaisa / bank transfer, Urdu support in question papers, SMS first. No costly enterprise features as mandatory modules. |
| **Individual money, never assumed** | Every student has their own fee structure; every employee has their own salary. Class fees are only defaults. All changes are kept in history. |
| **Security at the backend** | Tenant isolation and permissions are enforced in queries and middleware — never only by hiding buttons. |
| **Fast on shared hosting** | Server-rendered marketing pages, a code-split React dashboard, paginated APIs, indexed queries and cached aggregates. |
| **Configurable look** | Typography, colours, logos and theme are controlled by Super Admin through design tokens, not hardcoded. |
| **Data is never deleted for non-payment** | Expiry → grace (read-only) → locked. Data is always preserved. |

## 3. Who uses it

| Actor | Where they work | Summary |
|---|---|---|
| Visitor | Public website | Reads about the product, requests a quote, applies to register. |
| Super Admin (platform owner) | `/admin` | Approves institutions, manages plans, subscriptions, payments, quotations, CMS, appearance, branding, platform reports. |
| Institution Admin / Owner | `/app/{slug}` | Runs the institution: settings, users, permissions, all modules. |
| Staff roles (Principal, Accountant, Admission Officer, Exam Controller, HR Manager, Librarian, Receptionist…) | `/app/{slug}` | Access only what their role and custom permissions allow. |
| Teacher / Class Teacher | `/app/{slug}` | Attendance, marks, homework, question papers, timetable. |
| Student | `/app/{slug}/portal` | Own profile, timetable, attendance, results, homework, fee status. |
| Parent / Guardian | `/app/{slug}/portal` | Linked children only: attendance, fees, receipts, results, homework, notices. |

## 4. Scope at a glance

**Platform (SaaS layer)**: public marketing website + CMS · institution registration applications · approval workflow · plans with limits and modules · trial / active / expiring / grace / locked / suspended lifecycle · manual payment verification (JazzCash, Easypaisa, bank) · quotation requests · appearance & typography settings with live preview · branding uploads · platform analytics.

**Institution (tenant layer)**: settings & branches · academic sessions, classes, sections, subjects, timetable · student admissions, profiles, documents, ID cards, promotion, transfer, withdrawal · student & staff attendance · fees (individual structures, generation, collection, receipts, discounts, late fees, installments) · expenses and financial reports · HR, salaries, payroll, leave · exams, marks, grading, positions, report cards · question paper editor with optional Urdu and PDF · communication (SMS, email, WhatsApp click-to-send, notices) · homework, library, certificates, inventory, events · student & parent portals · reports with graph/table switching and PDF/Excel/CSV export.

## 5. Recommended technology (summary)

Full reasoning is in `SYSTEM_ARCHITECTURE.md`.

| Layer | Choice | Why |
|---|---|---|
| Backend | **Laravel 13 (PHP 8.3+)** | Laravel 12.x is offered on Hostinger's Auto Installer and PHP is the native runtime of Hostinger shared hosting; mature auth, queues, validation, migrations. Laravel 13 needs PHP 8.3, which we will confirm with Hostinger. |
| Database | **MariaDB** (Hostinger-provided, confirmed) | Relational, transactions, foreign keys. Main data + a separate log database to stay within the 3 GB per-database cap. |
| Dashboard UI | **React + TypeScript via Inertia.js**, Vite build | Required for Recharts; Inertia keeps Laravel routing, sessions and CSRF — no separate API server. |
| Marketing site | **Laravel Blade** (server-rendered) + small JS islands | Best SEO and first-load speed; no Node process needed. |
| Styling | **Tailwind CSS + CSS variables (design tokens)** | Makes Super Admin appearance settings apply app-wide. |
| UI primitives | Radix UI (via shadcn/ui pattern), Motion (Framer Motion), Sonner toasts | Accessible, portal-based dropdowns/modals that never get clipped; smooth animations. |
| Charts | **Recharts** | As specified. |
| PDF | mPDF (server) + print-optimised HTML (browser) | mPDF handles Urdu/RTL shaping; browser print gives best Nastaliq rendering for question papers. |
| Background work | Laravel database queue + Hostinger cron | No Redis or daemons required. |

**Important:** Node.js is only used at **build time** (to compile the React assets). The live application runs on PHP + MariaDB. Hostinger's AI assistant reviewed the live Unlimited account and recommended this exact design (Laravel 13 + MariaDB + static React/Vite/Tailwind + cron jobs + SMTP). Node.js/Next.js would share the plan's process limits and is not needed.

## 6. Planning documents in this set

| File | Contents |
|---|---|
| `PROJECT_OVERVIEW.md` | This document. |
| `DEVELOPMENT_ROADMAP.md` | Phases 0–12, deliverables, dependencies, exit criteria. |
| `SYSTEM_ARCHITECTURE.md` | Stack, folder structure, multi-tenancy, request lifecycle, module communication, existing-repo audit. |
| `DATABASE_SCHEMA.md` | All tables, columns, keys, indexes, relationships. |
| `MODULES_AND_FEATURES.md` | Every module, its features, workflows and dependencies. |
| `USER_ROLES_AND_PERMISSIONS.md` | Roles, permission catalogue, default matrix, enforcement. |
| `UI_UX_GUIDELINES.md` | Design tokens, components, animation, mobile rules. |
| `HOSTINGER_DEPLOYMENT_PLAN.md` | Hosting checks, Hostinger AI prompt, deployment pipeline, GitHub replacement strategy. |
| `SECURITY_PLAN.md` | Threat model and controls. |
| `TESTING_STRATEGY.md` | Test levels, critical workflows, phase exit checks. |

## 7. Open items before Phase 1

1. **Repository access.** The repository `starterpk680-lab/TaleemERP` could not be read during Phase 0 (it is private and no GitHub account is linked to this session). The audit section in `SYSTEM_ARCHITECTURE.md §12` is pending. Required: link GitHub in claude.ai → Settings → Connectors (with push access for Phase 1), or attach a zip.
2. **Hostinger confirmation — mostly done.** Stack confirmed (PHP 8.3/8.4, MariaDB, SMTP, static frontend). Still to confirm: SSH/Composer, 1-minute cron, symlinks, PHP limits, MariaDB version (`HOSTINGER_DEPLOYMENT_PLAN.md §10`).
3. **Domain.** Confirm the production domain (placeholder: `yourdomain.store`).
4. **SMS provider.** Not needed until Phase 7; choose a Pakistani SMS gateway or the self-hosted Android gateway option then.
5. **Approval of this plan.** Reply "GO PHASE 1" when ready.
