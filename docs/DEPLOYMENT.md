# Deploying TaleemERP to Hostinger

This guide takes the app from GitHub to your Hostinger **Unlimited (Business)** plan. You do it once; after that every merge to `main` deploys automatically (if you set up the optional GitHub secrets in step 6).

> Keep all passwords inside Hostinger and GitHub secrets. Never paste them into chat, code or commits.

> **Quickest way:** over SSH run `curl -fsSL https://raw.githubusercontent.com/starterpk680-lab/TaleemERP/main/deploy/install.sh -o install.sh && bash install.sh`. It does steps 3–5 for you and prints the cron jobs (steps 6–7). Moving from another server? See [MOVING_HOSTING.md](MOVING_HOSTING.md). The steps below are the same thing by hand.

## 1. Switch the website from Node.js to PHP

The domain was previously set up as a **Node.js app** (that is where the "Environment variables" panel lives). TaleemERP is a PHP (Laravel) app, which is what Hostinger recommended.

1. hPanel → **Websites** → your domain → if it shows as a Node.js app, open its settings and **remove/stop the Node.js app** (your database is not affected).
2. Make sure the domain is a normal website with the folder `public_html`.
3. hPanel → **Advanced → PHP Configuration** → choose **PHP 8.3**. Check that `intl`, `gd`, `zip`, `fileinfo`, `exif`, `pdo_mysql` and `mbstring` are enabled.

## 2. Turn on SSH

hPanel → **Advanced → SSH Access** → enable it. Note the host, port (usually `65002`) and username (`u123456789`).

## 3. Put the code on the server

Connect with SSH (on Windows use PowerShell: `ssh -p 65002 u123456789@HOST`), then:

```bash
cd ~/domains/yourdomain.store
git clone -b release git@github.com:starterpk680-lab/TaleemERP.git ~/taleemerp
cd taleemerp
composer install --no-dev --optimize-autoloader --no-scripts
php artisan package:discover
```

Hostinger disables PHP's `proc_open`, so Composer cannot run its own post-install step; `--no-scripts` plus `package:discover` does the same job.

If `git clone` asks for a password, create a GitHub **fine-grained token** with read access to this repo and use it as the password, or use the GitHub Actions deploy in step 6 instead.

Hostinger shared hosting has no Node.js, so GitHub Actions builds the frontend and publishes the ready-to-run code to the **`release`** branch. The server always uses that branch. App location on Hostinger: `~/taleemerp` (your home folder), because Hostinger marks the domain folder `DO_NOT_UPLOAD_HERE`.

## 4. Create `.env` on the server

```bash
cp .env.example .env
nano .env
```

Fill in the same values you entered in the Node.js panel:

```
APP_URL=https://yourdomain.store
DB_HOST=...        DB_PORT=3306
DB_DATABASE=...    DB_USERNAME=...    DB_PASSWORD=...
MAIL_USERNAME=no-reply@yourdomain.store   MAIL_PASSWORD=...
SUPER_ADMIN_EMAIL=you@example.com         SUPER_ADMIN_PASSWORD=a-strong-password
```

Then:

```bash
chmod 600 .env
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force        # creates permissions + your Super Admin from .env
php artisan optimize
```

After the first seed, remove `SUPER_ADMIN_PASSWORD` from `.env` (it is no longer needed). You can always reset it with `php artisan taleem:create-super-admin you@example.com`.

## 5. Connect `public_html`

Hostinger always serves `public_html`, so only the public files go there:

```bash
cd ~/domains/yourdomain.store
cp -r taleemerp/public/. public_html/
cp taleemerp/deploy/public_html-index.php public_html/index.php
```

Open `https://yourdomain.store` — you should see the TaleemERP home page, and `https://yourdomain.store/up` should say the application is up.

## 6. Automatic updates

Add a **second cron job** in hPanel → Advanced → Cron Jobs, set to **every 5 minutes**:

```
bash /home/u123456789/taleemerp/deploy/auto-update.sh >> /home/u123456789/taleemerp/storage/logs/auto-update.log 2>&1
```

From then on, when a pull request is merged into `main` and CI passes:

1. GitHub builds the `release` branch (a few minutes).
2. Within 5 minutes the server notices and runs `update.sh` by itself: backup, maintenance mode, new code, migrations, public files, back online.

You never have to type the update command. Notes:

- Check it worked: **Admin → System status → Release** shows the new commit. The log is in `storage/logs/auto-update.log`.
- To pause automatic updates (e.g. during exams week): `touch ~/taleemerp/storage/framework/auto-update.off`. To resume: `rm ~/taleemerp/storage/framework/auto-update.off`.
- `git fetch` must work without asking for a password (it does if you cloned with an SSH deploy key or a saved token). Test it once: `cd ~/taleemerp && git fetch origin release`.
- **Optional, instant instead of within 5 minutes:** add repository secrets `HOSTINGER_SSH_HOST`, `HOSTINGER_SSH_PORT`, `HOSTINGER_SSH_USER` and `HOSTINGER_SSH_KEY` (GitHub → Settings → Secrets and variables → Actions). The *Deploy to Hostinger* workflow then runs the same script right after the release build.

## Updating by hand (if ever needed)

```bash
bash ~/taleemerp/deploy/update.sh
```

## 7. Cron (background jobs)

hPanel → **Advanced → Cron Jobs** → every minute:

```
/usr/bin/php /home/u123456789/taleemerp/artisan schedule:run
```

## 8. Optional second database for logs

To keep the 3,072 MB database cap for school data, create a second MariaDB database in hPanel and set `LOG_DB_DATABASE`, `LOG_DB_USERNAME`, `LOG_DB_PASSWORD` in `.env` **before** the first `migrate`. If you leave them empty, logs use the main database.

## Phase 2 upgrade notes

1. Deploy as usual: `bash ~/taleemerp/deploy/update.sh` (runs the new migrations).
2. `update.sh` now also creates the starter plans if none exist. To run it by hand:
   `php ~/taleemerp/artisan db:seed --class=PlansSeeder --force`
3. Make sure the hPanel cron job runs `schedule:run` every minute — subscription status and expiry emails depend on it.
4. In Super Admin → Settings, enter your JazzCash / Easypaisa / bank details so institutions see how to pay.
5. Set up SMTP (`MAIL_MAILER=smtp` and `MAIL_*`) so approval links and expiry notices are emailed. Until then, the set-password link is shown to the Super Admin after approval for sharing by WhatsApp.

## Phase 3 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh`. It runs the new migration and `WebsiteSeeder`, which creates the website pages, FAQs and menus **only if they don't exist** — your edits are never overwritten.
2. `robots.txt` is now generated by the app. `update.sh` deletes the old static file from `public_html`.
3. Edit content in Super Admin → Website, and the look in Super Admin → Appearance.
4. Please have the Privacy Policy and Terms reviewed for your business before relying on them.

## Phase 4 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh` — it runs the new academics migration and re-syncs permissions (staff records moved into the core module so every plan can add teachers).
2. Nothing else to configure. Institution administrators start from the setup checklist on their dashboard.

## Phase 5 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh` — it runs the students/fees migration and re-syncs permissions.
2. A new PHP package (`openspout/openspout`, Excel import/export) is installed by the `composer install` step in `update.sh`. It needs the PHP `zip`, `xmlreader` and `dom` extensions (enabled by default on Hostinger; check hPanel → PHP configuration if Excel import shows an error).
3. Nothing else to configure. Default fee heads (Tuition, Admission, Examination, Annual) are created the first time the Fee structure page or the admission form is opened.

## Phase 6 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh` — it creates the attendance tables, adds the "Mark attendance for any section" permission and gives it to every institution's Principal and Vice Principal roles.
2. For teachers to mark attendance, make them class teacher of a section (Academics → Classes) or assign them a subject (Academics → Class subjects), and link their user account to their staff record.

## Phase 7 upgrade notes

1. Merge the Phase 6 re-land PR first (it puts Phase 6 on `main`), then this one.
2. Run `bash ~/taleemerp/deploy/update.sh`. It creates the fee and accounts tables, and its `composer install` step installs `mpdf/mpdf` (PDF receipts).
3. The cron job (`schedule:run` every minute) now also applies late fees nightly at 00:30 Pakistan time, and it runs large fee generations on the queue. Nothing new to configure.
4. PDF receipts need a writable `storage/app/mpdf` folder; it is created automatically.

## Phase 11: publishing the apps on your website

1. Make the signing key once (taleem-mob `docs/PHASE_11.md`).
2. For each release, download the **website-downloads** artifact from the app repository's *Android build* run.
3. Upload `taleemerp.apk`, `taleemerp.json`, `taleem-sms.apk` and `taleem-sms.json` to `public_html/downloads/`.

The Download page and the apps' update check read these files. Nothing to change in `.env`, and `SMS_APP_URL` is no longer needed.

## Phase 10 upgrade notes (speed)

1. After deploying, open **Admin → System status → Audit log database**.
2. If it shows "Slow" or an error, edit `.env`: set `LOG_DB_HOST` to the same value as `DB_HOST`, or delete the `LOG_DB_*` lines.
3. Run `php artisan config:cache`.

The keep-warm visit runs by itself through the existing cron. Details: `docs/PERFORMANCE.md`.

## Mobile Phase 9 upgrade notes (chat)

`update.sh` creates the chat tables and gives the built-in roles the new chat permissions. Chat stays **off** until the school switches it on in Settings → Chat. Nothing else to set up: new messages are checked every few seconds (no websockets needed on shared hosting).

## Mobile Phase 8 upgrade notes (school phone for SMS)

`update.sh` also installs `bacon/bacon-qr-code` (the QR code in "Connect a phone") through its `composer install` step. Nothing else to set up.

`update.sh` runs the new migration (`sms_phones`). To offer the app download inside SMS settings:
1. Upload the `taleem-sms.apk` file to `public_html/downloads/`.
2. Add this line to `.env`:
   ```
   SMS_APP_URL=https://taleemerp.store/downloads/taleem-sms.apk
   ```
3. Run `php artisan config:cache`.

## Mobile Phase 4 upgrade notes (instant phone notifications)

`update.sh` runs the new migration (`push_outbox`, push address on app sign-ins). Phone notifications stay **off** until you set up Firebase. The bell keeps working without it.

1. Open the Firebase console and create a project named "TaleemERP" (or use an existing one). Google Analytics is not needed.
2. Add an **Android app** with the package name `store.taleemerp.app`.
   - Copy these values from its settings into the mobile repo's GitHub secrets: `FIREBASE_API_KEY`, `FIREBASE_APP_ID`, `FIREBASE_PROJECT_ID`, `FIREBASE_SENDER_ID`.
3. In Project settings → Service accounts, click **Generate new private key**. A JSON file downloads.
   - Upload it to the server **outside `public_html`**, e.g. `~/secrets/fcm.json`.
   - Run `chmod 600 ~/secrets/fcm.json`.
   - Never commit this file and never paste it in chat.
4. Add these lines to `.env`:
   ```
   FCM_PROJECT_ID=your-project-id
   FCM_CREDENTIALS=/home/USER/secrets/fcm.json
   ```
5. Run `php artisan config:cache`.
6. Check **Admin → System status → Phone notifications**. It should say "N phones · sent today".

Pushes go out right after each page finishes (the teacher does not wait). Anything that failed is retried by the every-minute cron for up to 24 hours.

## Mobile Phase 2 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh`. It creates the `diary_entries` table and gives existing staff roles the diary permissions.
2. Scheduled diary entries are published by the every-minute cron. Without the cron they stay "Scheduled".

## Mobile Phase 1 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh`. It installs the new `laravel/sanctum` package and creates the `personal_access_tokens` table.
2. Nothing to add to `.env`. The app talks to `https://taleemerp.store/api/v1`; check it at `https://taleemerp.store/api/v1/schools?q=ab` (it should return JSON).

## Phase 12b upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh` one last time by hand.
2. Add the auto-update cron job (section 6). Future updates install themselves.
3. Moving host or domain later: see [MOVING_HOSTING.md](MOVING_HOSTING.md).

## Phase 12 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh` (one new index). Its pre-update backup step starts working from the next update on.
2. Add to `.env`: `BACKUP_KEEP=14` and `HEALTH_TOKEN=<long random value>`, then `php artisan optimize`.
3. Open **Admin → System status**, press **Back up now**, and check every card is OK.
4. Point an uptime monitor at `https://taleemerp.store/health/<HEALTH_TOKEN>`.
5. Work through [LAUNCH_CHECKLIST.md](LAUNCH_CHECKLIST.md).

## Phase 11b upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh` (2 new tables for period attendance).
2. Schools that want teacher-wise attendance choose the mode in **Settings → Attendance**. They need a timetable with a teacher for every period.

## Phase 11 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh`. There are no migrations or packages in this phase.
2. Parent and student logins already created now open the portal. Give parents their mobile number and the one-time password from the student profile; they must change it on first sign-in.

## Phase 10 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh` (new tables for messages, notices, notifications, homework, library, certificates, inventory and events; 2 new permissions). There are no new packages.
2. The cron must keep running `schedule:run` every minute: SMS are sent from the queue, and `taleem:daily-communication` runs at 04:30 UTC (09:30 PKT) for scheduled notices and monthly fee reminders.
3. Delivery report webhooks (`POST /webhooks/sms/...`) and the calendar feed (`GET /calendar/...ics`) must be reachable over HTTPS. They are outside the login, protected by secret tokens.
4. If you use an HTTP SMS provider, make sure outbound HTTPS from Hostinger to it is allowed (it normally is).
5. `APP_KEY` encrypts gateway passwords and signs calendar links. Never change it on a live server, or saved SMS credentials become unreadable.

## Phase 9 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh` (new tables: `exams`, `exam_papers`, `exam_marks`, `exam_results`, `question_papers`). There are no new packages. The Urdu web font ships in `public/fonts/noto-nastaliq-urdu.woff2`.
2. Set the teacher for each subject in **Academics → Class subjects**: teachers can enter marks only for those subjects.
3. Review **Settings → Grading** (pass %, grade scale, fail rule, positions) before calculating the first results.
4. Server PDFs are written to `storage/app/mpdf` (already used by payslips); keep it writable.

## Phase 8 upgrade notes

1. Run `bash ~/taleemerp/deploy/update.sh` (new HR & payroll tables; extra columns on `employees` and `staff_attendance`). There are no new packages.
2. Before the first payroll, set each person's salary (Staff → open a person → Salary) and review **Settings → Payroll**.
3. For staff to see **My leave & pay**, their user account must be linked to their staff record (Users → create the login from the staff list).

