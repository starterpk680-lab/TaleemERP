# Module Structure — Frontend & Backend Architecture

## 1. Repository Layout
```text
d:\School Management\
├── docs/                  # 10 living project management & architecture documents
├── backend/               # Laravel 11 (PHP 8.3) + MariaDB 10.5 REST API
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/
│   │   │   │   ├── Public/        # Branding, CMS, Plans (no prices), Applications
│   │   │   │   ├── Auth/          # Login, OTP, Reset Password, Sessions
│   │   │   │   ├── SuperAdmin/    # Institutions, Applications, Payments, Branding, CMS
│   │   │   │   └── Tenant/        # Institution, Branch, Student, Staff, Fee, Payroll, Exams
│   │   │   └── Middleware/        # TenantContext, SubscriptionGuard, PermissionGuard, BranchContext
│   │   ├── Models/                # TenantScoped base model + domain models
│   │   └── Services/              # BrandingService, SubscriptionLifecycleService, AuditLogService
│   ├── database/
│   │   ├── migrations/            # MariaDB 10.5 compatible migrations
│   │   └── seeders/               # Default roles, permissions, branding, sample plans
│   ├── routes/
│   │   ├── api.php                # Versioned /api/v1/* routes
│   │   └── console.php            # Cron-scheduled trial/grace/expiry & backup tasks
│   └── tests/Feature/             # Auth, TenantIsolation, SubscriptionLifecycle, Branding tests
└── frontend/              # React 18 + TypeScript + Vite + Tailwind + Framer Motion + TanStack Query
    └── src/
        ├── api/                   # Typed Axios client + TanStack Query hooks
        ├── components/
        │   ├── ui/                # Button, Modal, Drawer, DataTable, Toast, Skeleton, BrandLogo
        │   ├── layout/            # PublicLayout, SuperAdminLayout, PortalLayout, SplitAuthLayout
        │   └── motion/            # Reduced-motion-aware Framer Motion wrappers
        ├── context/               # BrandingContext, AuthContext, TenantBranchContext
        ├── pages/
        │   ├── public/            # Marketing site, Quote Pricing, Register Institution
        │   ├── auth/              # Login, Forgot Password, 6-Digit OTP, Reset Password
        │   ├── super-admin/       # 18 Super Admin tabs
        │   ├── institution/       # Institution ERP modules
        │   ├── parent/            # 14 Parent Portal tabs
        │   └── student/           # 13 Student Portal tabs
        └── utils/                 # Currency (PKR), date, slug, and validation helpers
```
