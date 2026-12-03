# Hostinger Deployment Guide (`trafiloop.org`)

> **Target Environment:** Hostinger Unlimited Web Hosting (`trafiloop.org`) — PHP 8.3, MariaDB 10.5, Composer 2, Cron Jobs, Business Starter Email SMTP (1,000/day per mailbox).

---

## 1. Backend Deployment (`backend/` -> `~/erp-api/`)
1. Upload `backend/` to `~/erp-api/` (outside `public_html/`).
2. In Hostinger hPanel, enable SSH (or use File Manager + Composer 2) and run:
   ```bash
   cd ~/erp-api
   composer install --no-dev --optimize-autoloader
   cp .env.example .env
   php artisan key:generate
   ```
3. Configure `.env` with your Hostinger **MariaDB 10.5** credentials and **Business Starter Email SMTP** (`smtp.hostinger.com`, port `465`, `ssl`).
4. Run migrations, seeders, and storage link:
   ```bash
   php artisan migrate --force
   php artisan db:seed --force
   php artisan storage:link
   php artisan test
   ```
5. Symlink `~/erp-api/public` routes (`/api` and `/storage`) into `public_html/`.

## 2. Frontend Deployment (`frontend/dist/` -> `public_html/`)
1. Build static assets (`npm run build` — uses `@rollup/wasm-node` cleanly on Windows or Linux CI).
2. Upload `frontend/dist/*` (including `.htaccess`) to `public_html/`.

## 3. Hostinger Cron Jobs (Required)
- **Every Minute (`* * * * *`):**
  `php /home/<user>/erp-api/artisan schedule:run >> /dev/null 2>&1`
- **Every Minute Queue Flush (`* * * * *`):**
  `php /home/<user>/erp-api/artisan queue:work --stop-when-empty >> /dev/null 2>&1`
