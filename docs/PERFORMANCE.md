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
