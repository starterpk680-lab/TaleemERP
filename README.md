# TaleemERP

TaleemERP is a mobile-friendly, multi-tenant school management SaaS built with PHP 8.1+ and MariaDB/MySQL. The PHP application is the production app; `server.js` and `package.json` provide a Node deployment entry point for platforms that also make PHP CLI available.

## Included in this rebuild

- Public product site and school application form
- Browser-based one-time installer and Super Admin setup
- Super Admin console for applications, institutions, plans, subscriptions, audit history, and platform appearance
- Institution workspaces for students, classes, attendance, fee invoices and collections, staff, exams and marks, expenses, reports, team access, school settings, and subscriptions
- Role-aware access controls, tenant-scoped queries, CSRF protection, prepared statements, password hashing, and audit events
- Responsive layout with the selected warm ivory and forest-green palette; admins can adjust sans-serif fonts, size, heading weight, and accent colour

## Deploy to shared hosting

1. Use a PHP hosting plan with PHP 8.1+, PDO MySQL, and MariaDB/MySQL. A Node-only runtime cannot execute the PHP application; the Node adapter returns a clear 501 message for PHP pages if no PHP runtime is available.
2. Create an empty MariaDB/MySQL database and a database user in your hosting control panel.
3. Upload this repository's files to the domain's document root. Point the domain at this folder.
4. Visit `https://your-domain.example/install.php` and enter the database and initial Super Admin details. Use a strong password of at least 12 characters.
5. Sign in, review school applications, and configure the platform. The installer creates Starter, Growth, and Network plans.
6. Remove `install.php` after setup. Keep `config.php` backed up securely; the web server rules deny direct requests to it.
7. Enable HTTPS before using real student or staff data. Schedule database and uploaded-file backups with your hosting provider.

## Local preview

From this directory, run `php -S 127.0.0.1:8082 -t .` and visit `http://127.0.0.1:8082/install.php`. A working MariaDB/MySQL database is required to complete installation and use authenticated screens. PHP must have PDO MySQL enabled.

## Important first-version boundary

Subscription collection is managed through school applications, plans, trial periods, manual approval, suspension, and extension. A payment gateway is not configured. The app does not include a parent/student portal, payroll processing, or automated email/SMS delivery in this first rebuild. Connect and validate a production database, HTTPS, backups, and payment provider before launching to schools.
