# TaleemERP — Owner & Super Admin manual

This is the handover guide for whoever runs TaleemERP as a business: approving schools, taking payments, keeping the server healthy and recovering from problems. For the people working inside a school, see [USER_GUIDE.md](USER_GUIDE.md). For the first-time server setup, see [DEPLOYMENT.md](DEPLOYMENT.md).

---

## 1. The two sides of TaleemERP

| | Where | Who |
|---|---|---|
| **Platform (Super Admin)** | `https://taleemerp.net/admin` | You and your staff. Approve schools, set plans, confirm payments, edit the public website, watch system health. |
| **School workspace** | `https://taleemerp.net/app/{school-slug}` | Each school's owner, staff, teachers, parents and students. A school can only ever see its own data. |

Super Admin accounts are not attached to any school. Signing in at `/login` with a Super Admin account opens `/admin`.

## 2. Daily routine (10 minutes)

1. **Dashboard** (`/admin`): pending applications, payments waiting for review, new quotation requests, schools expiring soon.
2. **Applications**: approve or reject new sign-ups (section 3).
3. **Payments**: check each submitted payment against your JazzCash / Easypaisa / bank statement, then approve or reject (section 4).
4. **System status** (`/admin/system`): every card should say **OK** (section 7).
5. **Website → Inbox**: reply to contact-form messages.

## 3. Onboarding a school

1. A school applies on the public **Register** page, or you receive a quotation request.
2. **Applications → open the application → Approve.** This creates the school, its main branch, the default roles and the owner login. The owner gets an email with a link to set their password. If email is not configured, use **Institutions → school → Owner link** and send that link by WhatsApp.
3. The school starts on a **trial** (`TALEEM_TRIAL_DAYS`, default 7). The owner sees a banner with the days left.
4. Help the owner with the first steps (the school dashboard shows a checklist): school profile and logo, the short name for admission numbers (Settings → Students; set once), academic session, classes and sections, fee structure, staff, students.

**Branches:** Institutions → school → Add branch (only on plans that allow several branches).

**Impersonation** (for support): Institutions → school → Impersonate. You act as the school owner; a banner shows you are impersonating and every action is recorded in the audit log. Use it only with the school's permission and stop as soon as you are done.

## 4. Plans, subscriptions and payments

- **Plans** (`/admin/plans`): price, limits (students, staff, branches, SMS) and the modules each plan includes. Changing a plan affects every school on it.
- **Payment accounts** (`/admin/settings`): the JazzCash, Easypaisa and bank details schools see on their Subscription page. Leave a method empty to hide it.
- **How a school pays:** Subscription page → choose plan and period → pay to your account → upload proof. The payment appears under **Payments** as *Awaiting review*.
- **Approve** only after the money is in your account. Approval extends the subscription from the later of today or the current end date.
- **Statuses:** trial → active → expiring (last days) → grace (`TALEEM_GRACE_DAYS`) → locked. A locked school can sign in but only reach the Subscription page. Its data is never deleted.
- **Manual changes:** Institutions → school → *Extend* (add days), *Change plan*, *Suspend* / *Reactivate*. Suspension blocks the school completely; use it for abuse or non-payment disputes.

## 5. Public website

**Website → Pages / FAQs / Testimonials / Menus / Media.** Changes are live right away.

Rules that protect the business:
- Do not publish customer counts, awards or testimonials that are not real and approved by the customer.
- Keep **Privacy policy** and **Terms** reviewed by a lawyer before you take paying customers.
- Contact details shown on the site come from `CONTACT_*` values in `.env` and the website settings.

**Appearance** (`/admin/appearance`): colours, fonts and logo of the platform. Each school can upload its own logo; schools do not change platform colours.

**Search engines and AI assistants** (Settings → Search engines and AI). Do this once:

1. **Google:** in Google Search Console, add a *URL prefix* property for the site address and choose *HTML tag*. Paste the tag into Settings, save, then press *Verify*. Under *Sitemaps*, submit `sitemap.xml`.
2. **Bing:** in Bing Webmaster Tools, either import from Google Search Console or add the site with *HTML Meta Tag* the same way, then submit the sitemap. Bing's index is what ChatGPT search and Microsoft Copilot use.

**After moving to a new domain** (Search Console says "Duplicate, Google chose different canonical than user" and names the old domain):
1. In Search Console, add the **old** domain as a *Domain* property and verify it with a DNS TXT record in hPanel (the old domain redirects every page, so the HTML tag cannot be used there).
2. Open the old property → Settings → **Change of address** → choose the new domain. Keep the old domain and its redirect for at least a year.
3. On the new property, submit `sitemap.xml` again and use *URL inspection → Request indexing* for the home page.

Google usually switches within a few days to a few weeks.

**Retiring the old domain** (taleemerp.store). Change of address is optional: the permanent redirect and the "official address" tag on every page also tell Google, just more slowly. Safe order:
1. The phone apps start on taleemerp.net (app version with `TALEEM_API_URL` default `https://taleemerp.net/`). In GitHub → taleem-mob → Settings → Secrets and variables → Actions → *Variables*, `TALEEM_API_URL` and `TALEEM_DOMAIN` must be empty or the .net address. Installed apps already follow the server to .net after one contact.
2. Keep the old domain pointing at the site (with the redirect) until *URL inspection* for `https://taleemerp.net/` shows **Google-selected canonical: https://taleemerp.net/**. If the old domain disappears earlier, Google can no longer see the redirect and keeps its old choice longer.
3. Then remove `OLD_APP_URLS` from `.env` and remove the domain in hPanel (or let it expire). Note: an expired domain can be bought by someone else and used to pretend to be TaleemERP, so keeping it registered (redirecting) is the safer choice.

After that, every website edit is sent to Bing automatically (IndexNow). Each page also carries structured data, and `/llms.txt` gives AI assistants a plain summary; both are built from the website content.

What helps most after the setup:
- **Good page text:** clear and specific, written as answers to the questions schools ask.
- **Real FAQs.**
- **Mentions on other sites:** directories, social pages, articles.

Never add made-up reviews, numbers or awards.

## 6. Communication (SMS / WhatsApp)

Each school connects its **own** SMS gateway in its Settings → Communication (HTTP SMS provider, or an Android phone gateway). TaleemERP never sends SMS on a school's behalf without a configured gateway; if none is set, the school sees a clear "not configured" message. SMS limits per plan are enforced.

### Search (Google) wording

Page titles and descriptions (Super Admin → Website → Pages → SEO) lead with what schools search for: "school management system in Pakistan", fee vouchers, attendance SMS, result cards, academies and tuition centres. When you edit them, keep the main words first, titles under about 60 characters and descriptions under about 160, and describe only what the system really does. `/login` and `/download` are intentionally not indexed; Search Console lists them under "Excluded by 'noindex' tag", which is fine.

**Fee management page** (`/fee-management-software`): a normal website page, edited in Super Admin → Website → Pages like the others. Its FAQ section shows the FAQs in the category **Fees**, and the For academies FAQ section shows the category **Academies**: add or edit FAQs with that category to change them. If you add a fee feature to the page, only describe what the system really does.

**Coaching centre and app pages** (`/coaching-centre-software`, `/school-app`): normal pages, edited in Super Admin → Website → Pages. Their FAQ sections show the categories **Coaching** and **App**. The phone picture on the app page is the visual "Parent app (phone)", which any image-and-text section can use. When the app changes (for example an iPhone version or Play Store), update the App FAQs and the "Download from TaleemERP" card.

### Marketing emails to schools (Super Admin → Marketing)

Introduce TaleemERP to schools by email, from **info@taleemerp.net**, and keep talking to the ones who reply, all inside Super Admin.

1. **Add schools:** one by one (**Add school**) or **Import list** (Excel .xlsx or CSV; first row: `school, name, email, phone, city, agreed`). A school needs an email **or** a mobile number; schools already on the list are skipped. Only add addresses the school published or gave you.
2. **Send:** tick schools that show *Not contacted*, press **Send intro email**, pick a template, check the preview, **Send**. Emails go out one by one about 7–10 minutes apart, Monday–Saturday in working hours (default 09:00–18:00 Pakistan time), at most **40 a day** (change it in Settings). Slow sending keeps them out of spam folders.
3. **Follow-up:** if a school has not replied after **4 days**, one short follow-up goes in the same email thread. Never more than one. A reply, an unsubscribe or a bounce stops it.
4. **Replies:** every 5 minutes the info@ inbox is read (read-only: nothing is marked read, moved or deleted). Replies to these emails appear on the school with a **new** badge. Open the school to read the thread and write back; your reply goes out at once, in the same thread, and does not count toward the daily limit. Use **Edit** to set the stage (Interested, Signed up, Not interested) and keep notes.
5. **Stopping:** every email has an unsubscribe link (and Gmail's one-click unsubscribe). A school that clicks it, replies "stop", or whose address bounces is never emailed again automatically.

**Schools without an email: SMS and WhatsApp**

- **At once, nothing to set up:** open the school, press **Use “Short SMS”** or write your own words, then **Open in WhatsApp** or **Open in SMS app**. The text is filled in on the device you are using; you press send there. It is noted in the conversation.
- **Is the number on WhatsApp?** Press **Check WhatsApp** above the list. For each number, press **Open … in WhatsApp**: a chat opens, or WhatsApp says the number is not there. Nothing is sent. Come back and press **Chat opened** or **Not on WhatsApp**. The answer is kept and shown on the school; a changed number has to be checked again. WhatsApp offers no official way to look this up by itself, and unofficial tools can get your number banned.
- **Send SMS from the website:** goes through **your own** Android phone. Install the TaleemERP SMS app on it, open Marketing → Settings → SMS, press **Connect my phone**, and scan the QR code or type the code in the app. Try it with **Send test SMS**. Only your phone is shown there: phones of schools are never listed or used for marketing, and no school sees yours. The app works for one account at a time, so a phone that sends for a school must be disconnected there first.
- **Only who agreed:** tick **They agreed to get SMS** when the person gave you the number. Without it “Send SMS” stays off. SMS to people who did not agree are against PTA rules; they can be reported to 9000 and the SIM blocked.
- **Send intro SMS** for ticked schools works like the emails: one by one, same hours, at most 20 a day (Settings, up to 50). One number gets it once. There is no automatic second SMS.
- **Answers come to the phone**, not to the website. If someone says no, set the stage to *Not interested* under Edit: nothing goes to them any more.

**English and Urdu**

- Every template holds both: **Message** and **Message in Urdu** (Marketing → Templates). The starter templates have Urdu already. If you rewrote one in English, write its Urdu too: a card says *no Urdu yet* until then.
- When sending, choose **English and Urdu**, **English** or **Urdu**. An email has both texts, English first. SMS go as two, a minute apart, and each counts for the daily limit, so 20 a day are 10 schools in both languages.
- **Schools that already got English:** tick them again (their stage shows *English only*) and send. They get only the Urdu, once, as long as they have not answered. The window shows how many schools get what before you press Send.
- The follow-up email comes in the same language or languages as the first one.
- In a conversation, **Use “Short SMS”** offers English, Urdu or Both for WhatsApp and SMS.

**Main inbox, not Promotions:** keep **Email style = Personal** (Settings). Emails then look like one you typed yourself: plain text, no links or images. Also set your own name (sender), write short emails that end with a question, avoid words like "free", "offer", "discount", and send slowly. Gmail decides per person; a school that replies once usually gets your next emails in the main inbox. **Tracked** style shows opens and clicks, but Gmail more often files it under Promotions.

**Delivered / opened / clicked:** the top of Marketing shows how many schools were emailed, delivered, opened, clicked the link and replied. On each email in a conversation you see *Delivered* (no bounce within 2 hours), *Opened 2×* and *Clicked*. Opens are a rough guide only: Outlook often blocks the image (missed opens), Apple Mail loads it automatically (false opens). A click or a reply is real interest. Opens and clicks are only recorded in **Tracked** style.

**First time:** open Marketing → Settings, type your name (used as {sender}), press **Save settings**, then **Check now** under Replies. It should say "No new replies." If it shows an error, check that `MAIL_USERNAME` / `MAIL_PASSWORD` in `.env` are the info@ mailbox login and that IMAP is on for that mailbox in hPanel (server `imap.hostinger.com`, port 993).

**Good practice:** keep templates short and personal; send to a few schools first and read the replies before sending to many; don't raise the daily limit much above 40–50 on a shared mailbox.

## 7. Monitoring — System status

`/admin/system` checks:

| Card | OK means | If it says *Attention* |
|---|---|---|
| Database | Responds quickly | Check the DB credentials in `.env`, and hPanel → Databases. |
| Cron / scheduler | Ran in the last 10 minutes | The every-minute cron job is missing or failing (DEPLOYMENT.md §7). Without it, no SMS, reminders, late fees, subscription updates or backups run. |
| Queue | Fewer than 500 jobs waiting and fewer than 50 failed | Usually the cron. Failed jobs are pruned after 30 days. |
| Backups | A backup in the last 36 hours | Cron not running, or the disk is full. Press **Back up now**. |
| Storage | More than 500 MB free | Delete old files/backups, or upgrade the hosting plan. |

The page also shows the running release, PHP/Laravel versions, whether **debug mode** is on (must be **off** in production), the mail driver (`log` means emails are not being sent) and the latest error lines from the log.

**External uptime check:** put a long random value in `.env` as `HEALTH_TOKEN` (e.g. `php -r "echo bin2hex(random_bytes(24));"`), then add a free monitor (UptimeRobot, Better Stack…) for `https://taleemerp.net/health/{HEALTH_TOKEN}` with a keyword check on `"status":"ok"`. It returns HTTP 503 when the database, cron or queue is unhealthy. Keep the token private. The basic `https://taleemerp.net/up` only says whether PHP runs.

## 8. Backups and restore

**Automatic:** every night at 02:00 Pakistan time, `taleem:backup` writes a compressed SQL file to `~/taleemerp/storage/app/backups/` and keeps the newest 14 (`BACKUP_KEEP`). `deploy/update.sh` also takes a safety copy before every update (`taleemerp-before-update-…`, marked "Before update" on System status). The last 5 of those are kept **separately**, so a day with many updates never pushes out nightly backups. The backup is written in PHP because Hostinger blocks `mysqldump`.

**Off-server copy (important):** a backup on the same server does not protect against losing the server or the hosting account. Set up **System status → Off-server copy** once:

- **Address:** use a personal Gmail, not a mailbox on this hosting.
- **Backup password:** at least 10 characters, stored encrypted and never shown again. Write it down somewhere safe.
- **Then:** click **Send a copy now** and check that the email arrives.

After that, every nightly backup is emailed as an AES-256 encrypted `.zip`. The tile at the top of System status turns to *Attention* if the copy is not set up, or if the last one failed or is more than two days old. Copies over 15 MB (`BACKUP_EMAIL_MAX_MB`) are not attached: you get an email asking you to download that night's file instead. When that starts happening, download weekly by hand. Hostinger's own backups are an extra layer, not a replacement.

**Opening an emailed copy:** save the `.zip`, open it with **7-Zip** or **WinRAR** (the built-in Windows zip opener cannot read AES), and enter the backup password. Inside is the normal `taleemerp-….sql.gz` backup, used as below.

**What is covered:** all school and platform data in the main database. **Not covered:** uploaded files (`storage/app/private`, photos, attachments) — include `~/taleemerp/storage/app` in Hostinger's file backups or download it occasionally; and the optional logs database (audit history).

**Restore (only when really needed):**

```bash
cd ~/taleemerp
php artisan taleem:restore --list                         # see available backups
php artisan taleem:backup                                 # safety copy of the current state first
php artisan down
php artisan taleem:restore taleemerp-<db>-YYYYMMDD-HHMMSS.sql.gz
php artisan optimize:clear && php artisan optimize
php artisan up
```

A restore replaces **all** data with the backup — everything entered after it is lost. To restore one school's mistake (e.g. a deleted student), prefer fixing it in the app. If you must recover old data, restore the backup into a **separate** empty database (set it temporarily in a copy of the app), and copy only the rows you need.

To upload a backup you downloaded earlier, put it in `~/taleemerp/storage/app/backups/` with the same file name.

**Drill:** once a quarter, restore the newest backup on a staging copy and check that you can sign in and that student/fee counts match.

## 9. Updating the application

Updates install themselves: after a pull request is merged into `main`, GitHub builds the release and the server's auto-update cron job installs it within about 5 minutes (DEPLOYMENT.md §6). To update by hand instead: `bash ~/taleemerp/deploy/update.sh`.

An update takes a backup, puts the site in maintenance mode for a minute, pulls the `release` branch, runs migrations and permission sync, copies the public files, and brings the site back. Check **System status** afterwards (the release field shows the new commit).

If an update goes wrong: `php artisan up` brings the site back; to go back to the previous code, `git reset --hard <previous-commit>` in `~/taleemerp`, then run `composer install …` and `php artisan optimize` as in `update.sh`. If a migration damaged data, restore the backup taken by the update (section 8).

To move to another host or domain, follow [MOVING_HOSTING.md](MOVING_HOSTING.md): one export command on the old server, one import command on the new one.

## 10. Security duties

- Use a strong, unique password and keep only the Super Admin accounts you need. Reset a password with `php artisan taleem:create-super-admin you@example.com`.
- `.env` must have `APP_ENV=production`, `APP_DEBUG=false`, and permissions `600`. Never commit it or paste its contents in chat or email.
- Change the database password if it was ever shared, then update `DB_PASSWORD` in `.env` and run `php artisan optimize`.
- Do not give a school's data to anyone except that school's owner.
- **Wrong passwords and locked accounts** (website and app, every kind of account):
  - **3rd wrong password within 24 hours:** a "Was this you?" email goes to the person (if they have an email) and to **Settings → Security → Security alert email** (your Gmail; empty means every super admin). The alert says what the pattern looks like: forgot password, too fast for a person, many networks, or a script or tool.
  - **5th wrong password:** the account is **locked**. Even the right password is refused until the password is reset in one of these ways:
    - by the person with **Forgot password**;
    - by the school (Users → Reset password, or the student page; the school's principals get a bell notice);
    - by you on **System → Security** (*Send reset link* or *Unlock*).
  - **Counting:** a correct sign-in starts the count again, and tries older than 24 hours are forgotten.
  - **Your inbox:** you get at most 30 alert emails an hour. After that, one "many alerts" email, and the rest are only listed on the Security page.
  - **Unknown logins:** after 5 tries they get the same lock message, so nobody can find out which usernames exist.
  - **Other websites:** they cannot use the sign-in from a visitor's browser (CORS allows only this site's own address), cannot show our pages inside theirs (frame-ancestors), and cannot post our forms (CSRF token). A program on someone's own computer can still send sign-in requests like the app does, but it meets the same lock and speed limits.
  - **Server-side:** all of this is decided on the server. Browser developer tools or password-guessing programs cannot skip it, and the per-address speed limits still apply on top.
- Every sign-in, payment approval, impersonation, backup download and important change is written to the audit log, which cannot be edited.
- Keep dependencies current: CI runs `composer audit` and `npm audit` on every change (as warnings; read them in the CI log).

## 11. Common support questions

| Question | Answer |
|---|---|
| Teacher asks for an email to sign in | They need none. Their username looks like one, `ahmed.khan@al-noor` (User accounts shows it), but no emails arrive there. A mobile number works too. |
| "More than one school uses this username" | Two schools have the same username (often an admission number). Type it with the school's code: `0001@al-noor`. The code is the part after `/app/` in the school's address. A mobile number never needs a code. |
| A student who left comes back | Open the old record → Re-admit. Within 30 days (Settings → Students) he keeps the admission number; later he gets a new one. Do not make a new record. |
| Someone forgot the password, or is locked out | They tap "Forgot password" (website). People → Password requests → Reset password. Give the new one only to that person, on the number shown. |
| Parents or students need logins | Students → Parent & student logins: choose the class, create, print the slips. If slips are lost: "New slips" on the same page (only for people who never signed in). |
| Parent cannot sign in | On taleemerp.net/login or in the app, they can use mobile number (any format), CNIC or username. The school resets the password from the student/guardian profile; the parent must change it at first sign-in. |
| School says SMS is not going | School Settings → Communication: gateway configured and test SMS works? Plan SMS limit reached? Cron running (System status)? |
| Fee reminders/late fees did not run | Cron. Check System status → Cron. |
| School locked | Subscription ended. Approve their payment or extend from Institutions. |
| "Page expired" message | The session timed out; sign in again. |
| School wants its data | The owner can export most lists and reports to Excel/CSV/PDF from inside the app. |

## 12. Useful commands

| Command | What it does |
|---|---|
| `php artisan taleem:backup` | Back up the database now |
| `php artisan taleem:restore --list` | List backups |
| `php artisan taleem:create-super-admin email` | Create or reset a Super Admin |
| `php artisan taleem:sync-permissions` | Re-sync permissions after an update (update.sh does this) |
| `php artisan taleem:sync-subscriptions` | Recalculate every school's subscription status |
| `php artisan schedule:list` | See every scheduled job and its next run |
| `php artisan queue:failed` | List failed background jobs |
| `php artisan optimize:clear` | Clear all caches (after editing `.env`, run `php artisan optimize` again) |
