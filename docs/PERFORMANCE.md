# Speed (Phase 10)

## Why sign-in, sign-out and saving settings took 4–5 seconds on the live server
- The audit trail ("who did what") is written to its own database connection, `logs`. It uses the `LOG_DB_*` settings in `.env`, or the main database when those are empty.
- Page views never open that connection. Sign-in, sign-out and saves do, because they write an audit entry. That connection has a **3-second connect timeout**, and every slow request took about 3 s + 1 s.
- So the live server was waiting on the `logs` connection: either `LOG_DB_HOST` points to a host that answers slowly, or it fails and gives up after 3 seconds.

### What changed
1. Audit entries are now written **after the page has been sent** (Laravel `defer`, which works on LiteSpeed/LSAPI). A slow logs database can no longer make anyone wait.
2. **Admin → System status → Audit log database** shows how long that connection takes to open, whether it is the same as the main database, and the last failed write.
   - If it says "Slow" or shows an error: set `LOG_DB_HOST` to the same value as `DB_HOST`, or remove the `LOG_DB_*` lines so the main database is used. Then run `php artisan config:cache`.
3. **Slow pages** now also shows the slowest query of each request, with its connection name. The next slow page will say exactly where the time went.

## "The first tab switch after 30–60 minutes is slow"
- Microsoft Edge (and Chrome's Memory Saver) puts unused tabs to sleep. Coming back reloads the whole page.
- On shared hosting, PHP workers that have been idle are stopped, so that first reload also waits for a cold start.
- **Fix:** the scheduler now visits `/up` every 5 minutes on production ("keep-warm"), so a worker stays warm and the code cache stays loaded.
- **Optional, per computer:** in Edge, Settings → System and performance → "Never put these sites to sleep" → add `taleemerp.store`.

## Measured (local copy of the demo school, second request, server time only)

| Page / screen | Time | Queries |
|---|---:|---:|
| Owner dashboard (website) | 80 ms | 52 |
| Students list | 58 ms | 23 |
| Teacher dashboard | 76 ms | 49 |
| Parent portal home | 95 ms | 77 |
| App: `/me` | 26–41 ms | 10–15 |
| App: owner dashboard | 41 ms | 29 |
| App: teacher home | 53 ms | 27 |
| App: parent summary | 56 ms | 33 |
| App: chat list (teacher) | 42 ms | 31 |

App responses are small (1–3.5 KB of JSON), which matters on 2G/3G. The app also keeps a saved copy of each screen and uses ETag (unchanged data costs almost nothing) and the offline outbox (Phase 8).

## Found and fixed while measuring
- The **chat list failed for teachers and parents** once they had several chats. It looked up each child's class one at a time; the local copy refuses that, so it showed as an error, while the live server would have run many extra queries per chat.
- Now classes load together, unread counts come from one query, each child's teachers and parents are remembered within the request, and contact names load in one query. A test with several chats guards this.

## Load test and scale fixes (12 Dec 2026)

Production-like local copy (2 CPU cores, 8 PHP workers, opcache, caches on, debug off), demo school
scaled to 1,516 students, 1,532 parents, 76,000 attendance rows, 4,532 fee vouchers. 500 different
parents signed in with app tokens. The load generator ran on the same 2 cores (numbers are pessimistic).
No request failed in any test; overloaded means slower, not broken.

Baseline (before):

| Test | Requests/s | Typical wait |
|---|---|---|
| Parent app, 50 people | 62 | 0.8 s |
| Parent app, 200 people | 61 | 3.2 s |
| 400 parents open the app at once | 60 | 6.5 s |
| Owner website pages, 50 people | 36 | 1.3 s |

Fixes:

1. **Notifications in waves** (`PushService::queue`): audiences larger than
   `PUSH_WAVE_PER_MINUTE` (default 1,000) get the first group now and one group per minute
   (`push_outbox.send_after`). The every-minute cron sends all due rows (up to 45 s per run, was
   300 rows). Notices have an **Urgent** switch that skips the waves.
2. **Cheap "nothing changed"** and 3. **30-second screen memory** (`RememberApiResponses`
   middleware on the app API, `DataVersion`): a per-school data version changes on any database
   write for that school (noticed with `DB::listen`; token "last used", outbox, cache and
   idempotency tables do not count; audit uses its own connection). While the version and the
   date are the same, a phone's If-None-Match is answered with 304 without building the screen
   (up to 10 minutes), and a screen just built is reused for 30 seconds. Entries live in the
   database `cache` table (no files, so no inode use); expired rows are removed every 10 minutes.
   Switch off with `API_CACHE=false`.

After (same machine, same test):

| Test | Before | After |
|---|---|---|
| Parent app, fresh data, 50 people | 62 req/s · 0.8 s | 98 req/s · 0.5 s |
| Parent app, fresh data, 200 people | 61 req/s · 3.2 s | 106 req/s · 1.9 s |
| Repeat opens (phones have saved copies), 50 people | 79 req/s · 0.63 s | 143 req/s · 0.34 s |
| Repeat opens, 200 people | 85 req/s · 2.4 s | 136 req/s · 1.4 s |
| 400 parents open the app at once | 75 req/s · 5.3 s | 144 req/s · 2.8 s |

What is left per request is Laravel itself (sign-in check, school, rate limit). With waves of 1,000
parents a minute, a 20,000-parent school is notified over 20 minutes, which this capacity covers.
