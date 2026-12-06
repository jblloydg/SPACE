# SPACE — Front-end handoff (back end finished, Dec 6, 2026)

**For:** FE-1 (UI/UX lead: student and mayor pages) and FE-2 (staff pages). **From:** L.
**Status:** the whole back end for v1.0.0 is done, tested and merged into `SPACE` `dev`. Every endpoint is real, so
**build against the real API**; mocks are only a fallback when you work without the back end running.

Read in this order: this file → `CLAUDE.md` §4 (rules) → `docs/api/contracts/_conventions.md` → the contract of the
module you are building (`docs/api/contracts/<module>.md`, every endpoint with a real example response).
The plain-language description of the whole system is `docs/SYSTEM-OVERVIEW.md`.

---

## 1. Run the back end on your machine (10 minutes)

1. Pull: in `SPACE-FE`, `git fetch upstream && git checkout dev && git merge upstream/dev` (CLAUDE.md §22). The back-end
   code arrives with it; you never edit it.
2. XAMPP: start Apache + MySQL. Make a database `space` in phpMyAdmin (utf8mb4).
3. Copy `.env.example` to `.env`. Keep `APP_ENV=local`, `AUTH_DRIVER=dev` and every `*_DRIVER=fake`. Set `DB_*` and
   `APP_URL` (e.g. `http://localhost/SPACE-FE/public`).
4. Load the data: `php database/migrate.php --fresh --seed` (or import `database/space_db.sql` in phpMyAdmin).
   Run the same command any time to reset to the seed.
5. Open `APP_URL/login` → **"Log in as a seeded test user"**. Or run `php -S 127.0.0.1:8000 -t public public/index.php`
   and open `http://127.0.0.1:8000/login`.

Seeded users (email = `<name>@` + `SCHOOL_EMAIL_DOMAIN`):

| User | Roles | Use it for |
|---|---|---|
| `admin` | Admin | admin pages |
| `programhead` | Program Head + Faculty | approvals, petitions, reports |
| `adviser1` | Batch Adviser + Faculty | sections, offerings, students |
| `faculty1`, `faculty2` | Faculty | timetable, claims, reservations, attendance |
| `mayor1` | Mayor + Student | confirm join requests, QR scanning when allowed |
| `student1` | Student (regular) | My Schedule, joins, petitions |
| `student2` | Student (irregular) | per-subject joins |
| `student3` | Student (3rd year, pre-elective) | 3rd/4th-year sections |

Without Google keys nothing breaks: emails go to `storage/logs/mail.log`, calendar events to
`storage/fake-calendar.json`, Sheets to `storage/fake-sheets/`, holidays come from a built-in list.

---

## 2. Where your pages go (no route edits needed)

The back end now serves your pages from view files. You add files; the URL appears.

| File you create | URL | Who can open it |
|---|---|---|
| `app/Views/pages/student/dashboard.php` | `/student` | users with the Student role |
| `app/Views/pages/student/<page>.php` | `/student/<page>` | Student |
| `app/Views/pages/mayor/…` | `/mayor`, `/mayor/<page>` | Mayor |
| `app/Views/pages/faculty/…` | `/faculty`, `/faculty/<page>` | Faculty |
| `app/Views/pages/adviser/…` | `/adviser`, `/adviser/<page>` | Batch Adviser |
| `app/Views/pages/program-head/…` | `/program-head`, `/program-head/<page>` | Program Head |
| `app/Views/pages/admin/…` | `/admin`, `/admin/<page>` | Admin |
| `app/Views/pages/app/<page>.php` | `/app/<page>` | anyone logged in (rooms, room detail, notifications, settings, announcements) |

- Page names: lowercase letters, digits and `-` (e.g. `my-schedule`). A missing file answers 404; the wrong role
  answers 403; not logged in → `/login`.
- **Ids go in the query string:** `/app/room?id=3`, `/faculty/attendance?session=12`.
- Each page gets `$user`, `$area`, `$page` and `$csrfToken` (escape output with `e()`). Everything else comes from the
  API with JavaScript.
- **Layout:** FE-1 creates `app/Views/layout/app.php` (it receives `$content` plus the same variables). Until that file
  exists, pages use the plain `layout/main.php`. Put `<meta name="csrf-token" content="<?= e($csrfToken) ?>">` and the
  base path (`<?= e(\App\Core\View::basePath()) ?>`) in it so `api.js` can find them.
- **After login** the back end sends each user to their active role's dashboard as soon as that `dashboard.php` exists
  (until then: `/demo/state`). Keep `/demo/state`: it is the session/cookie demo for the defense (§11).
- The login page (`app/Views/auth/login.php`) and the 2-step profile form (`app/Views/profile/form.php`) already work.
  Restyle them freely but **keep the form field names, the form actions and the `_csrf` hidden field**.

---

## 3. Talking to the API

- Base: `<base path>/api/v1`. JSON in, JSON out. Same session cookie as the page (no API key in the browser).
- Envelope: `{ "ok": true, "data": …, "meta": {…} }` or `{ "ok": false, "error": { "code", "message", "fields" } }`.
  `fields` = `{ field: ["message"] }` → show under the form inputs.
- **CSRF:** `GET /me` once per page (or read the meta tag); send header `X-CSRF-Token` on every POST/PUT/PATCH/DELETE.
- **Start every page with `GET /me`:** name (`name_first_last`, `name_last_first`), `roles[]` (each with `dashboard`),
  `active_role`, `profile_complete`, `preferences` (theme, view, last_viewed_rooms) and `csrf_token`.
- Role switch (users with 2+ roles): `POST /me/active-role {"role":"FACULTY"}` → go to that role's `dashboard`.
- Lists: `?page=&per_page=` (max 100), `?q=`; `meta.total`, `meta.total_pages`.
- `PUT` = partial update. `DELETE` **hides** (rooms, subjects, users, announcements, blocked dates, enrollments); admins
  see hidden rows with `?include_hidden=1` and bring them back with `PUT {"restore": true}`.
- Status codes to handle: 401 (→ `/login`), 403 `FORBIDDEN` (show the message), 404, 409 `CONFLICT` and specific codes
  (show the message; for bookings offer queue/overwrite, below), 422 (field errors), 423 `LOCKED` (someone else is
  claiming — show their name), 429 (wait), **502** `HOLIDAY_SERVICE_DOWN` / `SHEETS_SERVICE_DOWN` /
  `MAIL_SERVICE_DOWN` (an outside service failed; nothing changed; show the message).
- **Public `GET /config`** (no login): `app_name`, `school_domain`, `auth` (dev/google), `recaptcha {enabled, site_key}`,
  `time_grid {step_minutes: 15, from, to}`, `timezone`.

### api.js (FE-2's, on `feature/fe-staff-mock-shell`)
It already accepts the envelope above. **Every module now exists in the back end**, so use `USE_MOCKS = off` (or
`auto` with every module in `LIVE_MODULES`). Keep the mock files only for offline work; when you make one, copy a real
response from the contract so the shape matches.

---

## 4. Words, statuses and badges (use exactly these)

**Class on a date** (`status` in My Schedule, timetables, room schedules, daily report):

| Status | Show | Notes |
|---|---|---|
| `SCHEDULED` | normal | |
| `MOVED` | "Moved to ROOM / time" | `room_other` = typed place outside the room list; `from_attendance` = came from the attendance "room used" |
| `ONLINE` | "Online class" + **Join** button | `meet_link` (Google Meet) |
| `RELEASED` | **"There's no class in this hour."** | no teacher name for students/public |
| `WAITING_ROOM` | "Waiting for the room" | teacher turned the class back on; it is in the queue |
| `OVERWRITTEN` | "Overwritten · Scheduled · name" | `overwrite` object has the chain |
| `HOLIDAY` | holiday name | from blocked dates |
| `SUSPENDED` | "Classes suspended" | |

**Time status** (`time_status`): `DONE` → gray, `ONGOING` → "Now", `NEXT` → highlighted, `UPCOMING` → normal.
(Instructor's must-have: past classes gray, next one highlighted.)

**Who holds a room/slot** (room schedule `holder_label`, reservation detail):
`Reserved · <name>` = the original holder · `Scheduled · <name>` = who got it by queue or overwrite ·
`Queue · <name> (schedule owner)` = a teacher waiting to get their own class back.
A released class shows the room as **Available — "There's no class in this hour"**, with no subject or teacher
(the Program Head and admin do see them).

**Reservation statuses:** `PENDING`, `APPROVED`, `REJECTED`, `CANCELLED`, `COMPLETED`, `OVERWRITTEN`.
**Reservation types** (`GET /reservations/types`): `MAKEUP`, `SPECIAL`, `DEFENSE`, `REVIEW`, `ORG`.
**Join requests:** `PENDING`, `CONFIRMED`, `REJECTED`, `CANCELLED`. **Attendance:** `PRESENT`, `ABSENT`, `LATE`, `EXCUSED`.
**Petitions:** `OPEN`, `THRESHOLD_REACHED`, `OPENED`, `FACULTY_ASSIGNED`, `SCHEDULED`, `CLOSED`, `CANCELLED`.
**Names:** lists and attendance use `Last, First M.` (`name_last_first`); everything else `First M. Last`.

---

## 5. Rules the screens must follow

1. **Time pickers use 15-minute steps** between `time_grid.from` and `time_grid.to` (`/config`, also `meta.time_grid`
   on `GET /reservations`). Room schedules return free ranges per day — use them to offer only free times.
2. **Approval switch:** don't hard-code which bookings need approval. After `POST /reservations` read the returned
   `status` (`PENDING` → "Waiting for the Program Head", `APPROVED` → done). Only the admin's Settings page shows the
   switch (`booking_approval_required`, `booking_approval_types`).
3. **Before booking**, call `POST /reservations/check` (dry run): it returns conflicts, suggestions (other rooms/times),
   `can_queue` and `can_overwrite`. Offer **Join the queue** / **Overwrite (teachers)** / a suggestion.
4. **Lock indicator:** while a teacher is on the reserve/overwrite/claim screen, take the lock
   (`POST /slot-locks {"room_id","date","action"}` or `{"offering_id","action":"CLAIM"}`), poll
   `GET /slot-locks/status` every ~2 s, and show "**[Name] is claiming this room…**" when someone else holds it.
   Release it (`DELETE /slot-locks`) when leaving. 423 = someone else is first.
5. **Overwrite:** a reason is required. An overwritten slot cannot be overwritten again: offer "Request this slot"
   (`POST /reservations {"on_overwrite_id", "purpose"}`) instead. Show the chain (original → A → B) from
   `GET /overwrites/{id}`. **Undo** only for the Scheduled or Reserved person. **The Program Head has no overwrite
   screen** (they cannot undo or change overwrites).
6. **Class on/off toggle** (teacher's timetable): turn off for this **date** or **weekly** (rest of the term),
   `POST /meeting-slots/{id}/release {"date","scope":"DATE|WEEKLY","reason"?}`; turn on with
   `DELETE /meeting-slots/{id}/release?date=&scope=`. If the answer says it went to the queue, show
   "Waiting for the room — you are in the queue as the schedule owner". Also **Move** (other room/time) and
   **Online** (Meet link) for one date: `POST /meeting-slots/{id}/changes`; undo with `DELETE /slot-changes/{id}`.
7. **Attendance "room used" is required:** pre-fill from `GET /attendance-sessions/room-suggestion`; the dropdown ends
   with **"Others…"** (free text → `room_other`). Warn: "Using a room that is not the scheduled one marks the class as
   Moved there for that date."
8. **QR:** draw the QR **in the browser** from `GET /me/qr` → `payload` (`SPACE-QR:…`) with a JS QR library saved in
   `public/assets/vendor/` (not a CDN or QR website: the token must not leave the page). "Reset my QR" →
   `POST /me/qr/reset`. Teachers scan with the phone camera (a JS QR scanner) and send `POST /attendance-sessions/{id}/scan {"qr"}`.
   QR mode per session: `PUT /attendance-sessions/{id}/qr-mode {"mode":"OFF|TEACHER|TEACHER_MAYOR"}`. The mayor's scan
   screen lists sessions from `GET /attendance-sessions/qr-open` and shows only the scanned name — **never the list**.
9. **Joins:** students have **no conflict check** — just send the request. Mayors **confirm/reject only** (no Remove
   button). Remove (`DELETE /enrollments/{id}`) only for the adviser and the assigned teacher.
10. **Released classes are anonymous** to students and other teachers. Don't add teacher names to anything a student
    sees for a released slot.
11. **reCAPTCHA:** the login page reads `GET /config`; when `recaptcha.enabled`, render the widget with `site_key`
    and send `g-recaptcha-response` with the Google sign-in link/form. With the fake driver no widget is shown.
12. **Cookies the defense must see** (§11): theme and day/week view (`PUT /me/preferences {"theme","view"}`), recent
    rooms (`POST /me/recent-rooms {"room_id"}` when a room page opens), remember-me (checkbox on login).
13. Generic placeholder data only. Never type real section codes into mocks, screenshots or examples.

---

## 6. Pages to build

`→` = endpoints the page uses. Everything here exists and is documented with examples in `docs/api/contracts/`.

### Shared (`/app/…`, FE-1 owns the layout; any logged-in user)
| Page | What | → |
|---|---|---|
| layout + navbar | sidebar per role, role switcher, **bell** with unread badge, theme toggle, logout (POST `/logout` with `_csrf`) | `GET /me`, `GET /notifications?unread=1` (`meta.unread`), `POST /me/active-role`, `PUT /me/preferences` |
| `/app/rooms` | **Vacant Room Finder**: now / chosen time + duration / min capacity / type | `GET /rooms/vacant?at=&duration=&capacity=&room_type=`, `GET /rooms` |
| `/app/room?id=` | room detail: photos, today/week schedule with `holder_label`, free ranges | `GET /rooms/{id}`, `GET /rooms/{id}/schedule?date=&days=1|7`, `POST /me/recent-rooms` |
| `/app/notifications` | list, mark read, read all, delete | `/notifications…` |
| `/app/announcements` | current announcements | `GET /announcements` |
| `/app/settings` | theme, day/week view, my QR (+ reset), recent rooms | `/me/preferences`, `/me/qr`, `/me/qr/reset` |
| error pages | 403 / 404 / 500 look | — |

### Student and mayor (FE-1)
| Page | What | → |
|---|---|---|
| `/student` dashboard | today's classes with time status, next class highlighted, announcements | `GET /me/schedule?week_of=`, `GET /announcements` |
| `/student/schedule` | **My Schedule** day/week, statuses (§4), Meet links, "There's no class in this hour", **download as image + PDF** | `GET /me/schedule?week_of=` |
| `/student/join` | regular: pick a section; irregular: pick offerings from any sections; **My Requests** list + cancel | `GET /sections`, `GET /offerings`, `POST /join-requests`, `GET /join-requests` (a student sees only their own), `DELETE /join-requests/{id}` |
| `/student/attendance` | my attendance per subject | `GET /attendance-records` |
| `/student/petitions` | browse, file (subject + kind + availability), sign / withdraw, my petitions | `GET /petitions`, `POST /petitions`, `POST|DELETE /petitions/{id}/sign`, `GET /subjects` |
| `/student/qr` | my account QR, big, for scanning | `GET /me/qr` |
| `/mayor` dashboard | pending join requests for my section: **Confirm / Reject only** | `GET /join-requests?status=PENDING` (show buttons only when `can_decide`), `POST /join-requests/{id}/confirm|reject` |
| `/mayor/scan` | QR scanning when the teacher allows it (name only) | `GET /attendance-sessions/qr-open`, `POST /attendance-sessions/{id}/scan` |
| `/mayor/rooms` | request a room for review sessions / org activities | `/reservations/check`, `POST /reservations`, `GET /reservations?mine=1` |

### Faculty (FE-2)
| Page | What | → |
|---|---|---|
| `/faculty` dashboard | today's classes (time status), pending things, my load | `GET /me/timetable?week_of=`, `GET /approvals`, `GET /faculty/{id}/load` |
| `/faculty/timetable` | week/day timetable; per class & date: **on/off toggle** (date/weekly), **Move**, **Online** | `GET /me/timetable`, `/meeting-slots/{id}/release`, `/meeting-slots/{id}/changes`, `/slot-changes` |
| `/faculty/claim` | unclaimed offerings → **Claim** (lock indicator); "Claimed by [Teacher]"; unclaim | `GET /offerings?unclaimed=1` / `?mine=1`, `POST /offerings/{id}/claim|unclaim`, `/slot-locks` |
| `/faculty/slots?offering=` | weekly meeting slots editor (LEC/LAB, room, day, 15-min times); 409 = weekly clash | `/meeting-slots` CRUD |
| `/faculty/reservations` | book (by type) with check → queue / overwrite / suggestion; my bookings; my queue; my overwrites (+undo) | `/reservations…`, `/queue…`, `/overwrites…`, `/meeting-slots/{id}/overwrite`, `/slot-locks…` |
| `/faculty/attendance` | open a session (room used + Others), roll call (default Present, mark exceptions), QR mode + scanner, close | `/attendance-sessions…`, `/attendance-records…` |
| `/faculty/students?offering=` | class list with **Remove**; pending joins with Confirm/Reject | `GET /enrollments`, `DELETE /enrollments/{id}`, `/join-requests…` |
| `/faculty/petitions` | claim opened petition classes | `GET /petitions?status=OPENED`, `POST /petitions/{id}/claim` |

### Batch Adviser (FE-2)
| Page | What | → |
|---|---|---|
| `/adviser` dashboard | my sections, pending joins | `GET /sections`, `GET /join-requests` |
| `/adviser/sections` | **code builder**: year → pre-elective (3rd/4th only) → letter → preview (editable) | `GET /pre-electives`, `GET /sections/preview-code`, `/sections` CRUD |
| `/adviser/offerings?section=` | assign subjects to the section; **reassign** a teacher; edit slots | `/offerings` CRUD, `POST /offerings/{id}/reassign`, `/meeting-slots` |
| `/adviser/students?section=` | confirm/reject joins; add/remove students; set the mayor | `/join-requests…`, `/enrollments…`, `PUT /sections/{id} {"mayor_id"}` (user must hold the Mayor role) |

### Program Head (FE-2)
| Page | What | → |
|---|---|---|
| `/program-head` dashboard | tiles + charts, **today's classes** (who teaches, online, no class) | `GET /reports/summary`, `GET /reports/daily` |
| `/program-head/approvals` | one inbox: room requests, petitions at threshold, claims to confirm | `GET /approvals`, `/reservations/{id}/approve|reject`, `/petitions/{id}/open|confirm-claim` |
| `/program-head/petitions` | demand chart, best slots ("fits 22 of 27"), open → confirm claim → schedule → close/cancel | `/petitions/demand`, `/petitions/{id}/demand?minutes=`, `/petitions/{id}/…` |
| `/program-head/reports` | daily, faculty activity (month), **teaching load with student counts**, room usage; CSV / Google Sheets export | `/reports/*`, `GET /exports/{report}?format=csv`, `POST /exports/{report}` |
| `/program-head/announcements` | post / edit / hide | `/announcements` |

### Admin (FE-2)
| Page | What | → |
|---|---|---|
| `/admin` dashboard | charts (room usage, peak hours, bookings per type, petition demand) | `GET /reports/summary`, `/reports/room-usage` |
| `/admin/terms`, `/admin/pre-electives`, `/admin/subjects` | CRUD (+ activate term, hide/restore) | `/terms`, `/pre-electives`, `/subjects` |
| `/admin/rooms` | CRUD + photos (multipart `photo`, max 3 MB) | `/rooms`, `/rooms/{id}/photos` |
| `/admin/users` | pre-register staff, assign roles, disable | `/users`, `PUT /users/{id}/roles` |
| `/admin/blocked-dates` | holidays, admin blocks, **suspensions** (warn: cancels bookings), **Sync holidays** (year) | `/blocked-dates`, `POST /blocked-dates/sync` |
| `/admin/import-export` | import rooms / schedule from the Google Sheet or a CSV file (read the file in the browser, send its text); show warnings with row numbers; exports | `POST /imports/{rooms|schedule}`, `/exports/{report}` |
| `/admin/integrations` | which services are real or fake, calendar sync health, recent failures; **Send test email**, **Sync calendar now** (+ full resend) | `GET /integrations`, `POST /integrations/test-email`, `POST /integrations/calendar-sync` |
| `/admin/settings` | booking rules, **approval switch**, approval types, email notifications on/off, petition minimum, lock time, QR late minutes, Student ID format | `GET|PUT /settings` |
| `/admin/api-keys` | create (secret shown **once**), scopes, revoke | `/api-keys…` |
| `/admin/audit-log` | filterable log | `GET /audit-logs` |

---

## 7. FE-2's paused work (start from it)
Branch `SPACE-FE` `feature/fe-staff-mock-shell` (`public/assets/js/FE2-STATUS.md`): `api.js`, an in-browser mock
server, `ui.js` (toasts, confirm, form dialog with field errors), `data-table.js` (config-driven CRUD table),
`timetable.js` (week/day grid with "There's no class in this hour"), `lock-indicator.js`, `charts.js`, `app.js`
(page registry: views print `<div id="page-root" data-page="…">`). Not yet browser-tested. Two corrections against the
final back end: **no Program Head overwrite/undo page** (rule 5 above), and the Program Head's reports **do** show who
released a class (decision Dec 5); students still never see it.

## 8. Done means
- Works on the seed data against the real API, logged in as each role that uses it; no console errors or PHP warnings.
- Phone and desktop layouts; light and dark theme.
- Every error message from the API is shown to the user (no silent failures).
- One screenshot per page in `docs/screenshots/<area>-<page>.png` (instructor requirement: every page).
- PR into `SPACE-FE` `dev`, reviewed by your partner, then handover to L (CLAUDE.md §22) with a §17 Report.
