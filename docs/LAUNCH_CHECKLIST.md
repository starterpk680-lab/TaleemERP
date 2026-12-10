# Production launch checklist

Tick each item before taking paying schools. Details are in [DEPLOYMENT.md](DEPLOYMENT.md) and [ADMIN_MANUAL.md](ADMIN_MANUAL.md).

## Server and configuration

- [ ] Latest `main` deployed with `bash ~/taleemerp/deploy/update.sh`; **System status → Release** shows the expected commit.
- [ ] `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://taleemerp.store`, `SESSION_SECURE_COOKIE=true`; file permissions `600`.
- [ ] **Database password changed** (it was shared during development) and updated in `.env`, followed by `php artisan optimize`.
- [ ] `SUPER_ADMIN_PASSWORD` removed from `.env` after the first seed.
- [ ] HTTPS certificate active (hPanel → SSL) and `http://` redirects to `https://`.
- [ ] Cron job every minute: `/usr/bin/php ~/taleemerp/artisan schedule:run`. **System status → Cron** is OK within 2 minutes.
- [ ] Optional second database for logs configured (keeps the main database under the hosting cap).

## Email and contact

- [ ] SMTP set (`MAIL_*` in `.env`); **Settings → Send test email** arrives. System status no longer shows "log — emails are not sent".
- [ ] `CONTACT_EMAIL`, `CONTACT_PHONE`, `CONTACT_WHATSAPP` set to real numbers.
- [ ] Payment accounts filled in under **Settings** (JazzCash / Easypaisa / bank).

## Backups and monitoring

- [ ] **Back up now** on System status works; the file downloads and opens (gzip SQL).
- [ ] Restore drill done once on a staging copy (ADMIN_MANUAL §8).
- [ ] Off-site backup routine agreed (weekly download at minimum) and Hostinger backups enabled, including `storage/app`.
- [ ] `HEALTH_TOKEN` set and an external uptime monitor watches `/health/{token}` for `"status":"ok"`.

## Website and legal

- [ ] Website pages reviewed; no invented customer numbers, awards or testimonials.
- [ ] **Privacy policy** and **Terms of service** reviewed by a lawyer.
- [ ] Plans and prices on the pricing page match **Plans**.
- [ ] Search engines: production `robots.txt` allows the public site (automatic when `APP_ENV=production`); submit `https://taleemerp.store/sitemap.xml` to Google Search Console.

## Final smoke test (15 minutes)

- [ ] Register a test school from the public site → approve → owner sets password via email link.
- [ ] Owner: add a class, a student with guardian, generate an invoice, collect a fee, print the receipt.
- [ ] Mark attendance; open **Reports → Daily attendance** and export to Excel.
- [ ] Parent signs in with mobile number and sees the child, fee and attendance.
- [ ] Delete or suspend the test school afterwards.
