# TaleemERP mobile API (v1)

The API used by the TaleemERP Android apps (repository `starterpk680-lab/taleem-mob`). Base URL: `https://taleemerp.net/api/v1`.

## Rules

- **Sign-in:** a [Laravel Sanctum](https://laravel.com/docs/sanctum) token per phone, sent as `Authorization: Bearer <token>`. Website sessions are **not** accepted.
- **School:** always taken from the token's user (`ApiTenant` middleware), never from the request. It is set before route-model binding, so another school's record is a 404.
- **Branch:** optional `X-Branch-Id` header. It is used only if the user can access that branch; otherwise the main branch is used.
- **Permissions:** the same names as the website (`permission:` middleware). School-data endpoints also pass `api.subscription`:
  - a locked school gets **423**, `code: subscription_blocked`;
  - a school in its grace period gets **423** `read_only` for changes.
- **Errors** are JSON `{ message, errors?, code? }`: 401 signed out, 403 not allowed, 404, 422 validation (per field), 423 subscription, 429 rate limit.
- **Rate limits:**
  - 120 requests/min per user;
  - sign-in 20/min per IP, plus 5 wrong passwords per login per school;
  - school search 30/min.
- **ETag:** `GET /me` returns an `ETag`. Send `If-None-Match` to get `304` (no body) when nothing changed, which saves data on 2G.

## Endpoints (Phase 1)

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/schools?q=` | — | Find a school (name, slug, city, type, logo). At least 2 characters; active schools only. |
| GET | `/schools/{slug}` | — | One school, for school links (`taleemerp://school/<slug>`). |
| POST | `/auth/login` | — | `school, login, password, device_name, device_model?, os_version?, app_version?` → `token, must_change_password, school, user`. `login` may be email, username, mobile (03…/+92…) or CNIC/B-Form. | `school` is optional (app): left out, the school is found from the login + password; if they match in more than one school the reply is `choose_school: true, schools: [{slug, name, logo_url, city, role_label}]` — send again with the chosen `school`. A username that several active schools use is refused (422, `errors.login`) unless it carries the school's code: `0001@al-noor`. `login@school-code` works for every kind of login.
| POST | `/web-link` | token | `to?` (plain path inside the school, e.g. `fees/generate`), `embed?` (true = shown inside the app: no website sidebar/header) → `url, expires_in`. Opens the website already signed in: one use, 2 minutes, this person and school only. 30/min. |
| GET | `/admin/students/new` | token, `students.create` | The website's admission form options: `session`, `classes[].sections[]`, `feeHeads`, `classDefaults` ({class: {head: amount}}), `settings` (`require_b_form`, `require_photo`), `usage` (`used`, `limit`). |
| POST | `/admin/students` | token, `students.create` | Admission (JSON or multipart with `photo`). Same fields and rules as the website (`father[name]`, `mother[not_available]`, `guardian[...]`, `fees[i][fee_head_id|amount]`). Same name + father → 422 `duplicate`; resend with `confirm_duplicate`. 201 → `{message, student: {id, name, admission_no, class, roll_no}}`. Send `Idempotency-Key`. |
| GET | `/admin/fees/collect/search?q=` | `fees.collect` or `fees.view` | Students by name, admission no., father or parent mobile, with balance. |
| GET | `/admin/fees/collect?student=` | `fees.collect` | The family's open invoices (`family[].invoices[]`), `methods`, `recent`, `can.discount`. |
| POST | `/admin/fees/collect` | `fees.collect` | `lines: {invoiceId: {amount, discount}}`, `paid_on`, `method`, `reference` (wallet/bank/cheque), `note`, `discount_reason`. 201 → `receipt {group, amount, balance, pdf_url}`. Send `Idempotency-Key`. |
| GET | `/admin/fees/payments` | `fees.view` or `fees.collect` | Receipts (`items` page, `totals`, `can.reverse`); `from`, `to`, `search`, `page`. Each row has `pdf_url`. |
| GET | `/admin/fees/receipts/{group}/pdf` | receipt print, `fees.collect` or `fees.view` | Receipt PDF (to share). |
| POST | `/admin/fees/receipts/{group}/reverse` | `fees.reverse` | `reason` (min 5). |
| GET | `/admin/fees/students/{id}/message` | `fees.message` | The school's fee reminder text and WhatsApp link. |
| GET | `/admin/expenses` | `expenses.view` | `items` page, `totals`, `byCategory`, `categories`, `methods`, `approval`, `can`. |
| POST | `/admin/expenses` | `expenses.create` | `category_id`, `amount`, `spent_on`, `method`, `payee`, `description`, `attachment` (bill photo, multipart). |
| POST | `/admin/expenses/{id}/decide` | `expenses.approve` | `decision` (approve/reject), `reason` for reject. |
| GET | `/admin/staff-attendance?date=` | `staff_attendance.view` or `.mark` | `staff[]` (status, check_in, check_out, remark), `statuses`, `marked`, `canMark`, `workingDay`. |
| POST | `/admin/staff-attendance` | `staff_attendance.mark` | `date`, `rows: {employeeId: {status, check_in?, check_out?, remark?}}`. Send `Idempotency-Key`. |
| GET | `/admin/exams/{exam}/results?class=` | results or marks permissions | `exam.published`, `classes`, `results[]` (position, %, grade, pass/fail), `summary`, `can`. |
| POST | `/admin/exams/{exam}/results/calculate` | `results.calculate` | Works out results (refused while published). |
| POST | `/admin/exams/{exam}/publish` / `unpublish` | `results.publish` | Publish needs calculated results; parents see published results only. |
| POST | `/auth/forgot` | — | "Forgot password". `login` (as for sign-in), `school?` (slug, when one is chosen) → `message`, always the same, to be shown as it is. 422 `errors.login` only for a wrong school code or a username that several schools use. 5 a minute per network. |
| — | (new admission) | token | `errors.duplicate` and `errors.b_form_no` now also say when the student was here before and left; `errors.left_student` is then the id of the record to re-admit (missing when it is in another branch). |
| POST | `/auth/logout` | token | Signs out this phone (deletes its token). |
| POST | `/auth/password` | token | `current_password` (not needed on first change), `password`, `password_confirmation`. Signs out the user's other phones. |
| GET | `/me` | token | User, role label, school (modules, attendance mode), permissions, branches, subscription state, and children for parents/students. |
| GET | `/devices` | token | The user's signed-in phones (`current: true` for this one). |
| DELETE | `/devices/{id}` | token | Sign out one of the user's phones. |
| GET | `/files/{uuid}` | token | A private file of the user's school (student photos, logos, attachments). |

## Sign-in lifecycle

- A token lasts until sign-out. Unused tokens are deleted after 180 days.
- **Changing the password** signs out every phone. A change made from the app keeps that phone signed in; a change on the website signs out all of them.
- **Making an account inactive** signs out every phone.
- Users see and sign out their phones under **Website → My account → Devices**.
- App sign-ins run the same sign-in bookkeeping as the website: last-login time, audit log, and the trial clock on the owner's first sign-in.

## Endpoints (Phase 2): parent and student app

All of these need a token, the `portal` module and `portal.access` (parents and students only).

- `{child}` must be one of the user's own children. Students have exactly one: themselves. Any other id returns **404**.
- Every response supports `ETag` / `If-None-Match` → `304`.
- The data comes from the same service as the website portal, so both always agree.

| Method | Path | Returns |
|---|---|---|
| GET | `/portal/children/{child}/summary` | Child, plan modules, attendance (today + month), fee totals, latest result, today's timetable, homework due (5 + count), latest 3 diary entries, 3 notices |
| GET | `/portal/children/{child}/diary?before=YYYY-MM-DD` | Published diary entries, newest first, 30 per page; `next_before` for older ones |
| GET | `/portal/children/{child}/homework` | `upcoming` and `past` (30 days), with the teacher's done/late/not-done check. Needs the `homework` module. |
| GET | `/portal/children/{child}/attendance?month=YYYY-MM` | `days` (object date → status), month and session totals, missed periods in period mode |
| GET | `/portal/children/{child}/results` | Published results with subject marks. Needs `exams`. |
| GET | `/portal/children/{child}/fees` | Totals, vouchers with lines, receipts. Needs `fees`. |
| GET | `/portal/children/{child}/timetable` | The week's periods |
| GET | `/portal/notices` | Notices for the whole family. Needs `communication`. |

Attachment URLs point to `/api/v1/files/{uuid}` and need the token.

## Endpoints (Phase 3): homework hand-in

| Method | Path | Does |
|---|---|---|
| POST | `/portal/children/{child}/homework/{homework}/submission` | Hand in (multipart): `body` (text, up to 5000 chars) and/or `files[]` (up to 5; PDF, JPG, PNG, WebP; 8 MB each). Returns `201` the first time, `200` for a later version. |
| GET | `/portal/children/{child}/homework/{homework}/submission` | The latest hand-in plus its `history` (handed in, returned, handed in again, completed). |

- Each homework in `/homework` and `/summary` now carries `submission_type` (`none`, `text`, `photo`, `document`, `any`), `allow_resubmit`, and `submission` (status, body, files, version, teacher's `feedback`, or `null`).
- Statuses: `submitted` → teacher marks `completed`, or `returned` with a note → family sends `resubmitted` → … A completed hand-in is closed.
- If `allow_resubmit` is off, the family can send again only after the teacher returns the work.
- The homework must be set for the child's own class and section; anything else is **404**.
- Photos are re-encoded and resized on the server (longest side 1600 px). The app should already shrink them before upload.
- **Safe retries:** send an `Idempotency-Key` header (8–64 letters, digits, `-` or `_`, e.g. a UUID made once per hand-in). If the same key arrives again (a retry after a dropped connection), the first answer is returned with `Idempotent-Replayed: true` and nothing is created twice. Only successful answers are remembered (for 2 days), so a failed hand-in can be fixed and sent again with the same key.
- Notifications (teacher on hand-in; family on review) are separate from the status: a failed notification never changes the hand-in.
- Hand-in files (`purpose = submission`) open only for the school's staff and that child's own family.

## Endpoints (Phase 4): instant notifications

| Method | Path | Does |
|---|---|---|
| PUT | `/devices/current/push-token` | `{token}`: saves this phone's Firebase address on the current sign-in. Other people's sign-ins in the same school lose that address (a shared phone notifies only whoever signed in last). |
| DELETE | `/devices/current/push-token` | Stops pushes to this phone (the sign-in stays). |
| GET | `/notifications?before_id=` | The bell: 30 per page, newest first, `unread`, `next_before_id`. Each item has `type`, `title`, `body`, `url`, `child`, `read`. |
| POST | `/notifications/read` | `{ids?}`: marks some (or all) as read. Returns the new `unread` count. |

- `/me` has `push: {available, registered}`. `available` is false while the server has no Firebase set up.
- Every bell notification also goes to the user's phones as a **high-priority** FCM message (TTL 24 h). It has a `notification` (title, body) and `data`:
  - `type`: diary, homework, notice, result…
  - `school`: the slug, to pick the right account.
  - `child`: when known.
  - `url` and `push_id`.
- Android channel ids: `diary`, `homework`, `notices`, `results`, `fees`, `attendance`, `reminders`, `general`.
- Signing out (or the 180-day prune) deletes the sign-in, and its push address goes with it.

## Endpoints (Phase 5): reminders

| Method | Path | Does |
|---|---|---|
| PUT | `/me/preferences` | `{reminders_evening?, reminders_morning?}` (booleans). The whole set: one that is left out is **on**. Returns `preferences`. |

- `/me` now has `preferences` (`reminders_evening`, `reminders_morning`; on by default) and `reminders` (the school's `evening`, `evening_time`, `morning`, `morning_time`, Pakistan time).
- Reminders arrive as notifications with `type = reminder` (Android channel `reminders`). `child` is set when the message is about one child.

## Endpoints (Phase 6): teacher app

All under `/api/v1/teacher`, behind the same permissions and plan modules as the website.

| Method | Path | Does |
|---|---|---|
| GET | `/home` | `date`, `working_day`, `periods` (today's timetable for me), `registers` (sections I can mark, with today's counts), `attendance_mode`, `hand_ins_waiting`, `diary_today`, `can{attendance,diary,homework}` |
| GET | `/options` | `diary_classes`, `homework_classes` (with sections), `subjects`, `submission_types`, `today` |
| GET | `/attendance/{section}?date=` | Register: `students[{id,name,roll_no,father_name,photo,status,remark}]`, `sheet`, `can_mark`, `needs_reason`, `allow_late`, `period_mode`, `other_sections` |
| POST | `/attendance/{section}` | `{date, marks:{studentId:{status,remark?}}, reason?}` (every student is required) → `message`, `sheet` |
| GET | `/diary?before_id=` | My and my classes' entries, 30 per page |
| POST/PUT/DELETE | `/diary[/{id}]` | Same fields as the website (`class_id, section_id?, subject_id?, entry_date, title?, body, status, publish_at?, files[]?` on create) → `message`, `entry` |
| GET | `/homework` | Due from 14 days ago: counts `done`, `handed_in`, `waiting` |
| POST/PUT/DELETE | `/homework[/{id}]` | Same fields as the website (`submission_type`, `allow_resubmit`, `files[]?` on create) |
| GET | `/homework/{id}/check` | Roster with done/late marks and each hand-in (text, files, history) |
| POST | `/homework/{id}/check` | `{checks:{studentId:{status: done/late/not_done/null, remark?}}}` |
| POST | `/submissions/{id}/review` | `{action: complete/return, feedback?}` (feedback needed to return) |

Writes accept `Idempotency-Key`. Errors are the website's own messages (422 with `errors`).

## Endpoints (Phase 7): owner / admin app

All under `/api/v1/admin`, staff only (403 for parents and students), same permissions as the website.

| Method | Path | Permission | Does |
|---|---|---|---|
| GET | `/dashboard` | any staff | `stats`, `attendance` (sections, taken, present, absent, percent, pending), `fees` (today, month, outstanding, overdueStudents), `hand_ins_waiting`, `subscription`, `can{...}` |
| GET | `/students?q=&class_id=&section_id=&page=` | students.view | 25 per page, `next_page`, `total`, `classes` for filters. `q` matches name, admission no, father, or the student's / a parent's phone, and also finds students who left (`class` says so) |
| GET | `/students/{id}/readmit` | students.create or students.withdraw | `readmit` (null: nothing to do) with `left`, `left_on`, `days`, `limit`, `suggested` (`same`/`new`), `last` (`label`, `class_id`, `section_id`, `roll_no`, `this_session`), `owes`, `balance` (null without fees permission); `classes[].sections[]` |
| POST | `/students/{id}/readmit` | same, Idempotency-Key | `section_id`, `number` (`same`/`new`), `roll_no?`, `date`, `reason` → `message` |
| GET/POST | `/subjects` | subjects.view / create | `subjects[]` (`id`, `name`, `code`, `type`, `is_optional`, `classes`), `types`, `can` / `name`, `code`, `type`, `is_optional` |
| PUT/DELETE | `/subjects/{id}` | subjects.edit / delete | 422 `subject` while it is used in a class |
| GET | `/timetable?section=` or `?teacher=` | timetable.view | `sections[]`, `teachers[]`, `periods[]`, `days`, `entries[]` (`day`, `period_id`, `subject`, `teacher`, `room`, `section`) |
| GET | `/fees/invoices?status=&search=&period=&class=&page=` | fees.view | `items` (page of 30), `summary`, `classes`, `periods`, `can` |
| GET | `/fees/invoices/{id}` | fees.view | `invoice` with `items[]`, `payments[]` |
| GET/POST | `/fees/generate` | fees.generate, Idempotency-Key | form options / `kind`, `period`, `scope` (`all`, `class`, `section`), `class_id?`, `issue_date`, `due_date` → `message`, `run`. More than 150 students: `run.status` is not `done` yet, ask `/fees/generate/runs/{id}` |
| GET | `/messages/compose` | messages.bulk | `classes`, `templates`, `sms` (null: no SMS set up) |
| POST | `/messages/preview`, `/messages/send` | messages.bulk; send with Idempotency-Key | `audience`, `body`, `channel` → count, parts, cost, samples / `message`, `batch` |
| GET | `/password-requests` | users.edit or users.reset_password | `requests[]` |
| POST/DELETE | `/password-requests/{user}` | same, **no** Idempotency-Key | `credentials` (`login`, `password`), never stored / removed from the list |
| GET | `/students/{id}` | students.view | Profile (`class` is "Left the school", "Passed out" or "… (inactive)" when he is not here), guardians (phones), emergency contact, `attendance` this month, `fees`, `open_invoices`, latest `result` |
| GET | `/staff?q=` | employees.view | Name, designation, phone, `today` (attendance mark if allowed) |
| GET | `/fees` | fees.view/collect/reports | `summary`, `today` receipts, `overdue` (biggest balance first, with guardian phone) |
| GET | `/notices` | notices.view/create/edit | Notices with `state` (live/scheduled/expired), `audiences`, `classes`, `can` |
| POST | `/notices` | notices.create | Same fields as the website (`title, body, audience, class_ids?, publish_on, expires_on?, is_pinned?`) |
| DELETE | `/notices/{id}` | notices.delete | |

Attendance for owners uses the teacher endpoints (`/teacher/home` registers, `/teacher/attendance/{section}`), which already cover every section for them.

## Endpoints (Phase 8G): TaleemERP SMS Phone app

Not signed-in users: the phone uses its own key (`Authorization: Bearer gw_…`) returned by pairing.

| Method | Path | Does |
|---|---|---|
| POST | `/gateway/pair` | `{school, code, device{brand,model,android,app_version}, sims[{slot,carrier,number?}]}` → `201 {token, phone, school, poll_seconds}`. Code from SMS settings, single use, 10 minutes. |
| POST | `/gateway/heartbeat` | `{battery, charging, network, sims, app_version, sms_pace?, wakes?{total, lowered}, wake_check?}` → state. `wakes`: wake-ups of the last 7 days and how many came with a lowered priority. `wake_check`: the id from the self-test wake-up (`{type: sms_wake, check}`); an app that sends `wakes` must name it. State has `wake_ok` (last wake-up answered within 5 minutes; null = never tried) and `wake_ok_label`. `sms_pace` (10–1000): SMS parts in 30 minutes the app works with; more than 28 is not used, and 28 without it. State has `paced` and `done_about_label` ("11:40 AM") while SMS wait, and `paced_by`: `android` (its limit) or `school` (the speed in SMS settings). |
| POST | `/gateway/jobs` | `{limit≤20, parts?, held?[ids]}` → `{jobs[{id,to,body,segments,sim_slot}], ...state}`. Respects pause, the daily limit, the school's speed (SMS an hour or a minute, SMS settings) and Android's limit: no more SMS parts than `parts` (what the app may send now by its own count), or without it than the website counts itself. `held`: every SMS the phone still has (waiting from a wake-up, being sent, or not reported yet); all others that are "sending" on it are given back at once, so the list must be complete, and `[]` means none. Leave it out when the phone cannot tell. Without `held`, SMS this phone got inside a wake-up (`sms_jobs`) and did not report are handed out again after 2 minutes; an SMS already sent must be reported as `sent`, not sent again. A phone that was in contact but did not report them gets only `sms_wake` for 24 hours. |
| POST | `/gateway/report` | `{results[{id, status: sent/delivered/failed/retry/not_tried, reason?, error?}], wait_seconds?}`. `wait_seconds` (≤1800): no SMS and no wake-up before. `retry` = try later. `reason`: `no_signal`, `radio_off`, `no_permission` never fail an SMS (waits 2, 5, 10, then 15 minutes); `limit` never fails it either and the whole phone waits 30 minutes; `unconfirmed` (it may have left) or an unknown reason stops after 3. `not_tried` = rest of a batch, costs nothing. Without `reason` the English `error` text is read. |
| any | `/gateway/*` refused | `401 {code: phone_removed}`: pair again. `403 {code: school_paused}` or `{code: key_missing}`: keep the connection and try later. State has `push_token_bad: true` when the app must get a new Firebase address. |
| DELETE | `/gateway/pair` | Disconnect this phone |

State: `school, phone, paused, active, daily_limit, sent_today, waiting, sim_slot, poll_seconds` (5 when there is work, otherwise 30).

## Endpoints (Phase 9)

### Chat (only while the school has chat on; otherwise `403 {code: "chat_off"}`)
| Method | Path | Does |
|---|---|---|
| GET | `/chat/threads?all=1&q=` | My chats (owner/principal: `all=1` for every chat). `unread_total`, `can_start`, `can_monitor`, `school_can_read` |
| GET | `/chat/contacts?q=` | Parent: children + their teachers. Teacher: students of my classes + their parents |
| POST | `/chat/threads` | `{student_id, user_id}` → open or find the chat |
| GET | `/chat/threads/{id}?after=&before=` | Messages (newest 40; `after` = only new ones); marks read |
| POST | `/chat/threads/{id}/messages` | `{body}` (Idempotency-Key) |
| POST | `/chat/threads/{id}/read` | Mark read |

`/me` has `chat: {enabled, can_monitor, unread}`. The push type is `chat`, with `thread` and `child`.

### School
| Method | Path |
|---|---|
| GET | `/teacher/exams` · `/teacher/exams/{exam}/papers/{paper}/marks` · POST same (`entries[]`, Idempotency-Key) |
| GET/POST | `/teacher/periods/{section}/{period}` (period attendance; home `periods[]` now has `period_id`, `taken`) |
| GET/POST | `/leave` · POST `/leave/{id}/decide` `{decision, note}` · POST `/leave/{id}/cancel` |
| GET | `/events?month=` (staff) · `/portal/events?month=` (families) |
| GET | `/library?search=` · `/library/borrowers?q=` · POST `/library/issues` · POST `/library/issues/{id}/return` · `/portal/children/{child}/library` |
| GET | `/admin/classes` · `/admin/exams` · `/admin/exams/{id}` · `/admin/reports` · `/admin/reports/{key}` (`result.columns/rows/totals`) · `/admin/certificates` · `/admin/inventory` |
