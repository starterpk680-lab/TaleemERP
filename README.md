# TaleemERP

TaleemERP is a mobile-friendly, multi-tenant school management SaaS built on Node.js 22, Express, and MariaDB/MySQL.

## Included in this rebuild

- Public product site and school application form
- Browser-based one-time installer and Super Admin setup
- Super Admin console for applications, institutions, plans, trial subscriptions, access suspension, and platform appearance
- Institution workspaces for students, classes, attendance, fee invoices and collections, staff, exam setup, expenses, reports, team access, school settings, and subscriptions
- Role-aware routes, tenant-scoped queries, CSRF protection, prepared SQL queries, password hashing, and server-side sessions stored in MariaDB
- Responsive layout with the selected warm ivory and forest-green palette; admins can adjust sans-serif fonts, size, heading weight, and accent colour

## Deploy to shared hosting

1. Create a MariaDB/MySQL database and database user in Hostinger.
2. In the Node.js app settings, select Node 22, `main`, and the repository root as the app directory. Use `npm install` for install and `npm start` for startup.
3. Add these environment variables in Hostinger: `DB_HOST`, `DB_PORT` (usually 3306), `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `SESSION_SECRET` (a long random value), and `NODE_ENV=production`.
4. Deploy/restart the app, then visit `https://your-domain.example/setup` to check the database connection and create the first Super Admin account.
5. Sign in, review school applications, and configure the platform. The app creates the Starter, Growth, and Network plans on first startup.
6. Enable HTTPS before using real student or staff data. Schedule database backups with your hosting provider.

## Local preview

From this directory, run `npm install` followed by `npm start` and visit `http://localhost:3000`. A working MariaDB/MySQL database is required to create the Super Admin and use authenticated school screens. Without database environment variables, the public product pages remain available and `/setup` explains the missing configuration.

## Important first-version boundary

Subscription trials and access are managed through school applications, manual approval, suspension, and extension. The app does not process subscription payments and does not yet include parent/student portals, payroll, exam mark entry, or automated email/SMS delivery. Connect and validate a production database and HTTPS before loading real student or staff records.
