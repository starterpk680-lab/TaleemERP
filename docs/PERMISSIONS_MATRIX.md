# Permissions Matrix & Subscription Access Rules

## 1. User Roles (10 Built-In + Custom Institution Roles)
1. **Super Admin:** Platform-wide control (Institutions, Applications, Plans, Payments, Branding, CMS, Support). Zero unauthorized access to modify tenant financial ledgers.
2. **Institution Owner:** Full control over their institution and all its branches, roles, billing submissions, and settings.
3. **Institution Admin:** Operational control across assigned branches/modules per owner-assigned permissions.
4. **Accountant:** Fee structures, invoices, fee collection, expenses, payroll processing, financial reports.
5. **HR Manager:** Employee registration, lifecycle statuses, salary structures, attendance, leave management.
6. **Teacher:** Assigned classes/batches, student attendance, homework, question bank, paper generation, marks entry.
7. **Receptionist:** Inquiries, student admission applications, registration forms, parent contact updates.
8. **Parent:** Read-only access to linked children's attendance, fees, invoices, timetable, homework, and results.
9. **Student:** Read-only access to own profile, classes, timetable, homework, study materials, exams, and results.
10. **Custom Staff:** Granular permissions configured by Institution Owner.

---

## 2. Subscription Lifecycle & Backend Enforcement Matrix

| Subscription State | Condition | Login | View / Export (`GET`) | Create / Edit / Delete / Financial (`POST/PUT/PATCH/DELETE`) | Renewal Payment Submission |
| :--- | :--- | :---: | :---: | :---: | :---: |
| **`trial`** | Approved by Super Admin; within 7 days | Allowed | Allowed | Allowed (within plan limits) | Allowed |
| **`active`** | Paid & verified; before `ends_at` | Allowed | Allowed | Allowed (within plan limits) | Allowed |
| **`grace_period`** | Expired; within 3-day grace window | Allowed | Allowed | Allowed (with persistent warning banner) | Allowed |
| **`read_only`** | Past 3-day grace period | Allowed | **Allowed** | **BLOCKED (`403 SUBSCRIPTION_READ_ONLY`)** | **Allowed** |
| **`suspended`** | Manually suspended by Super Admin | Blocked | Blocked | Blocked | Contact Support |

> **Security Rule:** All restrictions are enforced by backend API middleware (`SubscriptionGuard` + `PermissionGuard` + `TenantGuard`), never only in the frontend UI.
