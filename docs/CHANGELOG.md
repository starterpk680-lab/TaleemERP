# Changelog

## [1.0.1] - Appearance controls
### Added
- Super Admin typography controls for body and heading font, base size, heading weight, and line spacing, with a live preview and reset-to-defaults action.
- Persisted platform appearance settings through the branding API and MariaDB migration; the selected type tokens are applied application-wide.
- API errors are now surfaced when saving appearance settings instead of being treated as successful updates.

## [1.0.0] - Phase 8 (Production Launch Ready)
### Added
- Extended Operations (`library_books`, `book_issues`, `inventory_items`, `transport_routes`, `certificates`, `institution_notices`) with printable Certificate modal and Low Stock alerts.
- Comprehensive Reports & Exports (CSV/PDF) and 20-Tab Institution Settings (including Backup & Data Export).
- Hostinger deployment `.htaccess` configurations (`frontend/public/.htaccess` & `backend/public/.htaccess`) and updated `DEPLOYMENT_GUIDE.md` for `trafiloop.org`.

## [0.8.0] - Phase 7
### Added
- Conflict-aware Weekly Timetable, Homework & Submissions, 14-Tab Parent Portal, and 13-Tab Student Portal.

## [0.7.0] - Phase 6
### Added
- Examinations, Question Bank, and Bilingual (English LTR + Urdu RTL) A4 Paper Generator, Marks Entry & Merit Lists.

## [0.6.0] - Phase 5
### Added
- Fee Management & Immutable Financial Ledger, Monthly Payroll Snapshots, Advances/Loans, Printable Receipts & Salary Slips.

## [0.5.0] - Phase 4
### Added
- 7-Step Staff & Employee Onboarding, Lifecycle Management, 12-Tab Employee Profile, and Attendance & Leave Management.

## [0.4.0] - Phase 3
### Added
- Institution Workspace, Multi-Branch Switcher, Dual Academics, Custom Fields Builder, 7-Step Student Registration, and 13-Tab Student Profile.

## [0.3.0] - Phase 2
### Added
- Super Admin Control Panel (18 modules), Application Review + 7-day trial, Manual Payment Verification, Dynamic Branding, and 12-Section CMS Editor.

## [0.2.0] - Phase 1
### Added
- Public Marketing Website, Institution Registration, and Split-Screen Auth.

## [0.1.0] - Phase 0
### Added
- Project documentation suite, Laravel 11 + MariaDB 10.5 backend foundation, and React + Vite frontend foundation.
