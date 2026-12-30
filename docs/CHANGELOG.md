# Changelog

## Marketing in English and Urdu (30 Dec 2026)

- **Templates** hold an English and an Urdu text. The four starter templates have both. One whose English was rewritten keeps its Urdu empty, and a new "(with Urdu)" template is added if no template of that kind has Urdu.
- **Sending:** English and Urdu, English, or Urdu. One email with both texts; two SMS, a minute apart.
- **A school that got one language can be sent the other**, once, as long as it has not answered. The list shows which it got.
- The follow-up comes in the language of the first email. A first message that still waits is not sent any more once the school has answered.
- Conversations offer the texts in English, Urdu or both. Urdu is shown from right to left, also in the emails.
- **Friendlier words:** the Urdu starter texts, and the short SMS in both languages, read like a note from a person ("Can I have 10 minutes to show it to you?").
- **On WhatsApp or not:** **Check WhatsApp** goes through the numbers one by one in WhatsApp and keeps the answer on the school.
- Migrations `2027_01_28_000001`: `marketing_templates.subject_ur`, `body_ur`; `marketing_messages.lang`. `2027_01_28_000002`: `marketing_prospects.whatsapp`.

## Marketing SMS through the Super Admin's own phone (30 Dec 2026)

- **Changed:** Marketing → Settings no longer lists the SMS phones of schools. The Super Admin connects **his own phone** there (code or QR, as schools do), chooses the SIM, can pause, remove and test it.
- That phone belongs to the platform's own account (`institutions.slug = _platform`), which is left out of every list, count and sign-in (`Institution` global scope). A school's phone cannot be reached from Marketing, and no school sees this one; tests check both.
- A school chosen with the first version is no longer used. Waiting intro SMS stay waiting until a phone is connected.
- No migration.

## Marketing by SMS and WhatsApp (30 Dec 2026)

- **Super Admin → Marketing:** a school needs an email or a mobile number, no longer always an email; also in the import (new column `agreed`). The search finds phone numbers.
- **Open in WhatsApp / Open in SMS app** on a school: the text is ready on the device in use, sent by hand, noted in the conversation.
- **Send SMS / Send intro SMS** through the Super Admin's own phone: Settings → SMS chooses the school account it is connected to, with a confirmation that the SIM is his own. Same hours as the emails, 20 a day (at most 50), one SMS for each number, no automatic second one. The conversation shows waiting, sent, delivered or failed.
- **Only to schools marked "They agreed to get SMS".** Existing schools are not marked. After *Not interested*, *Unsubscribed* or *Signed up* nothing goes out.
- New template kind **First SMS**, with one to start from.
- Migration `2027_01_26_000001`: `marketing_prospects.sms_to`, `sms_ok`, email may be empty; `marketing_messages.channel`, `sms_id`.

## Re-exam for failed subjects (29 Dec 2026)

- **Settings → Grading → Re-exam after the final exam:** off by default; or for students who failed up to 1 to 10 subjects. Schools that hold none see no change.
- **Create re-exam** on a calculated final exam: only the students who failed so few subjects, only in those subjects, with the same marks. The papers come and go by themselves when the final exam is corrected. One re-exam for each final exam; the school's rule of that day stays with it.
- **Result:** the whole final result with the better marks in it. Who was absent keeps the first marks. No positions. Report cards, SMS, the portal and the teachers' app work as for any exam; "Result published" goes only to the families of those who sat it.
- **Promotion:** such students are set to **Decide later** until the re-exam is calculated, then Promote or Repeat by its result.
- The re-exam stays in the lists of exams and of marks to enter after the new session is current, until it is published.
- Migration: `exams.reexam_of`, `exams.reexam_max`.

## The final exam decides who moves up (29 Dec 2026)

- **Fixed: lost results.** Once students were promoted, calculating their exam again, or correcting one mark for a class that was partly moved, deleted the results of everyone who had moved on. An exam now keeps the students of its own class and session: promoted, repeating and passed out. Its marks can still be corrected.
- **Promotion** uses the final exam of the session without being asked (type "Final / annual exam"). The list shows each exam's type. The page says which exam decides, warns when it is not a final exam, and warns clearly when no results are used, because then everyone is set to Promote. It names a final exam that still waits for its results.
- **New classes before the old session ends:** the page opens on the old session while students still have to move out of it, also when the new session is current already. It tells when moved students wait for the new session to be made current.
- **New session** suggests the year after the newest one (it suggested the running year again).
- A card with many buttons in its title no longer makes the page wider than a phone.
- No migration.

## Reminder switches in the app can be turned on again (28 Dec 2026)

- In the app, "Evening" and "Morning" under Notifications could be turned off but not on: the app leaves out a switch that is on, and the server took that as "change nothing". `PUT /me/preferences` now takes the whole set, and one that is left out is on. It works in the installed app as soon as this is live.
- The list of signed-in phones shows the app version of today (it kept the one from the day of signing in), and the maker's name once ("TECNO CN5").
- No migration.

## Eight more pages for the app (28 Dec 2026)

- New for the app under `/api/v1/admin`: subjects, timetable, fee invoices, generate fees, bulk SMS and password requests. The website's own controllers answer, so rules, checks and messages are the same. (Homework and diary were there already, for teachers.)
- Saves are done once, however often a bad connection sends them. Not so for a new password: its answer is kept nowhere, so there is no `Idempotency-Key` on that route, and it is sent with `no-store`.
- Homework reminders go to the app's new channel `reminder_alerts`, which shows a banner. An older app shows them in its default channel.
- The website works as before. No migration.

## Boxes open fully inside the app (28 Dec 2026)

- On website pages inside the Android app, "Edit subject" and every other box opened as a thin strip. There the screen-height units (`vh`, `dvh`) are 0, and the boxes were limited with them. The shared dialog now uses a share of the window (`92%`), and no page sets its own height.
- It works in the installed app as soon as this is live. The next app version also gives its pages the right screen height.
- `DialogHeightTest` stops this from coming back. No migration.

## Re-admit in the app: the website's part (28 Dec 2026)

- `GET` and `POST /api/v1/admin/students/{id}/readmit`: what the app's box needs, and the re-admission itself, with the website's own rules. Saved once, however often a bad connection sends it.
- **Searching for a student in the app also finds who left**, after everyone who is here, marked "Left the school", "Passed out" or "(inactive)". This works in the installed app too. The plain list still has only active students.
- The admission alert gives the app the record to open (`errors.left_student`).
- If the student left from **another branch**, the alert names the branch instead of offering a record that cannot be opened from here (website and app).
- No migration.

## A student who left comes back (28 Dec 2026)

**What was wrong:** "Make active again" on a student who had left made him active, but not his place in the class. He was on no attendance, fee or exam list, "Change class" did not help, and in a new session he could not get a class at all.

- **Re-admit** on the student's page: class, section, date and reason; this session or a new one. Always the same record, so results, fees and login stay.
- **Back within 30 days** (Settings → Students, 0 to 365): same admission number, and in the same section the same roll number. Nobody else gets that roll number while he is away.
- **Later than that, or after passing out:** a new admission number, date and roll number. The old number stays in the history, finds him in the search, and is never given to anyone else. The school can choose the other way.
- **Alert:** New admission (website and app) says when the same B-Form, or the same name and father's name, left earlier, with the date and the old unpaid fee, and opens the record. "Another child" is still possible for the same name.
- After an error, the admission form goes to the message itself. On a phone it stopped below it.
- **Old unpaid fees** are shown in the alert, on the page and in the history. They stop nothing. Collect fee now also finds a student who left while something is unpaid. People who may not see fees see no amount.
- "Make active again" is only for inactive students, who kept their class. A class or branch change no longer works on someone who left.
- **Repair:** students who were already active without their place get it back (migration `2027_01_24_000001`, which also adds `students.old_admission_nos`).

**Import of students**

- Empty admission and roll numbers were and are filled automatically, given ones are kept. **Fixed:** mixing both could give a number that a later row brings; the import then stopped halfway.
- All or nothing: if something fails, no student is imported.
- A student who is already here, who left earlier, or who is twice in the file is listed as a problem instead of being brought in twice.

## Forgot password for everybody (28 Dec 2026)

Step 2 of `docs/LOGIN_AND_BRANCHES_BRIEF.md`. Until now "Forgot password" worked only with an email.

- **"Forgot password" takes a mobile number, CNIC, email or username.** An account with an email gets a link there. Everyone else is put on the school's list, and the people who may help get a notification. Someone with an email who typed a number gets both (the email may be an old one). The owner gets only the link.
- **People → Password requests:** who asked, or is locked out after wrong passwords, with one button "Reset password". The new password is shown once, with WhatsApp to the number saved for that person. "Not needed" removes it without a change.
- **Always a new password of their own, never the school's default one**, because anybody can type someone else's number and many people know the default.
- **The same answer for everybody**, given before the work is done, so nobody learns which logins exist.
- **Who sees it:** the owner, and people who may reset passwords, only for their own branches and never for someone who can do more than they can.
- **No flood:** ten taps are one request; the school is reminded after 12 hours; at most 20 notifications per hour for one school.
- A request closes by itself when the person signs in or gets a new password.
- The notification about a locked account goes to the same people and opens this list.
- App: `POST /auth/forgot`.
- Not in this step: the same email in two schools.
- Migration `2027_01_23_000001`: `users.password_requested_at`.

## Parent and student logins for a whole class (28 Dec 2026)

Until now each login was made alone, on the student's page.

- **Students → Parent & student logins:** choose parents or students and a class (or all classes), press one button, print the slips: 8 on an A4 page, with the school's name and logo, login, password, website and app address, and a line in Urdu. Each parent can also get theirs by WhatsApp.
- **One login for each family.** Brothers and sisters share one slip, also from different classes.
- **A different password for each** (letters and digits that are easy to read). The school's default password can be chosen, with a warning.
- **Passwords are never kept readable.** They are only in the answer to the page. Lost slips are made again with new passwords, only for people who never signed in; whoever uses their login is not disturbed.
- Families that cannot get one (no mobile number or CNIC, or a number another account uses) are listed with the reason and a link to the student.
- The page sends 10 people at a time and shows the progress, so a big school does not time out.
- Same permission as before: "create users" (owner; others when it is given to them). Only students of the open branch.
- No migration.

## Teachers' usernames look like an email (28 Dec 2026)

- **Made from the name:** New user fills in `ahmed.khan` while the name is typed or the staff record is chosen; if the school already has it, `ahmed.khan2`. It can be changed before saving. For an account without a username, Edit has "Make one from the name".
- **Shown with the school's code** everywhere: `ahmed.khan@al-noor`, in the form, the users list, the staff pages and the new-login card (next to the mobile number: "0300-1234567 or ahmed.khan@al-noor"). It is only for signing in; no emails can be sent to it.
- The whole login can be typed in the form and in the users search. Another school's code is refused.
- The staff list also shows a login that has only a mobile number (it was empty).
- Existing accounts are not changed. No migration.

## One sign-in page for everybody (27 Dec 2026)

Step 1 of `docs/LOGIN_AND_BRANCHES_BRIEF.md`. Website only; the installed app gets the same rules from the server.

- **`/login` takes a mobile number, CNIC/B-Form, email or username**, for owners, staff, parents and students. Before, it took only an email and the others had to know their school's address. Super Admin still signs in by email only.
- **The password decides the school.** Right in one school: it opens. Right in several: "Which school?" with logo, name, city and role, no second password. The list stays on the server for 5 minutes, works once, and holds only schools where the password was right.
- **Usernames are not personal.** "0001" or "ahmed" can be different people in different schools. A username that several schools use is no longer tried in all of them (website and app): the person adds the school's code, `0001@al-noor`. Before, wrong tries for one person counted against the other, and with the same default password the app offered both schools.
- `login@school-code` works for every kind of login; wrong tries then count only in that school. The 15-minute limit for a username is per school too, and a number counts the same however it is typed.
- A locked person who signs in without choosing a school is told the account is locked, not "too many tries".
- **New-login card:** shows the mobile number first, or a username with the school's code. The user form asks for the mobile number first; an email that is taken says to use the mobile number.
- **The branch used last** opens at the next sign-in on the website.
- After signing in, an address of another school is no longer opened (it was "not found").
- No migration.

## Download page: no GitHub text (27 Dec 2026)

- "Merge pull request #60 from …" is no longer shown as "what's new" on the Download page and in the apps' update card. Only words written for people are shown; without any, the app says "A newer version of the app is ready."
- The two apps can have different versions from now on: taleem-mob publishes only the app that changed.

## Admission numbers: every school has its own short name (27 Dec 2026)

Every school started with `ADM-`, so the first student of each school got the same number and the same username (`adm00001`).

- **Suggested from the name:** Al-Noor School gets `ANS-`. If another school has it, a different one is suggested (`ANSL-` in Lahore). 2 to 6 letters.
- **Never the same in two schools:** the database refuses it (`institutions.admission_code`, unique), also when two schools save in the same moment. The message offers a free one and does not say who has the other.
- **Set once** in Settings → Students. It can be corrected until the first student gets a number, then it is locked.
- A new school that did not choose gets the suggestion with its first student. The admission form says so.
- **Schools with students today keep `ADM-`** until they choose their own, once. Old numbers and usernames never change, and the counting goes on.
- Admission numbers typed by hand or imported are not changed.
- Restoring a deleted school whose prefix was taken since: its numbers stay, and it can choose a new one.
- Migration `2027_01_22_000001`: `institutions.admission_code`.

## SMS phone: the app says which SMS it still has (26 Dec 2026)

- **`held` in `/gateway/jobs`:** the ids of the SMS the phone still has (waiting from a wake-up, being sent, or not reported yet). Every other SMS that is "sending" on this phone goes back into the queue at once, and the phone gets it in the same answer. An SMS inside a wake-up that could not be opened now goes out within seconds, not after 2 minutes.
- An SMS the phone says it has is never handed to it again.
- Apps that do not send `held` work as before (2 minutes).
- **Two phones in one school:** a wake-up can be on its way for up to 20 minutes. Until then only the phone it was sent to gets that SMS back, or both phones could send it.
- When Google refuses a wake-up, SMS the phone collected in the meantime are no longer put back into the queue.
- No migration.

## SMS phone: an SMS inside a wake-up no longer waits for the next one (26 Dec 2026)

Found on a real phone. An SMS that travels inside a wake-up is marked "sending". When the app could not open it, the phone asked for SMS, was told "nothing yet" (such an SMS is kept back for 2 minutes) and went to sleep; the every-minute check only looked for "queued", so nothing woke the phone again. Website only; works with the SMS app schools have installed now.

- **Woken again.** No report 2 minutes after a wake-up with SMS inside: a plain wake-up, 5 minutes later another, then every 15 minutes. The phone then collects the SMS; one that it did send is only reported again, never sent twice.
- **Phones that cannot open them.** A phone that was in contact after such a wake-up but did not report the SMS within 2 minutes gets only plain wake-ups for 24 hours (`sms_phones.plain_until`), so its next SMS go out within seconds. After that the website tries once more with the SMS inside.
- A phone without any contact is not judged: it may be off, or have sent the SMS and report later. Contact of the last 30 seconds is not judged either, because the app sends its kept reports just after it.
- No extra wake-up for a paused phone, at Android's limit, outside sending hours, or for an SMS that is too late.
- Migration `2027_01_21_000001`: `messages.pushed_at`, `sms_phones.sms_contact_at`, `sms_phones.plain_until`.

## Home page: sliding phones with the app's screens (25 Dec 2026)

- **New section after the first screen:** the app's real screens in phones that slide by themselves (every 5 seconds), by swiping, with arrows, dots or the keyboard. The panel changes colour and text with each slide. 8 slides: owner, notices in Urdu, attendance, fee, parent, chat in Urdu, results, diary.
- **Honest:** the pictures come from the app's own screens with sample data, and the page says so. The app's menus are in English; what a school writes can be in Urdu, and the page says that too.
- **Calm:** it pauses when somebody points at it or swipes, has a pause button, and does not move by itself for people who turned animations off. Without JavaScript the slides are a plain list, which is also what Google reads.
- **Light:** no new package. The slider loads only when a visitor scrolls near it; pictures are WebP in two sizes, 10 to 46 KB each. The website's Urdu font is a smaller copy (105 KB instead of 268 KB).
- **Yours to change:** Super Admin → Website → Home → "App screens (sliding phones)". Texts, Urdu line, picture, colour, order, hide.
- **New pictures** come from `taleem-mob` (`ScreenshotTest`, tests `web_…`): save as `public/images/app/{name}-360.webp` and `-640.webp`, and list them in `AppScreens`.
- **Live site:** migration `2027_01_19_000001` adds the section once, after the hero. Nothing else on the page changes.

## SMS expiry: times per type (25 Dec 2026)

A3 of the SMS gateway brief in full; before, every SMS except absence alerts had 3 days.

- **How long an SMS may wait:** absence alert until the end of its day (as before), fee reminder 3 days, any other SMS 24 hours. After that: "Not sent: too late".
- **Only sending hours count.** With sending from 7 AM to 9 PM, an SMS written at 10 AM may wait until 8 PM the next day.
- **Large and slow sends are not cut off.** The time starts when the phone should be done with the whole send. A daily limit, Android's limit or a slow speed can make that days later (planned for up to 3 days).
- "Retry failed" starts the time again. SMS that already wait keep the time they had. SMS companies have no sending hours: every hour counts.

## SMS phone: tell people the truth (25 Dec 2026)

Part 4 of the SMS gateway brief, website part. Works with the SMS app schools have installed now.

- **Alert.** SMS wait and no phone answers for 15 minutes: the owner gets one message in the app and on the website (how many, since when, the likely reason, what to do), and one when it works again. Never through the SMS phone. No alert in sending hours that are off, for a paused phone, or while the phone waits because of its speed or Android's limit. After an incident the next alert comes after 6 hours at the earliest.
- **Clear status:** Connected, Asleep and ready, Not confirmed since …, Not answering, Phone blocks the app, Paused. "Asleep and ready" only when the last wake-up was answered within 5 minutes. (A suspended school cannot open this page; its phone says that the school is paused.)
- **Daily self-test:** a wake-up without an SMS at 3 PM, or when sending hours start again, only while no SMS wait. The last 14 days are shown as dots, with how fast the phone answered.
- **"Wake-ups are being delayed by Android"** when at least a third of 5 or more wake-ups in 7 days came with a lowered priority. Needs the next version of the SMS app.
- **Live site:** migration `2027_01_18_000001` adds columns to `sms_phones` and `message_providers` and the table `sms_phone_checks`. Two new scheduled jobs run in the existing cron.

## SMS settings: sending speed (25 Dec 2026)

- **"Sending speed" for each school phone:** so many SMS an hour (up to 56) or a minute (up to 28). It counts people, not SMS parts. Empty = as fast as Android allows, as before.
- **It can only make a phone slower.** Android's limit (28 SMS parts in 30 minutes) always stays, also when an app reports a higher number: above it a parent can get an SMS twice.
- SMS a minute are spread over the minute, so the phone does not fall asleep in between.
- "Sending slowly … done at about …" and the warning before a large send count with the speed and say what makes it slow. The app gets `paced_by`.
- Only for school phones. An SMS company has its own limits.
- **Live site:** migration `2027_01_17_000001` adds `rate_count` and `rate_unit` to `sms_phones` (empty for every phone).

## SMS phone: Android's SMS limit (25 Dec 2026)

A4 of the SMS gateway brief, website part. Works with the SMS app schools have installed now.

- **Never above the limit.** Android lets one app send about 30 SMS in 30 minutes and counts every part of a long SMS. A phone now gets at most 28 parts in any 30 minutes (`SmsPace`), in wake-ups too. Failed SMS and SMS the phone still holds count. A phone without room is not woken for nothing.
- **The app may count itself:** `parts` in `/gateway/jobs`, `sms_pace` in the heartbeat (a raised speed chosen in the app) and `wait_seconds` in a report.
- **"Limit reached" is never a failure.** The whole phone waits 30 minutes; another phone may send those SMS at once.
- **"Sending slowly: 142 waiting, done at about 11:40 AM"** in SMS settings, on the message's page and in the app's state. The time counts all phones of the school, sending hours and daily limits.
- **Warning before a send that takes longer than an hour** (Send messages, a notice with SMS, publishing results), with the advice to add a second phone or an SMS company.
- **Live site:** migration `2027_01_16_000001` adds `pace` and `limited_until` to `sms_phones`. Large sends through a school phone become slower than before, on purpose.

## SMS phone: no lost SMS, no lost connection (24 Dec 2026)

Part 1 of the SMS gateway brief (website only). Works with the SMS app schools have installed now.

- **No signal is not a failure.** No signal, airplane mode, SMS permission off and Android's SMS limit put the SMS back in the queue (next try after 2, 5, 10, then every 15 minutes) and never fail it. Another phone of the same school may send it at once. Reports may carry a `reason` and `not_tried`; reports with only an error text are still understood.
- **"Not confirmed in time" still stops after 3 tries**, because the SMS may have left and a parent must not be texted again and again. A late "delivered" report ends it.
- **A lost wake-up is not a try.** A try is counted when the phone reports it. After two unanswered wake-ups with SMS inside, the SMS stay on the website and the phone gets plain wake-ups. Exception: a phone that reports blocked background internet still gets them inside, because it cannot collect them.
- **A silent phone is woken after 1, 2, 5, then every 15 minutes.** Any contact starts again.
- **A suspended school keeps its phones paired:** 403 `school_paused` (it was 401, which makes the app erase its connection). 401 `phone_removed` only for a phone that was removed. A request without the key (header dropped by the hosting) gets 403 `key_missing`.
- **Dead Firebase addresses:** the website keeps the hash, does not take the same address again, and answers `push_token_bad: true`. An address is dropped only when Google's error is about the address (also for the main app's notifications).
- **Too late is not sent:** an absence alert stops at the end of its day (Pakistan time), any other SMS after 3 days, with the status "Not sent: too late" (`expired`, counted with the failed ones). Expired SMS are never handed out or put in a wake-up, and a wake-up on its way ends with its SMS. "Retry failed" gives an SMS 3 new days, but never revives an absence alert of an earlier day.
- **After "not confirmed" no other phone gets the SMS before its waiting time is over.**
- **`can_wake` is false while `push_token_bad` is true**, so the installed app stays on instead of sleeping without a way to wake it.
- **Live site:** migration `2027_01_15_000001` adds columns to `messages` and `sms_phones` and sets the tries of waiting phone SMS to 0. SMS waiting at that moment get an expiry from the day they were made, so old ones are not sent any more. SMS that already failed are not sent again.

## Website: coaching centre page and school app page (22 Dec 2026)

Items 4 and 7 of the keyword placement plan.

- **New page `/coaching-centre-software`** ("Coaching Centre Management Software in Pakistan"): test series (class and monthly tests, positions, result SMS, question bank with Urdu), a separate fee for every student even in the same batch (links to the fee page), batches as classes or sections, attendance at the start of class, teacher accounts, admissions all year, SMS to parents, the app (links to the app page). Three coaching FAQs (category "Coaching").
- **New page `/school-app`** ("School Management App for Teachers & Parents"): what parents and students see, what teachers do (offline saving included), what the office can do (fees, admissions, staff attendance, notices, notifications), download from taleemerp.net (not Play Store), the separate SMS phone app. Four app FAQs (category "App"): where to download, iPhone (not yet; use a browser), without internet, one login for several children. Buttons go to `/download`.
- **New phone sample** "Parent app (phone)" (`parent-app`) for website sections: a parent's home screen with made-up data, labelled "Sample".
- **Menus:** "Coaching centres" (header Solutions and footer) opens the new page instead of `/solutions#solution-coaching`; the footer Platform list gets "Android app" → `/school-app`.
- Every claim was checked in the website and Android app code (for example: staff attendance in the app needs signal; chat is shown as "if your school turns it on" because it is off by default).
- **Live site:** migration `2027_01_14_000001` adds the pages and FAQs only on a site that already has website content, leaves a page the owner already made at either address alone, moves only menu links still pointing to `/solutions#solution-coaching`, adds the footer link once, and clears the website cache. `down()` removes what it added.

## Website: fee management page and more search wording (22 Dec 2026)

Based on the keyword sheet analysis (items 1, 2, 3, 5 and 6 of the placement plan).

- **New page `/fee-management-software`** ("School Fee Management Software & Fee Challans"): fee vouchers / challans (3 copies, by month, class or section), defaulter list and reports, fee counter for the whole family, receipts and reversal, late fee, discounts and scholarships, SMS reminders, cashbook, parents seeing fees. Four fee FAQs (category "Fees") are shown on it. Every claim was checked in the code; it does not say parents can pay online through TaleemERP, or mention advance payments.
- **Menus:** "Fee management" in the header (Features) and footer now opens the new page instead of `/features#feature-fees`.
- **Home:** title "School Management Software & System in Pakistan | TaleemERP"; the third hero point says it is cloud based and nothing has to be installed.
- **For academies:** the text uses "academy management system", and three academy FAQs are shown (different fees in one batch, teachers see only their own batches, coaching and tuition centres).
- **Pricing:** new section "What does school management software cost in Pakistan?" explaining what decides the quote (students, branches, plan), without prices.
- **FAQ page:** "Can we manage several branches?", "Do we need to install anything?", "Is TaleemERP a school ERP?".
- **Live site:** migration `2027_01_13_000001` adds the page, sections and FAQs only on a site that already has website content (a new installation gets them from the starter content), changes only text still exactly as first written, moves only menu links that still point to `/features#feature-fees`, never touches a page the owner already made at that address, and clears the website cache. `down()` removes what it added.

## taleemerp.net only: docs, defaults and the phone apps' starting address (22 Dec 2026)

- Docs (`ADMIN_MANUAL`, `DEPLOYMENT`, `LAUNCH_CHECKLIST`, `MOBILE_API`, `PERFORMANCE`, `USER_GUIDE`) and the `deploy/update.sh` fallback name taleemerp.net instead of taleemerp.store.
- Phone apps (taleem-mob PR): new builds start on `https://taleemerp.net/` (built-in address, SMS-pairing link host, CI fallbacks), so they no longer need the old domain to find the server.
- `ADMIN_MANUAL`: "Retiring the old domain": keep the redirect until Google's selected canonical is .net, then remove `OLD_APP_URLS` and the domain (or keep it registered so nobody else can use it).
- The redirect from the old domain (`MovedDomain`, `OLD_APP_URLS`) is unchanged: it is what tells Google that .net is the original.

## Website search wording (SEO) and old domain removed from the home page (22 Dec 2026)

- **Page titles and descriptions** now lead with what schools in Pakistan search for, instead of the brand name: "School Management System in Pakistan", "School Management Software for Private Schools", "Academy & Tuition Centre Management Software", fee vouchers / defaulter lists, attendance SMS, result cards, Android app, Excel import, free trial. Titles are at most 62 characters and descriptions at most 160.
- **Main headings:**
  - Home H1: "The simple school management system built for Pakistan."
  - Features: "School management features, all connected".
  - For schools: "School management software, from admission to result card".
  - For academies: "Academy and tuition centre software, with flexible fees".
  - The home intro names fee vouchers, defaulter lists, attendance SMS and result cards.
- **Four FAQs** for common searches (all checked against what the system does): fee vouchers (fee challans) and defaulter list, absence SMS to parents, Android app, moving student records from Excel. The first two are on the home page.
- **Live site:** migration `2027_01_12_000001` changes only text still exactly as first written (edits in Super Admin are kept), adds the FAQs only to a site that already has FAQs (a new installation gets them from the starter content), and clears the website cache. `down()` restores the old text.
- **Old domain:** the sample screens on the home page showed "taleemerp.store" in their address bar. `browser-frame` now always shows the site's own address (from `APP_URL`).
- Not changed: `/login` and `/download` stay "noindex" (app pages). Search Console reports this as information, not an error.
- Keyword choice is based on the wording Pakistani competitors and schools use (no search-volume data was available).

## Contact form: right fields, opens at the form on phones, errors in view (22 Dec 2026)

- **Required fields:** name, school / institution and mobile number (Pakistani format). Email and message are optional. An empty message is saved as blank and shown in the Inbox as "No message: please call back." Requiring a Pakistani mobile also stops most foreign spam bots, like the "To the …/fekal0911 Administrator" message.
- **Phones:**
  - On the Contact page the form is the first thing shown (`data-focus-on-phone`); the page header stays above it.
  - In the contact section the order is heading, form, then call / WhatsApp / email (on large screens the form stays on the right).
- **After Send:** the page returns to the form (`#contact-form`), not the top.
  - With mistakes: a note at the top of the form, each field to fix marked (`aria-invalid`) with its own message, and the cursor in the first one (placed after the browser's own jump on load).
  - When sent: the "Message sent" box is in view.
- Tests: required/optional fields, redirect to the form, error marking, phone focus only on the Contact page. Checked on a 390 px phone screen and on desktop.
## SMS phone: messages from the site go out at once (21 Dec 2026)

Wake-ups worked, but SMS sent from the site went out "after a while" (often 1–3 minutes). Causes and fixes:

- **No wake-up on Send.** `MessagingService::queue()` gave SMS for the school phone to `SendMessages`, which skips them on purpose ("the phone collects them"), so only the once-a-minute sweep woke the phone. Now `queue()` wakes the phone straight after the page (`SmsPhoneWaker::wake`, deferred), and the wake-up carries the SMS.
- **Gap between wake-ups** is 5 s (`GAP_SECONDS`), not 20 s. Each wake-up carries only the SMS waiting at that moment, so the next message needs its own.
- **Sweep:** a phone seen in the last minute was skipped, but in battery-saver mode it sleeps 45 s after its last job, and reports now count as "seen". Now SMS waiting over 40 s (`STUCK_SECONDS`) wake the phone even if it was just seen. An unanswered wake-up is retried after 1 minute (was 2).
- **Phone app** (taleem-mob PR): a wake-up that arrives while the app is already running now ends its current pause (up to 30 s idle, 60 s after a bad connection, 2 minutes after "no signal"), so its SMS go out within a second. The app also tries to start sending when Google lowered the wake-up's priority (Android allows this when battery use is "No restrictions").
- Tests: a message from the site is pushed at once with the SMS inside; a second one 10 s later gets its own wake-up; a stuck one is rescued by the sweep even if the phone was seen; no repeat within a minute. Full suite: 421 passed.

## SMS phone: honest test results and wake-up status (21 Dec 2026)

Seen on a TECNO CN5 (Android 16) after 3 days unused: the test SMS arrived at once, but the website said "Test failed: no phone is connected" and "Not seen", and "Test wake-up" stayed on "Connecting to the school…".

- **Test SMS:** the wake-up now goes during the request (`SmsPhoneWaker::wake(now, force)`, which skips the 20-second gap for a test). If the SMS travelled inside the wake-up (Google accepted it), the result says "Test SMS sent to <phone> inside the wake-up…" instead of "failed". `SendResult` gained an optional `note`. Outside sending hours it says when the SMS will go.
- **Reports count as contact:** `/api/v1/gateway/report` updates `last_seen_at`, so a phone that only sends from wake-ups is not "Not seen".
- **Status:** `SmsPhone::reachable()` covers any phone with a push token, in any mode ("always on" phones get stopped by Android too), that was seen in the last 7 days and while wake-ups are set up. Before it was "battery saver" mode seen in the last 20 minutes. These phones show "Asleep · wakes for SMS". The unused `wakesOnPush()` is removed.
- **Test wake-up page:** waits 60 s by the clock, not by tries, so it always finishes, even after the browser tab was in the background. It shows elapsed seconds, and the final message explains blocked background internet.
- **Phone app** (taleem-mob PR #37): every wake-up gets a final answer, including one that arrives while the app is already running, and it reaches the website within seconds.

## Marketing: personal email style for Gmail's main inbox (19 Dec 2026)

- Emails were landing in Gmail's **Promotions** tab. Bulk-mail signals were removed from the default style:
  - **New setting "Email style"** (`marketing.settings.style`): **Personal** (default) sends plain text only, with no HTML copy, open image, tracked link or `List-Unsubscribe` headers. It ends with one line: reply "stop" to get no more emails (the inbox reader already handles "stop"). **Tracked** is the previous behaviour, with opens and clicks shown.
  - Gmail requires `List-Unsubscribe` only from senders of 5,000+ emails a day; we send at most a few dozen.
  - The old `track` setting is dropped. Saved settings without `style` fall back to Personal.
- **Starter templates rewritten** to read like a personal note: subject "Question about {school}", no website link, fewer advert words, ending with a question. Templates already edited in Super Admin are not touched (migration `2027_01_11_000001`).
- In tracked style, the website link is added under the message when a template doesn't mention it, so clicks can still be counted.
- No setting can guarantee the main inbox: Gmail decides for each person. Replies help most.

## Marketing: delivered, opened and clicked (19 Dec 2026)

- **Delivered:** our mail server accepted the email and no bounce came back within 2 hours (`Outreach::DELIVERED_AFTER_MINUTES`). A bounce marks that email *Not delivered* (`marketing_messages.bounced_at`).
- **Opened (approximate):** marketing emails now also carry an HTML copy (same words) with a 1×1 image `/m/o/{token}.gif`. Loads in the first 20 seconds after sending are ignored (mail scanners). First/last open and count are kept.
- **Clicked:** the website address in the email links through `/m/c/{token}`, which counts the click (also counts as opened) and redirects to the home page.
- Tracking routes are registered outside the web group: no session, no cookies, rate limited, and the same answer for unknown tokens. Tokens are 40 random characters per email, never sent to the browser.
- **Screens:** totals at the top of Marketing (emailed, delivered, opened, clicked, replied), *Opened* / *Clicked* badges on the list, and per email "Delivered · Opened 2× · Clicked" in the conversation.
- **Setting:** Marketing → Settings → "See who opened and clicked" (on by default). Off sends plain text only, as before.
- **Limits, honestly:** opens are approximate. Outlook and some apps block images (missed opens); Apple Mail loads images automatically (opens that may not be real). Clicks and replies are the reliable signals.
- Tests: 5 new (21 in `MarketingTest`).
## Security updates for Symfony and Guzzle (19 Dec 2026)

- `composer audit` listed known security problems in `symfony/http-foundation`, `http-kernel`, `error-handler`, `routing`, `mime`, `mailer` and `guzzlehttp/guzzle`. Updated to the fixed patch releases (Symfony 7.4.27, Guzzle 8.8.1) within the same major versions; only `composer.lock` changed. `composer audit` now reports none. Full test suite passes.

## Marketing: email schools from Super Admin (19 Dec 2026)

- **New Super Admin tab "Marketing"** (permission `platform.marketing.manage`): a list of schools to introduce TaleemERP to, short email templates, and the conversation with each school.
- **Adding schools:** one by one, or import Excel/CSV (columns found by name: school, name, email, phone, city; duplicates and bad emails skipped; first sheet, up to 5,000 rows).
- **Sending (`App\Modules\Marketing\Outreach`):** the scheduler (every 5 minutes) sends waiting emails about 7–10 minutes apart, Monday–Saturday in working hours (Pakistan time), up to the daily limit (default 40). From `MAIL_FROM_ADDRESS` (info@). Each email has its own `Message-ID`, `List-Unsubscribe` + `List-Unsubscribe-Post` (Gmail/Yahoo one-click), and an unsubscribe line. One follow-up after 4 days (setting) in the same thread (`In-Reply-To`/`References`), cancelled when the school replies.
- **Replies (`MarketingInbox` + `ImapMailbox`, new package `webklex/php-imap`, MIT):** reads the info@ inbox over IMAP with the existing mail login, read-only (peek; nothing marked read, moved or deleted). Only replies to our emails (our `mkt-` ids) or mail from a school already emailed are taken; bounces mark the school *Bounced*; "stop/unsubscribe" as the answer unsubscribes. Remembers the last mail seen (UID + UIDVALIDITY), first run looks back 14 days. **Check now** button in Settings.
- **Unsubscribe page** `/unsubscribe/{token}` (48-character random token; opening it changes nothing, the button or one-click POST does; CSRF-exempt for one-click, rate limited, noindex).
- **New tables:** `marketing_prospects`, `marketing_messages`, `marketing_templates` (3 starter templates), added to the site-wide list in `SchoolArchiver`.
- **Tests:** `MarketingTest` (16): access, add/import, spacing, working hours, daily limit, headers, follow-up, reply/bounce/stop matching with a fake mailbox, manual reply, unsubscribe, templates and settings. The real IMAP connection could not be tested here; use **Check now** on the live site.

## One official address for search engines (19 Dec 2026)

- **On the live site, every link the site writes uses `APP_URL`:** canonical, sitemap, structured data, share links and llms.txt (`AppServiceProvider::pinRootUrl()`). It never uses the address a visitor typed (http://, www., the old domain).
- **`www.` of the official address now 301-redirects** to the same page on the official address, like the old domain already does.
- **Why:** Search Console showed "Duplicate, Google chose different canonical than user" with Google picking taleemerp.store. One clean address helps Google move to taleemerp.net, together with Search Console's Change of Address tool (see the admin manual).

## SMS phone: SMS inside the wake-up (19 Dec 2026)

- **What it does:** waiting SMS now travel inside the Firebase wake-up push, so the school phone sends them even when the phone blocks the app's background internet (Data Saver, TECNO/Infinix data control). Nobody needs to open the app.
- **Encryption:** AES-256-GCM with a key the phone made for itself (`sms_phones.push_key`, sent in the check-in over HTTPS, stored with Laravel's `encrypted` cast, hidden). Google only sees ciphertext. `App\Modules\Communication\SmsPushJobs`.
- **What goes in:** up to 10 SMS, as many as fit in about 3 KB of ciphertext. They are claimed for that phone (like `/gateway/jobs`) and the push lives 20 minutes.
- **Safety nets:**
  - If Google rejects the push, the SMS go back to the queue and a plain wake-up is sent.
  - If the push is lost or cannot be read, `/gateway/jobs` hands those SMS to the same phone again after 2 minutes; the app's sent ledger prevents a second SMS.
- **Who gets it:** the most recently seen phone with a key, per school. Other phones, older app versions and phones with SMS permission off get plain wake-ups as before.
- Migration `2027_01_08_000001_add_push_key_to_sms_phones`.

## SMS phone: every SMS exactly once, sending hours (19 Dec 2026)

- **No more double SMS:**
  - Unconfirmed SMS now go back to the queue after **30 minutes** (was 10). The SMS app keeps unconfirmed results and sends them on its next contact.
  - A late "sent"/"delivered" report for an SMS that was already put back in the queue now counts it as sent. This applies only to the same school's messages that no other phone has taken.
  - Before, a phone with a bad connection could make the website hand the same SMS out again.
- **Sending hours:** SMS settings → edit the school phone → "Do not send at night" (e.g. 21:00–07:00, Pakistan time).
  - In those hours SMS wait; the phone is not woken and gets no jobs. It is woken when sending hours start.
  - The phone app shows "Night hours: N SMS wait until 7:00 AM" (`quiet_until`, `quiet_until_label` in the phone's state).
- Companion app change in taleem-mob (outbox and sent ledger). The comparison with other open-source gateways is in `taleem-mob/docs/SMS_GATEWAY_COMPARISON.md`.

## SMS phone: why a woken phone did not send (19 Dec 2026)

- **The SMS app reports two new facts in its check-in**, shown on the phone card under SMS settings:
  - `bg_data`: whether Data Saver or the phone's settings block its background internet. When blocked, the card explains the fix on the phone.
  - `last_wake`: the last wake-up and its result.
- **An unanswered wake-up is retried every 2 minutes** (was 5) while SMS are waiting, and the phone counts as quiet after 1 minute (was 2).

## Search engines and AI assistants (18 Dec 2026)

- **Structured data (schema.org JSON-LD) on every public page**, built only from the site's own content:
  - Organization (contact and social links only if set), WebSite, WebPage, SoftwareApplication (features from the Platform menu);
  - BreadcrumbList on inner pages;
  - FAQPage with exactly the FAQs visible on that page.
  - No ratings, prices or customer counts are invented.
- **`/llms.txt`** (llmstxt.org): a plain Markdown summary for AI assistants, built from the live pages, plans (limits and trial; prices "on request") and FAQs, plus contact details only when set. Updated with any website edit.
- **Share picture** `public/images/og-default.png` (1200×630, drawn by `tools/og_image.py`), used when a page has none. Also `og:locale en_PK` and Twitter title/description.
- **Settings → Search engines and AI:** paste the Google Search Console and Bing Webmaster verification tag (or just its code); it is added to every public page. The section also gives the sitemap address and a "Tell search engines now" button.
- **IndexNow:** any website edit tells Bing (used by ChatGPT search and Copilot), Yandex and others within about 10 minutes; also once after a domain move. Live site only. The key is published at `/indexnow-key.txt`.
- **robots.txt (live):** points AI assistants to llms.txt and closes one-time and private pages (register/quote done pages, password reset, preview links, API, health).
- **Sitemap:** no longer lists the sign-in and sign-up pages, which are `noindex` app pages (Google reported them as "Submitted URL marked noindex").

## Other websites cannot use the sign-in API (18 Dec 2026)

- **Other websites can no longer use the app's API from a visitor's browser.** `config/cors.php` used Laravel's default (`*`), so a look-alike site could sign visitors in through `/api/v1/auth/login` from its own page and read the answer. Only this site's own address (and `OLD_APP_URLS`) is allowed now. The phone apps are native, so CORS does not apply to them. Checked in a real browser: the call from another address is blocked, and framing the login page is blocked (`frame-ancestors 'self'`).

## Account lock after wrong passwords, with alerts (18 Dec 2026)

- **3rd wrong password within 24 hours:** email to the person ("Was this you?", only if they have an email) and to the new **Settings → Security → Security alert email** (else every super admin).
- **5th:** the account is locked, on the website and in the app.
  - Even the right password is refused until a reset: Forgot password, the school's Reset password (which also unlocks), or Super Admin → **Security** (*Send reset link* / *Unlock*).
  - The school's owner and those who may reset passwords get a bell notice. The Users list shows "Locked — reset password".
- Each try records time, network, device and website/app. Alerts and the Security page say what the pattern looks like: script or hacking tool, several networks, faster than a person, or forgot password.
- **Counting:** a correct sign-in resets the count, and tries older than 24 hours are forgotten. Counts are kept in the database, so clearing the cache or changing network does not reset them.
- **Unknown logins** get the same lock message after 5 tries, so the lock never reveals which accounts exist. The lock message comes before the 1-minute speed limit.
- **Super Admin alert emails** are capped at 30 an hour, then one "many alerts" email. Emails are queued, so they never slow the sign-in answer. Every lock, unlock and reset link is in the audit log.
- New email templates "Wrong password alert (to the person)" and "Security alert (to you)", switchable under Emails.
- Migration `2027_01_07_000001_add_account_lock_to_users` adds `failed_logins`, `failed_login_log` and `locked_at`.

## Off-server backup copy, separate pre-update backups (18 Dec 2026)

- **System status → Off-server copy:** every nightly backup is also emailed as an AES-256 encrypted `.zip` (open with 7-Zip or WinRAR) to an address the super admin chooses.
  - The backup password is stored encrypted with APP_KEY. It is never shown again, never sent to the browser, never in the email, the logs or the audit log.
  - "Send a copy now" makes a fresh backup and sends it.
  - Copies over 15 MB (`BACKUP_EMAIL_MAX_MB`) are not attached; an email asks you to download that night's file instead.
  - Failures are recorded and shown; a new "Off-server copy" status tile turns to Attention when the copy is not set up, failed, or is over two days old.
  - New email template "Nightly backup copy (to you)" in the same branded design.
- **Pre-update backups are kept separately.** `update.sh` now writes `taleemerp-before-update-…` (marked "Before update"), keeping the last 5. Nightly backups keep their own 14, so many updates in one day no longer push out nightly copies. The Backups health check looks at nightly backups only.
- Fixed: "Back up now" showed no confirmation message.
- Fixed: form error messages could not show on System status, because the page's log list was also called `errors`. It is now `logErrors`.

## Search pages and settings (18 Dec 2026)

- **Search box in the top bar** (Ctrl+K, ⌘K or `/`): finds every menu page and the sections inside pages — each Settings tab (e.g. "Record locking", "Fee rules and late fee"), Default password, My account → Change password, and on Super Admin the Settings and System status sections. Arrow keys and Enter, or tap on phones.
- Understands everyday words, including Roman Urdu ("hazri", "tankhwah", "challan", "natija", "chutti"). Extra words and in-page sections live in `resources/js/components/shell/search-index.ts`.
- Shows only what the person may open (same rules as the sidebar, now shared in `use-visible-nav.ts`); locked plan features point to Subscription. The server still checks every page.
- School Settings and My account tabs now follow the address (`settings#attendance`), so links, search and refresh open the right tab.

## School default password, principal resets, owner-only email confirmation (18 Dec 2026)

- **Default password** (Users page, for the owner and anyone who may reset passwords): given to every new login and every password reset — staff, parents and students. Everyone must choose their own at first sign-in (the same password is refused). Stored encrypted with APP_KEY, never in plain text, never sent to the Settings page or written to the audit log. Without one, a random password is made as before.
- **Principals can reset passwords** (new permission "Reset passwords", given to principals): staff on the Users page, parents and students on the student's page. A reset also signs the person out of the phone app. Never the owner's, and never an account that can manage accounts or school settings in ways the principal cannot. Every reset is in the audit log.
- **Email confirmation (if switched on) only applies to school owners.** Accounts a school creates count as confirmed.

## Automatic updates retry until they finish (18 Dec 2026)

- `auto-update.sh` now compares GitHub with `REVISION`, which `update.sh` writes only at the very end. An update that stopped half-way (new code, but website files not copied yet) is tried again a minute later instead of being skipped. This is what left the new email pictures missing after the move.
- Both scripts set a full `PATH` (cron jobs get a short one) and `update.sh` also finds Composer at `~/bin/composer`, with a clear message if it is missing.

## Email design v2 and "Confirm email address" switch (18 Dec 2026)

- New look for every email, following the reference concept in TaleemERP colours: header with logo and tagline (`EMAIL_TAGLINE`), an illustration per email (envelope, lock, receipt, calendar, bell; PNG in `public/images/email`, drawn by `tools/email_art.py`), large centred title and subtitle, rounded button with arrow, a "Need help?" box (support email and WhatsApp from `CONTACT_EMAIL` / `CONTACT_WHATSAPP`), "Best regards, The TaleemERP Team", social links only if `SOCIAL_*` are set, and a soft wave at the bottom.
- **Confirm email address** can now be switched off on Super Admin → Emails. It is the same switch as Settings → Security → "Require email verification": off means nobody has to confirm their email. Password reset stays always on.

## Professional emails, managed by the super admin (18 Dec 2026)

- Every platform email now uses one branded design: logo (or app icon + name), brand colour, clear button with a copy-able link, facts table, plain-text version, footer saying who it is from and why, and Reply-To your support address (`CONTACT_EMAIL`) for school emails. Works in Gmail, Outlook, Apple Mail and phones.
- Rewritten, friendlier wording: application received, welcome (account ready), application not approved, password reset, confirm email, payment approved / not verified, subscription ending / ended / paused, and the three super-admin alerts.
- **Super Admin → Emails**: each email with an on/off switch, **Preview** (exactly as it arrives, sample values) and **Test** (sends it to you, marked [Test]). Password reset and email verification are always on.
- "Inbox, not spam" check on the same page: SPF, DKIM (Hostinger `hostingermail-a/b/c`) and DMARC for the sending domain, with the exact record to add when one is missing.
- The Settings → "Send test email" button now sends the branded welcome email.

## Moving between two hosting accounts (17 Dec 2026)

- `export-site.sh --final` keeps the old site closed after the export (real move); without it the site reopens (practice copy).
- The move file also carries the Firebase key file and the apps for download (`public_html/downloads`). The installer puts them in place and changes `/home/<old user>/` paths in `.env` to the new account's home folder.

## Backups keep up with future changes (17 Dec 2026)

- New tables need no setup: the nightly full backup takes every table, and a school's backup finds every school table by itself (`institution_id` or a foreign key to one). A new test fails in GitHub if a table is ever in neither the school backup nor the site-wide list, so school data can't be left out by accident.
- An older school backup restores after later updates. If a column added since then must have a value and has no default, restore fills an empty one (or `restored-<id>` where it must be unique) instead of failing. Tested by restoring a backup with columns removed.

## Record locking (17 Dec 2026)

- Settings → **Record locking** (school admin only, permission "Change attendance and record-locking rules"): for **student attendance, staff attendance, exam marks (before publishing), homework and diary**, choose **Always editable**, **Editable the same day only** (until midnight, Pakistan time) or **Read-only after saving** (with 10 minutes to fix a typing mistake).
- A locked record can be corrected by the owner and anyone with the new permission **Correct locked records** (given to principals), always with a reason; the change and reason go to the audit log. Everyone else sees a lock icon and read-only fields. Website and app use the same rules.
- Diary counts from when parents could see it (drafts are always editable). Marks not entered yet can always be typed; after publishing, marks stay locked as before (principal corrects).
- Replaces the old "Lock attendance after it is submitted" switch: schools that had it on get "Read-only after saving" for student attendance, schools that had it off get "Always editable". Everything else starts as "Always editable", so nothing changes until the admin chooses.

## Unmarked attendance becomes absent automatically (17 Dec 2026)

- Settings → Attendance → **Days nobody marked**: separate switches for **students** and **staff**, and a time (default 6 pm). On each working day after that time, a section whose register was not taken has every student marked absent, and staff with no attendance are marked absent, with the remark "Not marked (absent automatically)".
- Skipped: days off (Settings → School day), Calendar events of type **Holiday** (for everyone, or for students / staff, for the branch or the whole school), staff on approved leave, people who had not joined yet or had left, students admitted later. No absence SMS is sent for these marks, and they can be corrected like any other (locked registers need "Edit locked attendance" and a reason).
- Counting starts on the day it is switched on (older history is never filled in); if the server misses a run, up to 7 days are caught up.
- With the staff switch on, those days count in payroll like any absence (Payroll rules decide the deduction).
- New permission **Change attendance rules** (owner only by default). The Attendance tab of Settings needs it as well as "Edit institution settings".

## Payroll: clear message instead of "Page not found" (17 Dec 2026)

- Staff with no salary are left out of payroll. A month where nobody had a salary had no payslips, so **Payslips** opened a "404 Page not found". Now the payroll page lists who has no salary (each name opens their Salary tab) and says to press **Recalculate** after setting them. Payslips, Excel and Bank sheet appear once there is something to print, and an old print link goes back to the payroll page with the same explanation.

## Easy move to a new host or domain (17 Dec 2026)

- **One-command installer** `deploy/install.sh`: asks only for the domain, the database details (password hidden) and, when moving, the move file from `deploy/export-site.sh`. It gets the code from GitHub (`release` branch), installs Composer if missing, writes `.env` (keeps the old `APP_KEY`, mail, Firebase and SMS keys; puts in the new domain and database), restores the data and files, connects `public_html`, and prints the two cron jobs. Safe to run again; asks before replacing existing data; says where it stopped if something fails.
- **`php artisan taleem:doctor`**: checks PHP and extensions, `.env`, both databases, pending migrations, super admin, folders, website folder, cron, queue, email, Firebase, and that the site opens over HTTPS. Each problem comes with its fix.
- **Domain change without breaking anything:** keep the old domain pointing at the site and list it in `OLD_APP_URLS`. Pages on the old address go to the same page on the new one (301); the API keeps answering there and tells the apps the new address (`X-Taleem-Base-Url`), so installed apps switch by themselves. `php artisan taleem:change-domain old new [--apply]` changes saved links in the data (previews first; email addresses untouched).
- GitHub keeps updating the new server: only the `HOSTINGER_SSH_*` secrets change, plus the `TALEEM_DOMAIN` / `TALEEM_API_URL` variables in taleem-mob after a domain change. See [MOVING_HOSTING.md](MOVING_HOSTING.md).
- The admin website-pages screen and the registration page no longer have `taleemerp.store` written in.

## Closing, deleting and restoring a school (17 Dec 2026)

- Super admin → institution → **Close or delete this school** (permission `platform.institutions.delete`, type the school's name to confirm):
  - **Close school**: everyone is signed out (website and app), nobody can sign in, waiting SMS are cancelled, background jobs skip it. All data stays for **90 days**; **Reopen** puts it back in one click. A backup is made at once.
  - After 90 days (scheduler, daily 02:00 PKT) or with **Delete permanently**: a fresh backup is made and **checked**; only then is the school removed (all its tables, linked rows, audit log and uploaded files). If the backup fails, nothing is deleted.
  - **Erase on the school's request** (type ERASE): deleted with no backup kept; earlier backups of it are removed too.
- **School backups** page: closed schools with their deletion date; every backup (download, delete, upload). **Restore** checks first (school still exists, web address taken → choose a new one, a login email now used by another account) and then brings the school back with the same ids, so users sign in with their old passwords and every link works.
- Backup file: encrypted ZIP (AES-256, key derived from APP_KEY, so keep APP_KEY): every table with this school's `institution_id`, tables linked to them by foreign keys (found automatically, so new tables are included), the audit log, and the uploaded files, with checksums. Restores tolerate columns added or removed in later versions.

## Faster page changes after idle, principal corrections, login hardening (17 Dec 2026)

- **Speed:** shared hosting stops idle PHP processes, so the first click after a quiet spell took 5–8 s. The scheduler now calls `/warm` every 2 minutes (no session, no login), which keeps a process running, the database connection open and, after a restart, compiles the main code into OPcache. Open pages call it the moment the person comes back (mouse, keyboard, touch, returning to the tab) after 2 quiet minutes. Menu links load the page on hover.
- **Published results:** marks stay locked; the principal (new permission "Correct marks after results are published, and unpublish") corrects them directly with a required reason. The class is recalculated at once, the change goes to the audit log ("Hira: 30 → 45. Reason: …"), and parents already sent the result can be sent the corrected one ("Corrected result: …") from the exam page. Only the principal can unpublish.
- **Login security:** tested against SQL injection (website, school and app logins), CSRF, XSS, session fixation, open redirect, extra fields, brute force and account guessing. Added: one address may fail 100 times in 15 minutes across all names (stops password spraying); one login may fail 15 times in 15 minutes from all addresses together; unknown logins take as long as wrong passwords (no account guessing by timing); the site answers only to its own domain (forged Host headers cannot change password-reset links); login cookie is HTTPS-only by default on https sites. Automated tests in `LoginSecurityTest`.

## Result SMS to parents, and "Test wake-up" for the SMS phone (17 Dec 2026)

- After results are published, every parent gets their child's result by SMS: one SMS per child (two children = two SMS), worded by result: **top 3 position**, **passed**, **did not pass** (with the weak subjects). Marks, percentage, grade and position come from the result. Works for every exam type (term, test, monthly, scholarship test...).
- Sent by the server's scheduler a chosen time after publishing (default 30 minutes; Settings → Notifications). Nobody needs to keep the website open. Unpublishing before then stops it; the exam page shows when it goes, with **Send now**, **Don't send**, and afterwards **Send again to everyone** (after a correction). Parents already sent are never sent twice.
- New editable templates in Communication → Message templates: Result: top position / passed / did not pass, with {exam_name} {obtained} {total} {percentage} {grade} {position} {result} {failed_list} {subject_marks}.
- SMS settings → each school phone shows whether wake-ups are ready, and **Test wake-up** sends one and shows whether the phone answered (and how fast).

## Fee increase / decrease for many students (17 Dec 2026)

- Fee structure → **Increase / decrease fees**: change every student's own fee for one fee head by rupees or percent (Rs 2,000 + 1,000 = 3,000; Rs 3,000 + 1,000 = 4,000), in all or chosen classes, with optional rounding.
- Preview every student first: untick students who keep their fee (special relaxation) or type their own new amount. Discounts stay; each change is kept in the student's fee history with the reason and start date. Optionally changes the class fee for new admissions too.

## Question bank, phase 4: answer key, templates, reports (17 Dec 2026)

- Mark the correct option and add answers in the paper editor; **Answer key** prints a teachers-only answer key and marking scheme, and lists questions still missing an answer.
- Paper generator templates: Monthly / Midterm / Annual starting points, and **Save template** for the school's own.
- Question bank **Reports** for schools and super admin: by type and difficulty, class × subject counts, thin chapters, most used questions, questions from schools.

## Question bank, phase 3: paper generator (16 Dec 2026)

- **Generate from bank** on Question papers: 4 steps (paper, chapters, how many of each type, versions). Skips questions the school used recently, spreads questions over the chapters, follows the difficulty mix, and makes Paper A/B/C (same questions mixed up, or different questions).
- In the paper editor every bank question can be **replaced** in one click (with Undo) or **chosen** from the bank list; sections can **add from bank**; teachers can change any question and **save** their own or changed questions to the school bank (duplicate check included).
- Question use is counted per school.

## Question bank, phase 2: import, and no approval at schools (12 Dec 2026)

- **Import many questions** from our Excel/CSV template or by pasting a numbered list. A review screen marks every question (new, already in the bank, very similar, repeated, needs fixing) before anything is saved. Missing chapters are created.
- **School questions need no approval.** They can be used at once, and every new one reaches the super admin under "From schools" automatically. Schools see no review status.
- **Super admin can correct a school's question** before adding it to the shared bank ("Edit, then add"). The school's copy is unchanged.
- Similar-question check tuned: a one-word definition is no longer "very similar" to every longer question that uses the word.

## Question bank, phase 1 (12 Dec 2026)

- New **Question bank**:
  - a shared bank kept by the super admin (`/admin/question-bank`) plus each school's own bank (Examinations → Question bank);
  - summary cards, filters (subject, class, chapter, topic, type, difficulty, marks, status, source), search;
  - add, edit, approve, delete; chapters and topics;
  - schools can send questions to the shared bank for review.
- **Duplicate check without AI**: the same question, even asked differently ("Define X" / "What is meant by X?"), can't be added twice. Very similar ones need "save anyway". Works for English and Urdu. See `docs/QUESTION_BANK.md`.
- Migration: `qb_subjects`, `qb_chapters`, `qb_topics`, `qb_questions`. New permissions are given to existing principals, vice principals, exam controllers and teachers.

## App phase 4: staff attendance and results from the app (12 Dec 2026)

- `GET/POST /api/v1/admin/staff-attendance`: the website's own staff attendance page and save (same checks: active staff of the branch, no future dates, check-out after check-in).
- `GET /api/v1/admin/exams/{exam}/results`, `POST …/results/calculate`, `POST …/publish`, `POST …/unpublish`: the website's own results steps. Publishing still needs calculated results, and published results are locked until unpublished.

## App phase 3: fees and expenses from the app (12 Dec 2026)

- `/api/v1/admin/fees/collect` (find student, family invoices, take payment), `/fees/payments` (receipts), `/fees/receipts/{group}/pdf` and `/reverse`, `/fees/students/{id}/message`, `/expenses` (list, add with bill photo, approve/reject). These reuse the website's own fee and expense controllers, so the checks are the same: receipt numbers, discount permission and reason, "more than due", wallet reference, reverse reason, expense approval.
- **Fix:** saving an expense with a bill photo failed with a server error (website and app). The bill is now saved as a file.

## App phase 2: admission from the app (12 Dec 2026)

- `GET /api/v1/admin/students/new` and `POST /api/v1/admin/students` use the website's own admission form and save. The rules are the same: required family details, duplicate check with "admit anyway", plan student limit, automatic admission and roll numbers, class fee structure, optional or required photo.
- Needs the `students.create` permission. A repeated tap with the same `Idempotency-Key` admits once.

## App downloads skip the CDN cache (12 Dec 2026)

- Download links carry the version (`taleemerp.apk?v=83`), so Hostinger's CDN can never hand out an old app file after a new release.

## Website pages inside the app (12 Dec 2026)

- Website pages the app has no screen for now open **inside the app**, already signed in, in "app mode": no website sidebar or header, so they look like app screens. App mode is turned on only by the app's one-time link (`POST /api/v1/web-link` with `embed: true`). A normal website visit always shows the full website.

## App phase 1: sign in without the school, website pages from the app (12 Dec 2026)

- **Sign in from the app without choosing the school first.** The school is found from the login and password. If they work in more than one school, the app asks which one. Website login pages are unchanged.
- **"Open on website" from the app is already signed in.** The app asks for a one-time link (`POST /api/v1/web-link`). It works once, for 2 minutes, only inside the person's school and only for plain paths. The website's normal permission checks still apply.
- The app plan is in the app repo: `docs/MOBILE_PLAN.md`.

## Scale fixes after the load test (12 Dec 2026)

- **Phone notifications to big audiences go out in waves** (1,000 people a minute by default, `PUSH_WAVE_PER_MINUTE`), so a whole school does not open the app in the same second. New **Urgent** switch on notices: every phone at once (e.g. school closed today).
- **Repeat app opens are much cheaper:** when nothing changed for the school, the app gets "no change" at once without the screen being built again, and a screen just built is reused for 30 seconds. Any change for the school (attendance, fees, results, notices…) shows immediately. About twice the capacity in the load test; see `docs/PERFORMANCE.md`.
- Run `php artisan migrate` (new `push_outbox.send_after`, `notices.is_urgent`).

## SMS phone battery saver (11 Dec 2026)

- **The school SMS phone no longer has to stay awake all day.** In the new **Battery saver** mode (the default) the TaleemERP SMS app sleeps. When SMS is queued, the website sends the phone a silent high-priority Firebase push — the same way WhatsApp is woken for a new message. The app wakes, sends what is waiting, waits 45 seconds for delivery reports, then sleeps again.
- Every 15 minutes Android runs a light check-in (battery, signal, push address), which also sends anything still waiting. In addition, every minute the website re-wakes a phone that still has SMS waiting (at most every 5 minutes).
- SMS settings show **"Asleep · wakes for SMS"** instead of "Not seen". "Check connection" says the phone is asleep and wakes it.
- **Always on** is still available in the app (fastest; keep the phone on charge).
- Needs phone notifications (Firebase) set up on the website. Without it the app says why and stays on.
- New optional GitHub secret `FIREBASE_SMS_APP_ID`: the Firebase app id of the Android app `store.taleemerp.gateway` (falls back to the main app's id).

## SMS phone fix (11 Dec 2026)

- **"Check connection" and "Send test SMS" for the School phone showed a 500 page.** The phone driver was missing one required function, so PHP could not load it. Fixed, with a test that loads every SMS driver.
- **Phone shown offline when its screen is off:** the TaleemERP SMS app now keeps the phone awake while sending is on, and shows phone-specific steps (TECNO/Infinix/itel, Xiaomi, Oppo/Realme/Vivo, Samsung) under "Keep sending with the screen off". Website messages point to these steps.

## Feedback round after Phase 11 (11 Dec 2026)

- **Class names:** "Add class" now has a themed list of common Pakistani class names grouped by stage — Playgroup to Class 8, 9th/10th Science (Biology/Computer) and Arts, and 1st/2nd Year FSc Pre-Medical, Pre-Engineering, ICS, I.Com, FA and General Science. The level fills in by itself (9th = 9, 1st Year = 11, 2nd Year = 12). Any other name can still be typed.
- **One themed suggestion box everywhere:** the browser's dark, unstyled suggestion lists are replaced on Designation (staff), Book and Inventory category, Guardian relation, FAQ category and Menu link.
- **Text colour on small green buttons** (e.g. "Enter marks" on the exam page) was dark grey; it is white again. Cause: the class-name merger treated our `text-small` size as a colour and removed the white text. Fixed once for the whole site.
- **Question papers:** new **Answer lines** switch. Turn it off for older classes that write on a separate answer sheet; the preview, print and PDF then show questions only.
- **Themed file picker** (tap to browse or drop a file, shows name and size, remove button) on Notices, Diary, Homework, hand-in homework (portal), student and staff documents, expense/income bills, student import and custom fonts.
- **Clearer photos and screenshots:** uploads keep **2400 px** on the longest side (was 1600) — a full A4 page at about 200 dpi, so small print and handwriting stay readable. Screenshots stay PNG (sharp text). Camera photos are JPEG at quality 82. PDFs are never changed. Teachers' photos on the website are now shrunk before upload too, so a big phone photo no longer hits the 5 MB limit.
- **Promotion:**
  - "Promoted to class" and its section only appear when at least one student is set to Promote. Repeat keeps the same class; Left and Pass out need no class.
  - A short guide explains each choice. **Pass out** means finished school (completed the last class), not "going to the next class".
  - New **Suggest from exam results**: pick an exam and students who passed are set to Promote (Pass out in the last class) and students who failed to Repeat. Each student's result shows beside their name. You can still change anyone.
- **Results:** recalculating no longer fails when a student moved to another class after the last calculation.

## Phase 11 — Apps from the website, self-update, layout fixes (11 Dec 2026)

- **/download page:** both Android apps (TaleemERP and TaleemERP SMS) with version, size, date, a QR code and simple install steps. It says "not available yet" until files are uploaded. The login page links to it.
- **App version check** `/api/v1/app/latest?app=main|sms`: the apps read it to update themselves. Releases are the `.apk` + `.json` files in `public_html/downloads/`, made by the app build.
- SMS settings and the phone-camera QR help page link to the download page when the SMS app is uploaded (`SMS_APP_URL` still works).
- **Wide screens** (big monitors or a zoomed-out browser): the student and user forms show their sections in two columns, and attendance registers show two students per row.
- **Phones:** fixed fields running off the screen on Registration, the student form's guardian button, the Calendar, the login page, and 10 pages with the same grid pattern.

## Phase 10 — Speed, waiting list (11 Dec 2026)

- **Sign-in, sign-out and saving no longer wait for the audit log:** audit entries are written after the page is sent. System status gets an **Audit log database** check (connect time, last failure), and **Slow pages** now names the slowest query.
- **Keep-warm:** the scheduler visits `/up` every 5 minutes on production, so the first visit after a quiet spell is not a cold start.
- **Waiting list for new schools:** after registering, the school sees a card with:
  - its application number and its place in the queue (real count);
  - the steps ahead, and that **we will contact them**;
  - how to reach us.
- New page **/register/status**: check an application with its number and email. The login page links to it.
- Fixed: the chat list failed for teachers and parents with several chats (one class lookup per chat). Now it uses a few batched queries.
- Measured results in `docs/PERFORMANCE.md`. 301 tests pass.

## Mobile Phase 9 — Parent–teacher chat and the rest of the school in the app (11 Dec 2026)

- **Parent–teacher chat (website + app), switched off by default.** Settings → Chat:
  - **on/off**: while off, nobody can see, read or send chats, not even old ones, and switching on brings them back;
  - who parents can message: all of their child's teachers, or the class teacher only;
  - whether parents can start a chat (or only reply);
  - whether the **owner and principal can read all chats** (everyone sees a note when they can);
  - **quiet hours** (default 9 PM–7 AM): messages still arrive, but phones are not buzzed.
- Teachers: **Communication → Parent chat**. Parents: **Portal → Messages**. Both pages check for new messages every few seconds; phones get a push.
- A parent can only reach the teachers who teach their own child now. When a teacher stops teaching that class, the old chat stays readable but closed.
- New permissions: *Chat with parents of own classes* (Teacher, Class Teacher) and *Read all parent–teacher chats* (Principal, Vice Principal). Existing schools get them automatically.
- **App endpoints** for marks entry, period attendance, leave (apply / approve), the school calendar (families see family events only), the library (child's books, issue/return), certificates, inventory, classes, exams and reports. The website pages and the app use the same queries and checks (`respondPage`).
- Tests: `ChatTest` (6), plus app tests for marks, periods, leave, library, calendar and owner views. 297 passing.

## SMS phone: connect by QR (11 Dec 2026)

- **"Connect a phone" shows a QR code** next to an 8-digit code. The code alone identifies the school, so the TaleemERP SMS app connects without anyone typing a school address, and it shows the school name.
- Scanning the QR with a normal camera opens `/sms-pair`, a small help page with the download link (not indexed by search engines).
- The phone tells the website when its SMS permission is off; the phone card then shows it in red.
- A code typed with the wrong school address (older app) is refused.
- New package `bacon/bacon-qr-code` (QR as a small SVG, made on the server).

## Mobile Phase 8 (backend) — School phone sends SMS (11 Dec 2026)

- **New SMS option "School phone (TaleemERP SMS Phone app)".** Any Android phone with a SIM and an SMS package sends the school's SMS: absence alerts, fee reminders and bulk messages.
- **Pairing with a 6-digit code:** SMS settings → Connect a phone. The code works once, for 10 minutes. The app reports the phone's model, Android version and **SIM cards** by itself. No passwords.
- **How it works:**
  - The phone collects waiting SMS every 5 seconds while there is work, and every 30 seconds when idle.
  - It sends them from its SIM and reports sent / delivered / failed. The outbox updates the same way as for SMS companies.
  - Messages are claimed in a locked transaction, so two phones never send the same SMS.
  - If a phone switches off before confirming, its SMS go back to the queue after 10 minutes (failed after 3 tries).
- **Settings for each phone:** online status, battery and charging, network, last seen, sent today; **which SIM to send from**; **daily limit** (default 200, to stay inside the SIM package); pause / resume; remove.
- **Security:** each phone has its own long key (only a hash is stored), the school comes from that key, and a removed phone stops working at once.
- `SMS_APP_URL` (optional) shows a download link for the app in the pairing steps.
- **Tests:** `SmsPhoneGatewayTest` (3); the route safety test now also checks the phone routes. Full suite 285 passed.

## Mobile Phase 7 (backend) — Owner/admin app API (11 Dec 2026)

- **Admin API (`/api/v1/admin`):**
  - Dashboard: students, admissions this month, staff, today's attendance, fees (today, this month, owed, overdue), hand-ins waiting, plan.
  - Student search (name, admission no, father's name, or the student's or a parent's phone) and student profile (contacts, attendance this month, fees and open invoices, latest result).
  - Staff with phone and today's mark; today's fee receipts and overdue families; notices list, post and remove.
- **Same figures everywhere:** today's attendance and fee numbers moved into `DashboardMetrics`, used by the website dashboard and the app.
- Posting and removing notices from the app uses the website's own controller (same audience rules, notifications and messages).
- **Privacy:** the app gets phone numbers only, never CNIC, B-form, medical notes, salaries or bank details.
- **Teacher and admin screens refuse parent and student accounts (403).**
- **Tests:** `AdminApiTest` (4, including a student signing in and seeing only their own data). Full suite 282 passed.

## Mobile Phase 6 (backend) — Teacher app API (11 Dec 2026)

- **Teacher API:**
  - Today: my periods, registers to take, hand-ins waiting, diary written today.
  - Form options: my classes and sections, subjects, hand-in types.
  - One register with each student's mark.
  - Diary list, homework list, and the homework check page (roster, marks, hand-ins with app file links).
- **One set of rules:** saving from the app (attendance, diary, homework, done/late marks, checking hand-ins) goes through the **same controllers** as the website, so permissions, checks and messages are identical. The website gets a toast; the app gets the same message as JSON (`Controller::respondDone`).
- Safe retries (`Idempotency-Key`) for saving attendance, diary, homework and reviews.
- "Period attendance" mode now shows its message as a normal form error on the website too.
- **Tests:** `TeacherApiTest` (4). Full suite 278 passed.

## Mobile Phase 5 (backend) — Homework reminders (11 Dec 2026)

- **Evening reminder** (default 8 PM): parents and students get the homework due tomorrow, one message per family listing each child's items. Work returned for correction is pointed out.
- **Morning reminder** (default 6 AM): homework due today that is not handed in yet.
- **Teachers** (with the evening reminder): "3 hand-ins to check".
- Only unfinished work is mentioned. Handed-in or completed work is left out. No homework means no message. No message for a day that is not a working day, or while the school's plan is locked.
- Sent as an app push plus the website bell. Free, no SMS.
- **Each reminder goes once.** If the cron is late it still sends within 3 hours; after that the day is skipped (no reminders at midnight).
- **School settings → Notifications → Homework reminders:** on/off and time for each, teacher reminders, and a list of recent reminders.
- **Each person can switch reminders off:** My account → Reminders on the website, or in the app.
- API: `PUT /api/v1/me/preferences`; `/me` gains `preferences` and `reminders`.
- **New:** `reminder_runs` table, `users.preferences`.
- **Tests:** `HomeworkReminderTest` (4). Full suite 274 passed.

## Mobile Phase 4 (backend) — Instant phone notifications (10 Dec 2026)

- **Firebase Cloud Messaging (HTTP v1).** Every bell notification (diary, homework set, hand-in checked or returned, notices, results) also goes to the user's phones as a high-priority push. It usually arrives within seconds, also on 2G and when the app is closed.
- **No waiting for the teacher:** pushes are sent after the page has finished. A **push outbox** keeps each push until Google accepts it, and the every-minute cron retries failures for up to 24 hours.
- Phones Google reports as gone (app removed) are forgotten. Signing out of a phone stops its pushes. A shared phone only notifies whoever signed in last.
- App API: register or remove the push address, notifications list, mark read. `/me` reports whether pushes are available.
- **System status** has a "Phone notifications" card: not configured / phones / sent today / waiting.
- Setup: `FCM_PROJECT_ID` and `FCM_CREDENTIALS` (path to the service-account JSON, outside `public_html`). See DEPLOYMENT.md. Without them nothing is sent, and the page says so.
- **Trial banner on phones:** now one slim line with the time left, Renew and a hide button. The desktop banner is unchanged.
- **Tests:** `PushNotificationTest` (5). Full suite 270 passed.

## Mobile Phase 3 (backend) — Homework hand-in and teacher review (10 Dec 2026)

- **Homework hand-in.** When setting homework, the teacher picks what parents can send: nothing (checked in class), a written answer, photos, a PDF, or any of these. They can also allow sending again before checking.
- **Parents and students hand in** from the portal (website) and the app: text, up to 5 photos or PDFs. The website shrinks big photos before upload and shows upload progress; the server resizes photos again.
- **Teacher review** on the homework check page: a "Handed in / To check / Returned / Completed" bar, each student's work with photos, history of versions, and **Mark complete** or **Return for correction** (a note is required). The homework list shows "N to check".
- Marking complete ticks the student Done (or Late, if handed in after the due date) in the class check list. Returning clears the tick.
- Notifications: the teacher who set the homework is told when work arrives; the family is told when it is checked or returned. Notifications never change the hand-in's status.
- **Safe retries for the app:** `Idempotency-Key` header support, so a hand-in sent twice on a weak network is saved once.
- Hand-in files can be opened only by the school's staff and the child's own family.
- **New tables:** `homework_submissions`, `homework_submission_events`, `api_idempotency_keys`; `homework` gained `submission_type` and `allow_resubmit`.
- **Tests:** `HomeworkSubmissionTest` (4). Full suite 265 passed.

## Mobile Phase 2 (backend) — Diary module and parent app API (10 Dec 2026)

- **Diary (daily classwork)** on the website (School life → Diary) for every plan:
  - teachers write for the classes they teach; owners and Principals for any class;
  - publish now, save a draft, or schedule for later (the every-minute cron publishes it);
  - parents and students of that **section** get an in-app notification;
  - parents see it on the portal (new Diary page) and in the app.
- **Diary permissions** (`diary.view/create/edit/delete/all`) were added to the built-in Principal, Vice Principal, Teacher and Class Teacher roles of every existing school.
- **`PortalData`** is now shared by the website portal and the API, so both always show the same numbers.
- **`/api/v1/portal/*`** covers the parent app: summary, diary, homework, attendance, results, fees, timetable and notices. It returns only the user's own children (404 otherwise), uses ETags, and respects the plan modules.
- **Tests:** `DiaryAndPortalApiTest` (6). Full suite 261 passed.

## Mobile Phase 1 (backend) — App sign-in API (10 Dec 2026)

- `/api/v1` for the Android apps, using Laravel Sanctum device tokens:
  - school finder;
  - sign-in by email/username/mobile/CNIC (same resolver as the website);
  - `/me` with ETag;
  - password change;
  - signed-in devices;
  - private file access.
  See `docs/MOBILE_API.md`.
- `ApiTenant` takes the school from the token, never from the request, and runs before route binding. `ApiSubscription` answers in JSON. There is a per-user rate limit.
- **Website → My account → Devices** lists phones signed in to the app, with "Sign out".
- A password change or an inactive account signs out app phones. Tokens unused for 180 days are pruned nightly.
- Tests: `MobileApiAuthTest` covers isolation, throttling, ETag, password/device flows, and a route guard check that every private API route needs a token and the school context.

## Phase 12c — Owner testing feedback (10 Dec 2026)

- **Logo and links:**
  - Clicking the logo on the sign-in pages opens the home page; it used to show an empty popup.
  - Any link to a non-app page now does a full page load.
  - The logo mark no longer turns white on phones (a duplicate SVG gradient id was the cause).
  - The logo now shows in the phone top bar.
- **Sidebar:**
  - When collapsed, hovering opens it over the page and moving away closes it again. Clicking the toggle keeps it open. This applies to mouse/trackpad devices only, not phones.
  - Slim theme-coloured scrollbar.
  - Icons now scroll when the collapsed sidebar is long.
  - Sidebar links no longer prefetch pages on hover, which reduces load on shared hosting.
- **Speed diagnostics:**
  - Every response carries a `Server-Timing` header.
  - Requests over 1.5 s are listed under **Admin → System status → Slow pages**, with database time.
  - The logs database has a 3-second connect timeout.
- **Sign-out:** pressing Back after signing out no longer shows the old page. History is encrypted and cleared at logout, and signed-in pages are sent with `no-store`.
- **Super Admin dashboard and applications list** refresh every 30 seconds, so new applications appear without reloading.
- **Application number:** shown as a short `TE-XXXXXXXX` code on the confirmation page and in the email, and searchable in Admin → Applications.
- **Free trial starts at the owner's first sign-in**, not at approval. The approval email says so. A Super Admin "viewing as" the owner does not count as a sign-in and no longer changes their last-login time.
- **Sessions card** explains itself: "Subjects set for X of Y classes", with a link to assign subjects.
- **Staff:** an optional monthly salary when adding a staff member (Payroll plans). On other plans, a note explains salary needs the Growth plan.
- **Fees:**
  - Fee generation has a "One student" option.
  - A note explains that per-student amounts and discounts live on the student's Fees tab.
- **Duplicate admissions:** a B-Form already on file is refused. The same name and father's name (and date of birth) needs an explicit "Admit anyway".
- **Parent login:** a visible "Create parent login" button on each guardian card, no longer hidden in the ⋯ menu.
- **Locked features:** owners see features their plan does not include, greyed out with a lock in the menu. Clicking one opens Subscription and shows which plan includes it.
- **New dashboard banner** for schools and Super Admin:
  - deep brand green, with an italic serif accent and the headline words blurring in;
  - one encouraging line per day (60 original lines, same all day, changes at midnight Pakistan time);
  - a "next step" button.

## Phase 12b — Auto-update, easy hosting moves (10 Dec 2026)

- **Automatic updates:** one cron job (`deploy/auto-update.sh`, every 5 minutes) installs each new release by itself after a PR is merged. It has a pause switch and a log. The GitHub *Deploy* workflow is now an optional instant trigger for the same script.
- **Moving host or domain:** `deploy/export-site.sh` makes one file with the database, logs database, uploaded files and `.env`. `deploy/import-site.sh` restores it on the new server. Tested end to end into empty databases, with identical counts. `update.sh` now finds the website folder from `APP_URL`, so a domain change needs no script edits. Guide: `docs/MOVING_HOSTING.md`.
- `taleem:backup` / `taleem:restore` accept `--connection=logs`.
- The trial/renewal banner is now shown only to the school owner and users given the billing permission. Teachers and other staff no longer see it.

## Phase 12 — Reports, performance, security & launch readiness (10 Dec 2026)

- **Reports hub** (Overview → Reports): 19 reports across students, attendance, fees, accounts, exams, HR, communication and library/inventory.
  - Each report has date range and filters, search, column sorting, pagination, table/chart toggle, and Print / PDF / Excel / CSV export.
  - Users only see reports for modules on their plan and permissions they hold. Exports need an export permission.
- **Backups:** nightly database backup written in PHP (Hostinger blocks `mysqldump`), 14 kept.
  - `taleem:backup` and `taleem:restore` commands; `update.sh` backs up before every update.
  - Restore drill passed (row counts and totals identical after restore).
- **Monitoring:** new Super Admin **System status** page (database, cron heartbeat, queue, backups, storage, release, debug/mail warnings, recent errors, "Back up now", backup downloads), plus a token-protected `/health/{token}` endpoint for uptime monitors.
- **Security:**
  - Route permission matrix test covering every tenant and admin route.
  - "No permission" and parent sweeps across all staff pages, plus login throttling test.
  - Content-Security-Policy header added.
  - OWASP review recorded in SECURITY_PLAN.md.
  - `npm audit` added to CI.
- **Performance:**
  - The 400 KB chart library now loads only on pages with charts (it was preloaded on every app page).
  - Index for SMS usage by date.
  - Compression and one-year caching for hashed build assets.
  - Public site accessibility fixes (hidden mobile menu is now `inert`; FAQ heading order).
- **Docs:** Owner/Super Admin manual, school user guide, production launch checklist.

## Phase 11b — Family view, easy sign-in, attendance modes (10 Dec 2026)

- **Family view:** a parent with several children in the school sees **all of them on the portal home**. Each child has a card with attendance, today's mark, fee due and latest result, plus links to that child's attendance, homework, results/report card, fees and timetable. The child switcher stays for the other pages.
- **Easier sign-in:** parents, staff and students can sign in with whichever is easiest:
  - mobile number in any format (`0300-1234567`, `03001234567`, `+92 300 1234567`, `923001234567`);
  - CNIC (parents, staff) or B-form (students), with or without dashes;
  - username or email.
  - The login page has an Urdu hint.
  - A parent without a mobile number can now get a portal login using their CNIC.
- **Attendance modes** (Settings → Attendance):
  - **Once a day:** as before.
  - **In every period:** each subject teacher marks their own period from the timetable. The day's register is filled in automatically (present if in any period, leave if on leave all day, otherwise absent), so reports, the portal and absence SMS keep working. The daily register cannot be marked by hand in this mode.
  - **Both:** the class teacher marks the day's register and subject teachers mark their periods. New **Missed classes** report lists students present in school but absent from a class (date range, section, teacher). A **Section register** shows each student's day mark against every period.
- **Period attendance page:** "My periods" for teachers, or all periods for admins. The mark screen pre-fills from the day's register. Teachers can change their marks the same day only; after that, only users with "Edit locked attendance".
- The teacher dashboard links each lesson to "Take attendance" when period attendance is on. The portal attendance page lists **classes missed this month**.

## Phase 11 — Portals & role dashboards (10 Dec 2026)

- **Student & parent portal** (mobile-first, with a bottom tab bar on phones):
  - **Home:** attendance this month (and today's mark), fee due/overdue, latest result, homework due, today's classes, notices.
  - **Timetable:** weekly grid on desktop, day tabs on phones.
  - **Attendance:** month calendar (P/A/L/Lv), month and session percentages.
  - **Homework:** due and last 30 days, with the teacher's done/late/not-done mark and attachments.
  - **Results:** published exams only, subject marks, positions, remarks, report card print/PDF.
  - **Fees:** statement with overdue status and item details; receipt PDF download (a family receipt only if every child on it is yours).
  - **Notices, Profile** (student details, guardians, school contact).
- **Child switcher:** a parent login shows only the children linked to that parent. The choice is remembered, and any other child id returns 404. A student login shows only themselves.
- **Fix:** parent/student logins created from the student profile had no role, so the portal refused them. Portal users now always get portal access, and never any staff permission, whatever roles are attached.
- Students and parents no longer see the school's subscription/trial banner.
- **Role dashboards** are driven by permissions and teaching assignments, not role names:
  - **Teacher:** marks still to enter for my subjects, my homework this week with check counts, today's lessons first.
  - **Accountant / front desk:** today's receipts.
  - **Principal / exam controller:** exam progress (papers, marks entered, calculated/published).
  - **Everyone with access:** current notices, the next 30 days of events, a quick student search, and the role name in the header.
- Report card and receipt rendering is shared between staff screens and the portal.
- Demo: a parent login (mobile `0300-1112201`, password `password`) covering that family's children, and a student login (`adm00001`).

## Phase 10 — Communication & optional modules (10 Dec 2026)

- **SMS gateways** (Communication → SMS settings). Passwords and API keys are stored encrypted; they are never shown again, and leaving a field empty keeps the saved value.
  - **Any HTTP SMS API.** Most Pakistani bulk-SMS providers work: GET or POST, form or JSON fields with `{to}`/`{message}`/`{sender}`, extra headers, number format (92…, +92…, 03…), an optional "success" text, and the message id from the JSON reply.
  - **Your own Android phone** through the open-source *SMS Gateway for Android* app (sms-gate.app), using its Cloud or a private server. You can pick the SIM slot on dual-SIM phones.
  - **Test** checks the connection or sends a real test SMS. One gateway is "in use" at a time. You enter the price per SMS, which is used for cost estimates.
- **Delivery reports** come in at `/webhooks/sms/{uuid}/{secret}` (secret token per gateway, compared in constant time).
  - The Android gateway signs its reports (HMAC-SHA256 over body + timestamp, with replay window) when a signing key is saved. "Turn on delivery reports" registers the hooks for sent, delivered and failed.
  - For HTTP gateways, give the URL to the provider. The common id/status names are understood, and custom field names can be set.
- **WhatsApp** stays click-to-send: messages open in WhatsApp ready to send, and "opened" is tracked. The class for the official Business API is in place but not switched on, and the screens say so.
- **Message templates** in English and Urdu, with placeholders: guardian, student, father, class, admission no., fee due, school, date. There are 4 built-in templates (general, fee reminder, absent alert, result published).
- **Send messages**:
  - **Who:** parents of the whole branch or chosen classes/sections, fee defaulters (minimum due, overdue only), staff (teachers only), or typed numbers.
  - **One message per parent** joins siblings' names ("Ahmed & Sara") and adds up their dues.
  - **Live preview** shows the recipient count, SMS parts (Urdu 70/67 characters per part, English 160/153), the estimated cost and sample messages. Unknown placeholders get a warning.
  - **Sending:** you confirm before anything goes out.
- **Outbox**: every batch with sent/delivered/failed counts and the error text. Failed SMS can be retried. SMS go out from the queue in short bursts (shared-hosting cron), with up to 3 tries for network errors.
- **Automatic SMS** need Settings → Notifications → SMS on, plus an active gateway:
  - an absence alert when a child is marked absent on the day (Settings → Attendance);
  - a monthly fee reminder on a chosen day, for overdue fees only, one per family;
  - English or Urdu.
- **Fee message dialog**: "Send SMS" now works when a gateway is active.
- **Notices & announcements**:
  - Audience can be everyone, staff, students, parents or chosen classes. Notices can be pinned, scheduled (publish date) and expired, with an attachment. They go to one branch or all branches.
  - You can also SMS the title to parents (one per family).
- **In-app notifications** (bell in the header): new notices, homework for the child's class, published results. Scheduled notices are announced by the daily job. Notifications are kept 90 days.
- **Portal home** shows the notices and homework for the linked children (the full portal comes in Phase 11).
- **Homework**:
  - Teachers set homework only for classes they teach (class teacher or subject teacher); `homework.all` covers every class. Homework can have a section, subject, due date and up to 3 attachments.
  - Students/parents are notified. The check list marks done, late or not done.
- **Library**:
  - Catalogue with accession no., ISBN, category, rack and copies.
  - Issue to students or staff (search), limited by copies available and books per person. Returns record a late fine (rules: loan days, fine per day, limit). Shows issued and overdue lists.
- **Certificates**:
  - 4 ready templates (character, school leaving, bonafide, achievement) and your own (English or Urdu RTL, landscape/portrait, border style).
  - The text is filled from the student record: he/she, son/daughter, date of birth in words. You can edit it before issuing.
  - Serial numbers CERT-00001…; print (Nastaliq for Urdu) and PDF.
- **Inventory**: items with unit, place and low-stock level. Stock in (supplier, unit cost), issue, and adjust (a reason is required). Stock can never go below zero. Movement history and a low-stock filter.
- **Calendar**:
  - Events, holidays, meetings, PTMs and sports, for everyone/staff/students/parents, plus **exam papers from the Examinations module**. Month view with a day list and "coming up".
  - A private **iCal feed** URL for Google Calendar or phones (staff-only events left out).
- New permissions `homework.all` and `library.issue` (role templates updated for new schools; existing schools can grant them in Roles).
- **Fixes**: inline text in alert boxes no longer breaks onto separate lines on the new screens.
- Demo data: notices, homework, calendar events, library books with an overdue issue, inventory, certificate templates. No SMS gateway is configured in the demo.

## Phase 9 — Examinations & question papers (10 Dec 2026)

- **Urdu spike result**: browser printing uses the bundled **Noto Nastaliq Urdu** web font (SIL OFL, `public/fonts/`) and shows true Nastaliq. mPDF cannot shape Nastaliq fonts (Noto Nastaliq fails on GPOS lookups; Gulzar runs out of memory), so the server-generated "Quick PDF" shows Urdu in **Naskh** (mPDF's bundled XB Riyaz). The print page explains this to users: use **Print → Save as PDF** for Nastaliq.
- **Exams** (Examinations → Exams & marks): term exams, class tests, monthly tests and finals per session, with dates and date-sheet instructions.
- **Date sheet**: "Add classes" adds every subject of the chosen classes from Academics → Class subjects, with their default total marks. Set the date, time, room, total and pass marks per paper. Print or download a PDF for all classes or one class.
- **Marks entry grid**: autosaves about a second after typing. Use Enter/↓/↑ to move between students and **A** to mark absent. Marks are checked against the paper total on the screen and on the server. Shows live entered/average/highest/passed figures and an optional remark per student. Works on phones. Warns before you leave with unsaved marks.
- **Who can enter marks**: teachers enter marks only for the subjects they teach (Class subjects → teacher); `marks.enter_all` can enter any subject.
- **Results**:
  - Calculates totals, percentage, grade (Settings → Grading) and pass/fail per subject. Pass marks come from the paper, or the pass % if the paper has none.
  - Overall result can follow either rule: fail any subject, or overall % only.
  - Optional subjects a student did not take are left out of their total. Absent counts as zero and as a failed subject. A missing mark makes the result **Incomplete**.
  - Positions in class and section use competition ranking for ties (1, 1, 3). They can be limited to students who pass.
  - Attendance from the start of the session to the end of the exam is included.
- **Publish / unpublish**: publishing locks marks, recalculation, paper totals and deleting the exam. Report cards are marked "Provisional" until results are published.
- **Report cards**: single, selected or a whole class, as print or PDF. Each shows subject marks, totals, grade, result, position "of N", attendance, the grading scale, remarks and signature lines. Class teachers (or anyone who can calculate results) add remarks from the results page. The class result sheet can be exported to Excel.
- **Student profile → Academics** now lists exam results with links to report cards.
- **Question paper editor** (Examinations → Question papers):
  - Header with logo, exam heading, time allowed, date, name/roll lines and instructions. Papers are split into sections with an attempt note and instructions.
  - Question types: MCQ (2–6 options), true/false, fill in the blank, short, long, match the columns, and other. Each question can have marks, an image and answer lines.
  - Small rich-text editor: bold, italic, underline, superscript/subscript and lists. It pastes as plain text, and the server cleans the content to an allow-list.
  - **Optional Urdu text** (RTL, Nastaliq) can be added to the header, sections, questions, options and matching rows, with an "Urdu first" option.
  - Questions can be dragged, or moved with buttons, within and between sections, and duplicated.
  - Live scaled **A4 preview** with approximate page breaks. On phones, Edit and Preview are separate tabs.
  - Autosaves, with Ctrl/Cmd+S to save now. Detects when someone else saved first, so a newer version is not overwritten.
  - Papers can be marked draft or final, duplicated, printed or downloaded as PDF.
- **Settings → Grading**: new "A student fails when" rule and "Positions only for students who pass".
- **Fix**: red (destructive) alerts across the app had near-invisible text; they now use readable red on a light red background.
- Demo data: a published first-term exam with marks and results, an upcoming monthly test, and a sample bilingual Science paper.

## Phase 8 — HR & payroll (10 Dec 2026)

- **Staff profile** (Staff → open a person): personal and job details, gender/DOB, other mobile, department, emergency contact, photo. Salary payment method and bank account (the account number is shown in full only to people who can see salaries). Documents (CNIC, CV, degrees, contract…), six months of attendance, leave balance, payslips and advances.
- **Salary structure**: basic salary plus allowances/deductions from **salary components**, each either a fixed amount or a % of basic. Defaults: house rent, conveyance, medical, EOBI, provident fund, income tax; add your own. Every change needs a reason and an effective date and is kept in an **append-only salary history**.
- **Advances**: give an advance with a monthly installment and a start month. It is suggested in payroll automatically and recorded as recovered only when payroll is finalized; it closes when fully recovered. It appears in the cashbook as money out, and can be cancelled only before any recovery.
- **Monthly payroll** (Payroll → prepare a month):
  - **Draft**: built from current salaries, attendance and advances. Recalculate as often as needed; bonus, one-off deductions and advance amounts are kept.
  - **Finalize**: locks amounts and records advance recoveries. It can be reopened while nothing is paid.
  - **Pay**: full or partial, cash/bank/wallet with reference. Payments are never edited: reverse them with a reason.
  - **Absence deduction** (Settings → Payroll): on/off, based on basic or gross, divided by days in month, 30, or working days. Optionally every N late marks count as one day. Half days count as ½; unpaid leave is deducted. **Only days actually marked in staff attendance are deducted**; unmarked days are shown as a warning, never deducted.
  - Mid-month joiners and leavers are prorated. Staff without a salary are skipped and named.
- **Payslips**: A4 print and PDF, one or all at once. **Exports**: payroll register and a bank transfer sheet (Excel/CSV).
- **Leave**:
  - Leave types with a yearly allowance, paid or unpaid (defaults: casual 10, sick 8, unpaid).
  - Staff apply for themselves (working days counted; half day allowed). The balance check stops over-use, and overlapping applications are refused.
  - Approvers approve, reject (with a reason), cancel, or record leave on someone's behalf and approve it at once.
  - Approved leave is marked in **staff attendance** automatically (never over a day already marked present); cancelling removes those marks.
- **My leave & pay**: staff with a login see their own leave balance, applications and finalized payslips.
- **Cashbook and financial summary** now include salaries paid and salary advances (reversals as money back).
- 183 automated tests (9 new).

## Phase 7 — Fees & accounts (9 Dec 2026)

- **Fee generation**:
  - Monthly fees for everyone, a class, a section or one student, built from each student's own fee profile (discounts included).
  - One-off fees (exam, annual, admission…) using each student's own amount or one fixed amount for all.
  - **Duplicate protection**: running a month again only adds students who were missed. A cancelled invoice frees that month again.
  - Large selections run on the queue with a live progress bar. A failed run can simply be run again.
- **Fee vouchers**: printable A4 sheet with parent / school / bank copies, previous balance (arrears) and due date. Print one voucher or a whole month or class at once.
- **Collect fee**:
  - Search by name, admission no., father's name or parent mobile. **Brothers and sisters appear together**, so a parent can pay for every child at once and get **one receipt**; each child still gets their own receipt number.
  - Partial payments, several months at once, payment method with transaction ID (JazzCash, Easypaisa, bank, cheque).
  - Discounts at the counter need the "Apply discounts" permission and a reason.
- **Receipts**: print in A5, A4 or 80 mm thermal, or download as a PDF. Reprint at any time. Payments are never edited or deleted: **reversal** with a reason keeps the original record and opens the invoices again.
- **Installments**: split an unpaid invoice into 2–12 installments with their own due dates. The month stays protected against duplicates.
- **Late fees**: fixed once, or per day with a maximum, after optional grace days (Settings → Fees). Applied every night by a scheduled job; it never lowers a late fee on its own (waive it at the counter with a discount).
- **Scholarships**: named discounts (percent or fixed, for chosen fee heads). Granting one updates the student's fee profile, with fee history.
- **Fee message button** on the collection screen and the student profile: the text comes from Settings → Fees.
  - **Open WhatsApp** (wa.me, prefilled) and **Copy** work now.
  - "Send SMS" is shown but disabled until an SMS provider is connected (Communication module).
- **Expenses**: categories, bill/receipt attachment and optional approval (Settings → Fees). **Other income** with categories.
- **Cashbook**: built from receipts, other income and approved expenses (reversals shown as money out), with opening and closing balances, a filter by method, and Excel/CSV export.
- **Finance reports**:
  - Collection by day, month or year (with breakdowns by method and by class)
  - Pending fees by class
  - Defaulters, with parent mobiles
  - Expenses, income, and a month-by-month financial summary
  - All exportable to Excel/CSV
- **Student profile → Fees**: balance, invoices, receipts, scholarships, message / collect / new invoice. **Dashboard**: collected today and this month, outstanding, students overdue, expenses awaiting approval.
- Settings → Fees gains grace days, invoice prefix, expense approval and the message template. Saving a settings form now keeps stored values for fields the form didn't send.
- 174 automated tests (13 new).

## Phase 6 — Attendance (9 Dec 2026)

- **Marking on a phone**: choose a date, then a section. Each student has large P / A / L / Lv buttons. "Mark all present" marks the whole list; you then change only the absentees. A note can be added to each student. Every student must be marked before saving.
- **Previous days while marking**: the last six marked days are shown next to each student, along with "absent N days in a row" and "absent this month" badges.
- **Locking**: once submitted, a sheet is locked (Settings → Attendance). Teachers can't change a locked sheet. The principal, administrators and anyone with "Edit locked attendance" can, but they must give a reason. Each change (old status, new status, who made it, reason) is kept in an append-only log shown on the sheet.
- **Who marks what**: teachers mark the sections they are class teacher of, plus sections of classes where they teach a subject. A new permission, "Mark attendance for any section", is given to Principal and Vice Principal; existing institutions get it automatically. Owners can mark everything.
- **Rules**: no future dates, no dates outside the session, and only students actively enrolled in the section on that date. "Late" can be switched off. A day that isn't a working day shows a warning but can still be marked.
- **Daily overview**: every section for the day, marked or not, with a present/absent bar, plus totals for the whole school.
- **Staff attendance**: daily list with present / absent / late / half day / leave. Recording check-in and check-out times is optional, and the record can be corrected later the same way.
- **Reports**:
  - Daily summary, with the absentee list, parents' mobiles and absence streaks
  - Monthly register: on screen, as a printable A4 landscape sheet with signature lines, and as Excel/CSV
  - Student-wise % with a "below 75%" filter
  - Section-wise %, showing days marked against working days
  - Staff monthly register (print and Excel)
- **Elsewhere in the app**:
  - Student profile → Attendance tab: session %, a month-by-month breakdown and recent absences.
  - Dashboard: today's attendance and staff present. Teachers see their own sections not yet marked, as one-tap links.
- **Absent-message hook**: when "Message guardians when a student is absent" is on, same-day absences raise an event. Nothing is sent yet; the SMS/WhatsApp sender comes with the Communication module, and the setting now says so.
- Fixed: "today" now follows Pakistan time everywhere (between midnight and 5 am it used to be yesterday's date in UTC). This applies to date checks and date pickers.
- 161 automated tests (10 new).

## Phase 5 — Student management (9 Dec 2026)

- **Families / siblings**: brothers and sisters share one family record. Parents (father, mother, guardian) are stored once and linked to every child. On the admission form, “Brother or sister already studying here?” searches by a parent’s mobile, CNIC or name, or by the other child’s name or admission number. Parents are also matched automatically: by CNIC, by mobile number, and the other parent is reused from the siblings when the name matches. “Save & add brother/sister” starts the next admission with the same parents. “Link to existing family” joins children who were admitted separately and replaces the duplicate parent record. Every profile lists the child's siblings. A correction to a parent's details shows on all their children. **One parent login covers all of a parent's children.**
- **Admission form**: student details, passport photo (crop + compress in the browser to a 480×600 JPEG), father / mother with “not available” → guardian required, main contact, address & emergency contact, medical notes (permission-protected). The admission number is generated automatically from the Settings → Students prefix. The roll number is the next free number in the section, and the section's strength/capacity is shown. Fees are pre-filled from the class fee structure, with a per-student discount.
- **Student list**: search (name, admission no., father, B-Form, parent mobile, roll no.), status tabs with counts, class / section / gender filters, plan usage meter, mobile cards, select students for ID cards.
- **Profile** with tabs: Overview, Family (parents, siblings, parent logins), Academics (class history), Fees (own fee profile, change dialog with a required reason, add/stop fee, append-only fee history), Attendance (clear “not recorded yet” note until that module ships), Documents (upload/download/delete, storage limit checked) and History.
- **Lifecycle**: mark inactive, reactivate, withdraw, transfer to another school, move to another branch, and change class/section/roll. Every action needs a reason and a date and is kept in the history. Deleting a student (only for mistakes) requires typing the admission number.
- **Promotion wizard**: pick a session and class. Each student is promoted / repeats / passes out / left, with bulk “All:” buttons. The target session and class are suggested, new roll numbers are assigned, and students already placed in the new session are skipped.
- **ID cards**: CR-80 size, 8 per A4, for one student, the selected students or a whole class/section.
- **Import / export**: Excel/CSV template, an upload that checks every row (class/section, phones, CNIC/B-Form, duplicates, dates, roll numbers) with a row-by-row problem report, a preview that marks rows joining an existing family, then confirm (plan limit checked first). Export the filtered list to Excel or CSV.
- **Fee structure** (Fees module): fee heads and class default fees per session. Changing a class fee never changes existing students' own fees.
- **Settings → Students**: admission number prefix, require B-Form, require photo.
- **Plan limit**: active + inactive students count; withdrawn/transferred/graduated don't. Reactivating checks the limit.
- Dashboard: active students, admissions this month, students per class (boys/girls), and an “Admit students” setup step. Classes, sections and sessions with students can't be deleted.
- 151 automated tests (17 new).

## Phase 4 — Institution setup, academics & users (9 Dec 2026)

- **Institution dashboard**: real counts (staff, teachers, classes, sections, subjects, user accounts) shown only to users allowed to see them, a 10-step setup checklist for administrators, "My lessons today" for teachers linked to a staff record, sections-per-class chart, recent activity.
- **Settings**: profile, school day (working days, timings, week start), receipt settings (prefix, footer, paper size, balance), fee rules (due day, late fee: none / fixed / per day with cap), default grading scale and pass mark, attendance rules, notification switches (SMS; WhatsApp marked "coming later").
- **Branches**: view and edit details; switching branch keeps working everywhere. Branch-level records (classes, periods, staff) belong to the active branch; records of another branch can't be opened.
- **Academics**: sessions (exactly one current), classes with promotion level and sections (room, seats, class teacher), subjects (with quick-add of common Pakistani subjects), class subjects per session with subject teachers, total marks and periods per week (copy from another session), periods with one-click "quick setup", **timetable builder** with teacher-clash prevention, break protection, teacher view, mobile day view and printable A4 timetable.
- **Staff directory** (core): staff number generated automatically, CNIC/phone validation, teacher flag, status with leaving date. Salaries and documents come with HR & Payroll.
- **User accounts**: create sub-users with email, username or mobile sign-in, temporary password shown once (copy or share on WhatsApp) and forced change at first sign-in, roles, branch access, link to staff record, deactivate/reactivate, reset password; plan staff limit enforced.
- **Permissions**: per-user grid (add or block any permission on top of roles) and editable roles, including custom roles. Users can never hand out permissions they don't have; the owner can't be restricted by others.
- Fixed: the active branch is now resolved before route-model binding.
- 134 automated tests (17 new).

## Phase 3 — Public website CMS, appearance & branding (9 Dec 2026)

- **All 14 public pages**: Home, Features, Solutions, For Schools, For Academies, How It Works, Pricing / Request a Quote, About Us, Contact Us, FAQ, Privacy Policy, Terms and Conditions, plus Sign in and Registration. Every page is built from CMS sections — nothing is hard-coded.
- **18 section types** (hero, page header, problems, feature cards, showcases, solutions tabs, steps, benefits, dashboard preview, reasons, statistics, plans & quote, testimonials, FAQ, contact form, call to action, image & text, Markdown article). Content is validated against each type's schema; URLs are limited to safe schemes and Markdown is escaped.
- **Plans** on the website come from Super Admin → Plans with "Contact for quote" and a Request a Quote dialog with the plan pre-selected. Prices are never shown.
- **Contact form** saves to a new Inbox and emails Super Admins (honeypot + rate limit).
- **SEO**: per-page title, description and share image, canonical URLs, Open Graph, `sitemap.xml`, `robots.txt` (search engines blocked outside production), JSON-LD.
- **Super Admin → Website**: pages (create, draft/publish, settings with Google preview), section editor (add, edit in a side panel, reorder, show/hide, duplicate, delete, image upload, icon picker), FAQs, testimonials (real quotes only — publishing needs a confirmation), header/footer menus with dropdowns, contact inbox.
- **Super Admin → Appearance**: typography (global/body/heading/dashboard fonts, 10 bundled fonts + up to 5 uploaded WOFF2 fonts, sizes, weights, line height, letter spacing), light & dark colours with WCAG contrast check, corner radius, button/card/input styles, default theme. Live preview of the dashboard and website in light/dark and desktop/mobile; Preview (own session only), Save (new version), Reset to defaults, version history with restore.
- **Branding**: main, light-background and dark-background logos and favicon, used on the website, sign-in pages and dashboards. Each upload gets a new URL so browsers never show an old logo. Institutions can upload their own logo (Settings → Logo & branding) without changing the platform branding.
- Fixed: saved appearance colours were being overridden by the stylesheet defaults; button and input style options now take effect.
- 117 automated tests (23 new).

## Phase 2 — SaaS platform core (9 Dec 2026)

- **Registration**: public `/register` application form (live address check, phone in `03…` or `+92…` format, consent, honeypot, rate limit) and `/request-quote`. No prices anywhere.
- **Approval workflow**: Super Admin reviews applications (duplicate warnings, call/WhatsApp/email shortcuts), approves (creates the institution, main branch, default roles, owner account and a 7-day trial that starts **on approval**) or rejects with a reason. The owner gets a 7-day set-password link by email, also shown once to the Super Admin for WhatsApp sharing.
- **Subscription lifecycle** computed from dated periods: trial → active (red countdown from 7 days before expiry) → 3-day read-only grace with red alert → locked (billing page only). Suspension by Super Admin. Data is never deleted.
- **Plans**: limits (students, staff, branches, storage), modules per plan, features, trial length; deactivated instead of deleted when in use.
- **Manual payments**: institutions submit JazzCash / Easypaisa / bank transfer payments with receipt upload; Super Admin verifies and approves (period stacks on remaining days, never lost) or rejects with a reason. Duplicate transaction IDs blocked.
- **Super Admin**: dashboard with action tiles and charts, institutions list and management (edit, extend by days or date, change plan, add branch — Super Admin only, within plan limit, suspend/reactivate, new owner link, "view as owner" with audit and banner), payments, quotations (private quoted amount and notes), platform settings (payment accounts, email verification switch, test email).
- **Emails** (queued, failures never undo actions): application received/approved/rejected, new application alert, payment submitted/reviewed, expiry notices (7, 3, 1 days, expired, locked — each sent once per period).
- Scheduler: `taleem:sync-subscriptions` hourly, `taleem:subscription-notices` daily 09:00 PKT.
- 94 automated tests (19 new for Phase 2).

## Public homepage redesign (9 Dec 2026)

- Content-rich marketing homepage: sticky navigation with Features/Solutions dropdowns and animated mobile menu, hero with product preview, problems & value proposition, 12 feature cards, 5 detailed feature showcases, solutions tabs (schools, academies, coaching, tuition), 4-step process, benefits, dashboard preview with Recharts, why-choose section, 12-question FAQ accordion, closing call to action and full footer.
- Server-rendered Blade for SEO and speed; ~2 KB of page script, with charts and the animated wordmark lazy-loaded.
- Copy lives in `App\Support\Marketing\HomeContent` (ready to move to the CMS in Phase 3).
- Contact details and social links come from `.env` (`CONTACT_*`, `SOCIAL_*`) and are hidden when empty — nothing is invented.
- All previews are labelled "Sample data". Respects reduced-motion; works in light and dark mode.

## Phase 1 — Foundation (9 Dec 2026)

- Laravel 13 + Inertia 3 + React 19 + TypeScript + Tailwind 4 application scaffold.
- Multi-tenancy core: tenant context, fail-closed tenant scope, `/app/{slug}` resolution, branch context, tenant-aware validation rules.
- Built-in role & permission system with tenant-scoped roles, per-user grant/deny overrides, module gating, 12 default role templates.
- Authentication: email sign-in, school sign-in by email/username/mobile, throttling, account status checks, forced password change, password reset, optional email verification, sign out other devices.
- Audit log (separate log connection, append-only), Pakistani phone normaliser, race-safe document numbering, secure file storage.
- Design-token engine (Super Admin appearance settings render to CSS variables), light/dark mode.
- UI kit, Super Admin dashboard, school dashboard, portal home, account settings, error pages, public home page.
- 69 automated tests on MariaDB; GitHub Actions CI and Hostinger deploy workflow.
