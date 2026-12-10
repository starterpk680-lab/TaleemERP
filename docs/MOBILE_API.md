# TaleemERP mobile API (v1)

The API used by the TaleemERP Android apps (repository `starterpk680-lab/taleem-mob`). Base URL: `https://taleemerp.store/api/v1`.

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
| POST | `/auth/login` | — | `school, login, password, device_name, device_model?, os_version?, app_version?` → `token, must_change_password, school, user`. `login` may be email, username, mobile (03…/+92…) or CNIC/B-Form. |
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
