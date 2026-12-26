# Moving TaleemERP to a new host or a new domain

A move carries three things: the **database**, the **uploaded files** (photos, documents, logos) and the **`.env` settings file** (with your secret `APP_KEY`). The code is not copied: the new server gets it fresh from GitHub, and it keeps updating itself from GitHub after the move, the same as today.

Two scripts do the work:

| Where | Command | What it does |
|---|---|---|
| Old server | `bash ~/taleemerp/deploy/export-site.sh --final` | Makes **one move file** with the database, files, `.env`, the Firebase key and the apps for download. The old site stays closed. |
| New server | `bash install.sh` | Installs everything, asks only for the domain, the database details and the move file. |

Then `php artisan taleem:doctor` checks the new server and says, in plain words, what still needs fixing.

## What the new host must have

| Must have | Why |
|---|---|
| **PHP 8.3+** with `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `fileinfo`, `openssl`, `curl` | Laravel 13 |
| **MySQL 8 or MariaDB 10.6+** (one database is enough) | School data |
| **SSH access** with **git** | Installing and updating |
| **Cron jobs every minute** | SMS, reminders, backups, automatic updates |
| **Free SSL (HTTPS)** | Logins must be encrypted |
| 5 GB+ disk, server near Pakistan (Singapore, India, UAE, Europe) | Growth and speed |

Node.js is **not** needed (GitHub builds the website files). Composer is installed by the installer if missing.

## Move in 5 steps

### 1. Old server: make the move file

```bash
bash ~/taleemerp/deploy/export-site.sh --final
```

`--final` keeps the old site closed afterwards, so nothing entered there after the export gets lost. Without it, you get a practice copy and the site opens again. The move file also carries the Firebase key file and the apps for download, if you have them.

Download `~/taleemerp-move-<date>.tar.gz` to your computer, then upload it to the home folder of the new server (File Manager or `scp`).

> The move file holds passwords and children's data. Keep it private and delete it everywhere once the move is checked.

### 2. New server: prepare the panel (5 minutes)

1. Add the domain and choose **PHP 8.3**.
2. Create a **database** and its user. Note the name, user and password (don't send them to anyone).
3. Turn on **SSH**.

### 3. New server: run the installer

Over SSH:

```bash
curl -fsSL https://raw.githubusercontent.com/starterpk680-lab/TaleemERP/main/deploy/install.sh -o install.sh
bash install.sh
```

Answer its questions: the domain, the move file (`~/taleemerp-move-<date>.tar.gz`), and the database details. The password is typed hidden. It then:

- gets the code from GitHub and installs the PHP libraries;
- takes the old `.env` (same `APP_KEY`, mail, Firebase and SMS keys), and puts in the new domain and database. Folder paths from the old hosting account are changed to the new account's, and the Firebase key goes to `storage/firebase-key.json`;
- restores the database and files, applies updates and permissions;
- if the domain changed: keeps the old address working (see below) and changes saved links to the new domain;
- connects the website folder (`public_html`) and runs the doctor.

At the end it prints **two cron jobs**. Add them in the panel (Advanced → Cron Jobs): one every minute, one every 5 minutes (automatic updates).

The installer is safe to run again. If the database already has data, it asks before replacing it.

### 4. Point the domain here and check

1. At the domain registrar, point the domain (A record or nameservers) to the new host. It takes minutes to a few hours.
2. Turn on SSL for the domain in the new panel.
3. Run `php artisan taleem:doctor` in `~/taleemerp` until everything is ✓.
4. Sign in as Super Admin and as one school; open a receipt PDF and a student photo.

### 5. GitHub: point updates at the new server

The repositories stay the same; only where they deliver changes. In **both** repositories (`TaleemERP` and `taleem-mob`), go to **Settings → Secrets and variables → Actions**:

| Kind | Name | New value |
|---|---|---|
| Secret | `HOSTINGER_SSH_HOST` | New server's SSH address (IP) |
| Secret | `HOSTINGER_SSH_PORT` | New SSH port (Hostinger: 65002) |
| Secret | `HOSTINGER_SSH_USER` | New SSH user name |
| Secret | `HOSTINGER_SSH_KEY` | A private key whose public key you add in the new panel → SSH Access |
| Variable | `TALEEM_DOMAIN` | Only if the domain changed, e.g. `newdomain.pk` (taleem-mob) |
| Variable | `TALEEM_API_URL` | Only if the domain changed, e.g. `https://newdomain.pk/` (taleem-mob) |

After that, everything works as before: merge a pull request → GitHub builds → the new server updates itself within 5 minutes (or straight away through the SSH secrets). New app versions are uploaded to the new site, with the new address built in.

The website repository is public, so the server needs no GitHub password to fetch updates. If you ever make it private again, add a read-only **deploy key** on the server (GitHub → repo → Settings → Deploy keys) and switch the server's remote to SSH: `git -C ~/taleemerp remote set-url origin git@github.com:starterpk680-lab/TaleemERP.git`.

Keep the old hosting in maintenance mode (`php artisan down`) for a week, then cancel it.

## When the domain changes

Schools, parents and phones know the old address, so the old domain should keep **pointing to the new hosting** for about 3 months:

- In the new panel, add the old domain as an **alias / parked domain** of the new one (not a "redirect"), with SSL.
- The installer already set `OLD_APP_URLS=https://old-domain` in `.env`. With that, anyone opening a page on the old address is sent to the same page on the new one (301), and Google learns the new address.
- **The apps follow by themselves.** The old address keeps answering the apps and tells them the new one; from then on they use it, including the SMS phone and app updates. No new APK is needed.
- After about 3 months, remove the old domain and the `OLD_APP_URLS` line.

Saved links inside the data (website pages, settings) were changed by the installer. You can preview or repeat that any time:

```bash
php artisan taleem:change-domain https://old-domain https://new-domain          # shows what would change
php artisan taleem:change-domain https://old-domain https://new-domain --apply  # changes it
```

Email addresses such as `help@old-domain` are not changed. Change them in Settings if needed.

Also after a domain change:

- **Email:** create the mailboxes on the new domain and update `MAIL_*` in `.env` (the doctor tells you if mail is not set).
- **SMS gateways:** for an "SMS Gateway app" provider, press **Register webhooks** again in the school's SMS settings. For other providers that send delivery reports, give them the new address.
- **Firebase:** nothing to change.
- **Google Search Console:** add the new domain and submit `https://new-domain/sitemap.xml`.
- **Uptime monitor:** change it to `https://new-domain/up`.

### Moving only the domain (same host)

No move file is needed:

1. Add the new domain in the panel with SSL, and add it as the website for the same folder, or let `update.sh` copy the files there.
2. In `~/taleemerp/.env` set `APP_URL=https://newdomain.pk` and `OLD_APP_URLS=https://old-domain`.
3. Run:
   ```bash
   cd ~/taleemerp
   php artisan taleem:backup
   php artisan taleem:change-domain https://old-domain https://newdomain.pk --apply
   bash deploy/update.sh
   php artisan taleem:doctor
   ```
4. Keep the old domain as an alias (above), and do the GitHub variables from step 5.

## Moving the domain to a different registrar

This changes who you pay for the name, not where the site runs.

1. At the old registrar, unlock the domain and get the **transfer (EPP/auth) code**. The domain must be more than 60 days old.
2. Start the transfer at the new registrar with that code and approve the confirmation email.
3. Before starting, write down the current DNS records (A, MX for email, TXT). Copy them to the new registrar if the nameservers change.

The site keeps working during a registrar transfer as long as the DNS records stay the same.

## Checklist after any move

- [ ] `php artisan taleem:doctor` shows no ✗.
- [ ] Sign in as Super Admin and as one school; open a receipt PDF and a student photo.
- [ ] Admin → System status: everything OK (cron may take 2 minutes).
- [ ] Settings → Send test email works.
- [ ] Each school's SMS still sends (Settings → SMS → Test wake-up for the school phone).
- [ ] The GitHub secrets and variables point to the new server; the next merged change arrives by itself.
- [ ] Delete the move file from both servers and your Downloads folder once you keep a safe copy.

## If something goes wrong

- The installer says where it stopped and why. Fix that and run it again.
- `php artisan taleem:doctor` lists every problem with the fix next to it.
- The old server still has everything: point the domain back to it and run `php artisan up` there.
