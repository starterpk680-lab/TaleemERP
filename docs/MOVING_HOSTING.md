# Moving TaleemERP to a new host or a new domain

Your schools' data lives in three places, and a move only has to carry those three:

1. **The database**: students, fees, everything typed into the app.
2. **Uploaded files**: photos, documents and logos, kept in `storage/app`.
3. **The `.env` file**: your secret key and settings. Keep the same `APP_KEY`, or saved passwords for SMS gateways and similar settings stop working.

The code itself always comes fresh from GitHub, so it never needs copying.

## Before choosing a new host: what to check

| Must have | Why |
|---|---|
| **PHP 8.3 or newer** with `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `fileinfo` | Laravel 13 needs it |
| **MySQL 8 or MariaDB 10.6+** (one database is enough; two is better) | School data |
| **SSH access** and **Git** | Updates and the move scripts run over SSH |
| **Cron jobs every minute** | SMS, reminders, late fees, backups, auto-update |
| **Free SSL (HTTPS)** | Logins must be encrypted |
| **Composer** available (or it can be installed in your home folder) | Installs PHP libraries |
| Enough disk (5 GB+ to start) and daily backups by the host | Growth and safety |
| Server location close to Pakistan (Singapore, India, UAE, Europe) | Speed for users |

Nice to have: email accounts (SMTP) on the same plan; Node.js is **not** needed, because GitHub builds the assets.

## Move in 4 steps

### Step 1: on the OLD server, make one move file

```bash
bash ~/taleemerp/deploy/export-site.sh
```

This puts the site in maintenance mode for a minute, then creates **one file**, `~/taleemerp-move-<date>.tar.gz`, containing the database, uploaded files and `.env`. Download it to your computer (hPanel File Manager or `scp`).

> The file contains passwords and children's data. Keep it private and delete it from both servers once the move is done.

### Step 2: on the NEW server, install the code

1. Create the database (and optionally a second one for logs) in the new host's panel.
2. Follow [DEPLOYMENT.md](DEPLOYMENT.md) steps 2, 3 and 5: turn on SSH, `git clone` the `release` branch into `~/taleemerp`, and connect `public_html`. **Skip step 4**, because `.env` comes from the move file.
3. Upload the move file to your home folder on the new server.

### Step 3: on the NEW server, restore everything

```bash
bash ~/taleemerp/deploy/import-site.sh ~/taleemerp-move-<date>.tar.gz
```

The first run copies your old `.env` and stops. Open it (`nano ~/taleemerp/.env`) and change only:

- `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`: the new database;
- `LOG_DB_*`: the new logs database, if you made one;
- `APP_URL`: only if the domain changes;
- `MAIL_*`: if your email moves with the host.

Then run the **same command again**. It restores the database and files, applies migrations and caches. Add the every-minute cron jobs (DEPLOYMENT.md §7, and the auto-update job).

### Step 4: point the domain to the new server

Test first: open the site through the new host's temporary/preview URL, or add the new IP to your computer's hosts file. Sign in, open a few students and receipts, and check **Admin → System status**.

Then, at your **domain registrar**, change the DNS **A record** (or the nameservers) to the new host. Visitors move over within a few minutes to 24 hours. Turn on SSL on the new host as soon as the domain points there.

Keep the old hosting running (in maintenance mode: `php artisan down`) for a week, then cancel it.

## Moving only the domain (same host)

1. Add the new domain in the hosting panel and turn on SSL.
2. Set `APP_URL=https://newdomain.pk` in `.env`, then `php artisan optimize`.
3. Copy the public files into the new domain's `public_html`: run `bash ~/taleemerp/deploy/update.sh`, which finds the folder from `APP_URL`.
4. Redirect the old domain to the new one (panel → Redirects, 301) so old links and parent bookmarks keep working.
5. Update the cron job paths if they contain the domain, and resubmit the sitemap in Google Search Console.

School web addresses stay the same apart from the domain (`/app/{school}`), so schools only need the new domain.

## Moving the domain to a different registrar

This changes who you pay for the name, not where the site runs.

1. At the old registrar, unlock the domain and get the **transfer (EPP/auth) code**. The domain must be more than 60 days old.
2. Start the transfer at the new registrar with that code and approve the confirmation email.
3. Before starting, write down the current DNS records (A, MX for email, TXT). Copy them to the new registrar if the nameservers change.

The site keeps working during a registrar transfer as long as the DNS records stay the same.

## Checklist after any move

- [ ] Sign in as Super Admin and as one school; open a receipt PDF and a student photo.
- [ ] System status: everything OK (cron may take 2 minutes).
- [ ] Settings → Send test email works.
- [ ] Each school's SMS gateway still sends. If a gateway calls back into TaleemERP, give it the new address.
- [ ] Uptime monitor URL updated to the new domain.
- [ ] Delete the move file from both servers and your Downloads folder once you keep a safe copy.
