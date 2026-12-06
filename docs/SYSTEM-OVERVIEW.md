# SPACE v1.0.0 — Full system overview

**SPACE: Scheduling Platform for Academic Classes and Events** — class schedule tracking, attendance, room
reservation and petition classes for the IT Program of DOrSU.

This is the one document to read when checking the finished system. It describes what SPACE does, every rule it
follows, every page the front end must have, how the back end is built, and how to run and test it.
State: **back end finished and merged (Dec 6, 2026); front end in progress.** The rules come from `CLAUDE.md`
(the source of truth); section 15 lists every decision made while building.

---

## 1. The problem and what SPACE does about it

IT students' official COR schedules are often wrong, and the real schedules keep changing. Students make their own
"schedule pictures" that go out of date. Rooms are claimed and released informally, so nobody knows which room is
really free. Make-up classes, defenses and org activities struggle to find rooms. Petition and summer classes are
organized in group chats with no clear head count. Nobody can easily confirm who really belongs to a subject.

SPACE is one always-current source of truth for the IT Program:

- who belongs to which section and subject, and who teaches it
- where and when each class meets, and **whether it is actually held this hour**
- which rooms are free right now, and a fair way to book, queue for and take over rooms
- attendance, which also proves who belongs to a class
- how many students need a petition or summer class, and at what time most of them can attend

Out of scope: equipment borrowing and PC monitoring (the lab PCs don't work; labs are used as plain rooms).

---

## 2. Who uses it

A person can hold several roles (for example Faculty + Batch Adviser). They pick an **active role**, which decides
their dashboard; permission checks use every role they hold.

| Role | What they do |
|---|---|
| **Student** | Sign in, complete the profile, join a section (regular) or single subjects (irregular), see **My Schedule** (and download it), see whether a class is held this hour, find vacant rooms, file and sign petitions, see own attendance, show their QR |
| **Mayor** (a student who represents a section) | Student + **confirm or reject** join requests for their section (never remove), request rooms for review sessions and org activities, scan classmates' QR codes **only when the teacher allows it** (sees only the scanned name) |
| **Faculty (Teacher)** | Claim a section's subject, set its weekly room/day/time, turn a class off/on for a date or for the rest of the term, move it or put it online for a date, confirm/remove students, take attendance (roll call + QR), reserve rooms, queue, overwrite, claim petition classes |
| **Batch Adviser** | Create the sections they advise (code builder), decide which section takes which subject, reassign a teacher, confirm/remove students, set the section's mayor, edit meeting slots |
| **Program Head** | Approve room requests that need approval, run petitions (open, confirm the teacher, schedule, close), see dashboards and reports (who teaches each day, teaching load, room usage, petition demand), post announcements. **Has no part in overwrites.** |
| **Admin** (secretary / system admin) | Terms, pre-electives, subjects, rooms (+ photos), users and roles, blocked dates and suspensions, holiday sync, imports/exports, settings (incl. the approval switch), API keys, audit log, outside-service status |

---

## 3. The building blocks

| Thing | Meaning |
|---|---|
| **Term** | School year + semester (FIRST, SECOND, SUMMER). One is **active**. Sections are made fresh every term. |
| **Pre-elective** | 3rd/4th-year track (BAN, MGD, MMD …), an admin-managed list, never hard-coded |
| **Section** | `IT` + year + letter for 1st/2nd year (placeholder in the seed: `IT1X`); 3rd/4th year → `IT` + pre-elective + year + letter. The code is generated but editable, unique per term. Has a batch adviser and optionally a mayor. |
| **Subject** | Curriculum entry: code, title, units, year level, type LECTURE / LABORATORY / LEC_LAB, a tracing number (`SUBJ-0001`) |
| **Offering** | One subject taught to one section in one term. Created by the adviser, **claimed** by a teacher. |
| **Meeting slot** | One weekly meeting of an offering: LEC or LAB, room, weekday, start and end. Repeats every week until the term ends. |
| **Join request → Enrollment** | A student asks to join; once confirmed, the student is enrolled in the offering(s). |
| **Reservation** | A one-off room booking for a date and time (make-up, special class, defense, review session, org activity). |

All times are on a **15-minute grid** between 07:00 and 22:00 (admin settings).

---

## 4. Features and their rules

### 4.1 Sign-in and profile
- **Google sign-in with the school email.** The server checks the ID token and the school domain; other domains are
  refused. Optional "remember me" (cookie with a token stored hashed). reCAPTCHA protects the sign-in when keys are set.
- **Dev login** for local work only (needs `APP_ENV=local` and `AUTH_DRIVER=dev`, answers only 127.0.0.1/::1, and the
  app refuses to start in production with it on).
- **First login → 2-step profile:** last, first, middle name ("No middle name" option), suffix, then student ID
  (unique, format set by the admin, e.g. `2026-0001`), year level, regular/irregular, pre-elective.
  Names are shown as `Last, First M.` in lists and attendance, `First M. Last` elsewhere.
- New users get the Student role by default (admin setting); staff are pre-registered by the admin with their roles.

### 4.2 Academic setup
- Admin/Program Head: terms (activate one), pre-electives, subjects (full CRUD; delete = hide).
- Batch adviser: sections with the **code builder** (year → pre-elective for 3rd/4th → letter → preview, editable).
- Adviser: offerings (which section takes which subject).
- **Claiming:** any teacher may claim an unclaimed offering; **first claim wins**; others see "Claimed by [Teacher]".
  The adviser of the section or the admin can reassign. A live lock shows "[Name] is claiming…" to others.
- **Meeting slots** are set by the claiming teacher, the section's adviser, the Program Head or the admin. The room,
  the teacher and the section must be free **every week** at that time (409 otherwise). A permanent change notifies the
  enrolled students; the old room's future dates go to the queue; dates where the new room already has a one-off
  booking wait in the queue and come back by themselves.

### 4.3 Joining
- **Regular** student → requests a whole section (all its offerings). **Irregular** → requests single offerings from
  any sections.
- **Confirm/reject:** the section's batch adviser, the offering's teacher, or the section's mayor (never your own
  request). **Remove from a class:** adviser or teacher only, never the mayor. Removing hides the enrollment.
- No personal timetable-clash check for students (by design); in-charge roles remove anyone who doesn't belong.
- Every step notifies the people involved (in-app + email).

### 4.4 My Schedule and teacher timetables
- Built automatically from confirmed enrollments (student) or claimed offerings (teacher); always current.
- Day and week views for any week of the term. For each class on a date:

| Status | Meaning |
|---|---|
| `SCHEDULED` | normal |
| `MOVED` | another room or time for that date (or a place outside the room list, `room_other`) |
| `ONLINE` | online that date, with a Google Meet link |
| `RELEASED` | the teacher turned it off: **"There's no class in this hour."** |
| `WAITING_ROOM` | the teacher turned it back on but the room is taken; waiting in the queue |
| `OVERWRITTEN` | another teacher took the room that date (chain visible) |
| `HOLIDAY` / `SUSPENDED` | blocked date |

- Time status: `DONE` (past, gray), `ONGOING`, `NEXT` (highlighted), `UPCOMING`.
- Download as image/PDF is a front-end feature (should-have, strongly recommended).

### 4.5 Class changes by the teacher
- **On/off toggle:** turn a class off for one **date** or **weekly** (that date and every later one this term). It is
  anonymous: no notification, the room shows as free with no teacher name, students see "There's no class in this hour".
  The Program Head and admin can see who released (reports); students and other teachers cannot.
- **Back on:** if someone booked the room meanwhile, the teacher joins the queue as the **schedule owner**
  ("Queue · name (schedule owner)", no special priority); the class shows `WAITING_ROOM` and returns by itself.
- **Move** (other room/time) or **Online** (Meet link) for one date; undo any time. Moving or going online frees the
  room for the queue.

### 4.6 Rooms and the Vacant Room Finder
- Rooms: code, name, type (classroom/laboratory), building, floor, capacity, notes, photos (jpg/png/webp, 3 MB).
  Delete = hide.
- **Vacant Room Finder:** free now, or at a time + duration, with a minimum capacity and type.
- **Room schedule** (day or week): every class and booking with `Reserved · name` / `Scheduled · name`, released
  classes as "Available — There's no class in this hour", and the free ranges per day for booking pickers.

### 4.7 Reservations
- Types (each with its own rules — Strategy pattern): **MAKEUP**, **SPECIAL**, **DEFENSE**, **REVIEW**, **ORG**.
  Class-related types need an offering/section, and then the **teacher and section** must be free too, not just the room.
- Rules from settings: day window (07:00–22:00), minimum lead time (30 min), maximum length (300 min), 15-minute steps,
  no booking on blocked dates.
- **Dry run** (`/reservations/check`) before saving: conflicts, other free rooms/times, whether you may queue or overwrite.
- **Approval switch (admin only):** off → every request is approved at once. On → teachers' requests of the types in
  `booking_approval_types` (default SPECIAL, DEFENSE, ORG) and every request from students/mayors wait for the
  Program Head.
- Statuses: `PENDING` → `APPROVED` / `REJECTED`; `APPROVED` → `COMPLETED` (after the date), `CANCELLED` or
  `OVERWRITTEN`. Approved bookings appear on the shared Google Calendar.

### 4.8 Queue
- Anyone can queue for a taken slot. When it frees up (cancelled, released, moved, online, overwrite undone), the
  **first person in the queue automatically gets it** ("Scheduled · name") and is notified. Order = time of joining,
  to the millisecond. Old entries expire; suspensions close queues on those dates.

### 4.9 Overwrite
- A teacher can take a room someone holds — a booking or one date of a class — with a reason, no approval needed
  (teachers are trusted). The attendance "room used" can also cause one automatically.
- Words: **Reserved · (name)** = the original holder; **Scheduled · (name)** = who took it. The slot shows
  "Overwritten · Scheduled · (name)"; the original holder stays visible and is notified; it is audit-logged.
- **An overwrite can't be overwritten directly**: you make a request on it, the Scheduled person accepts, and the
  chain grows (original → A → B …).
- **Undo** (Command pattern): only the Scheduled or the Reserved person. The slot goes back to the previous holder
  (a request that was pending comes back pending). **The Program Head cannot undo or change overwrites and is not
  notified about them.**

### 4.10 Fairness when two people act at once
- First come, first served: each claim/booking/overwrite locks the room row (`SELECT … FOR UPDATE`) inside a
  transaction; whoever arrives second waits, then sees the new state.
- A short `slot_locks` row (90 s, admin setting) lets others see "[Name] is claiming this room…"; 423 LOCKED if they try.
- The database itself refuses two active bookings of the same room/date/start (unique generated column).
- Tested with parallel requests: exactly one wins.

### 4.11 Attendance
- The teacher opens a **session** for a class on a date; everyone starts PRESENT and the teacher marks exceptions
  (ABSENT, LATE, EXCUSED, with remarks). Closing locks it. Extra meetings without a class slot are allowed.
- **Room used is required** (pre-filled from the schedule, or "Others…" free text). Using someone else's room records
  an automatic overwrite; using a room other than the scheduled one marks the class **MOVED** there for that date and
  frees the old room. Changing the room used or deleting the session undoes this.
- **Account QR:** each person has one QR holding `SPACE-QR:<random token>` (no id or student number). The page draws
  it in the browser. Reset makes a new token. Per session the teacher sets QR mode **OFF / TEACHER / TEACHER_MAYOR**;
  scans after 15 minutes (setting) count as LATE; the mayor sees only the scanned name.
- Students see only their own attendance; advisers their sections; Program Head/admin everything.

### 4.12 Petition and summer classes
- A student files a petition for a subject (SUMMER or REGULAR term) with the days/times they can attend; others sign
  with their own availability (and may withdraw).
- Reaching the minimum (15 by default, or set per petition) → **THRESHOLD_REACHED** → Program Head **opens** it →
  teachers **claim** it (first claim wins) → Program Head **confirms** → **schedules** it (room/day/time through the
  normal conflict check) → **closed** (or **cancelled** for low demand). Petitioners are notified at each step.
- The demand view shows petitioners per subject and the **best slots** ("fits 22 of 27") with a heat map.
- It measures demand only; it is not enrollment.
- Scheduled petition classes go on the shared calendar as weekly events until the term ends.

### 4.13 Holidays, blocked dates, suspensions
- Public holidays are copied from Nager.Date into `blocked_dates` (admin button or command). Missing ones
  (Eid'l Fitr/Adha, sudden proclamations) are added by hand. A holiday added later **keeps existing bookings**; it
  only blocks new ones, and classes show HOLIDAY.
- **Suspension:** cancels the bookings it covers, closes those queues, notifies everyone affected.
- If the holiday service is down, booking still works (the copy is local); the sync answers 502.

### 4.14 Notifications, email, announcements
- In-app bell for every event (joins, claims, bookings, approvals, queue promotions, overwrites, petitions,
  suspensions, schedule changes). Releases send nothing (anonymous).
- The same notifications go by email (Brevo) when the admin setting `email_notifications` is on.
- Announcements by the Program Head/admin for ALL, STUDENTS or FACULTY, with an optional expiry.

### 4.15 Dashboards and reports (instructor's must-haves)
- **Summary** tiles and small charts for the Program Head/admin dashboard.
- **Daily:** every class that day — holding class / online / moved / no class, time status, enrolled count, room used,
  teacher.
- **Faculty activity** for a month: who teaches on which day.
- **Teaching load:** teacher → subjects → enrolled students (a teacher sees only their own).
- **Room usage:** scheduled vs used vs booked hours, "Others", peak hours.
- **Petition demand.** Every report includes Chart.js-ready data; any report downloads as **CSV** or goes to its own
  tab in the **Google Sheet**.

### 4.16 Imports
- Admin imports **rooms** or the **master schedule** from the Google Sheet or a CSV file. All-or-nothing; a bad row
  stops the import and is named; weekly clashes come back as warnings (or stop it in strict mode).

### 4.17 Admin tools
- Users: pre-register staff with roles, change roles, disable (history kept).
- **Settings:** Student ID format + example, default sign-up role, day window, lead time, maximum length, approval
  switch and types, email notifications, lock time, petition minimum, QR late minutes, API rate limit.
- **API keys** for outside programs: `X-API-Key: space_…`, shown once, stored hashed, scoped (`rooms:read`,
  `reservations:write`, `reports:*` …), revocable, rate-limited.
- **Audit log** of every sensitive action. **Integrations page:** which services are real or fake, calendar sync health,
  recent failures, test email, calendar re-sync.

---

## 5. Pages (what to check once the front end is done)

The back end serves the pages from `app/Views/pages/<area>/<page>.php` at `/<area>/<page>`; each area is role-checked.
Full list with endpoints: `docs/planning/FRONTEND-HANDOFF.md` §6.

| Area | Pages |
|---|---|
| Public | Login (Google button, dev login locally, remember me, reCAPTCHA when on), 2-step profile form |
| Shared `/app` | Vacant Room Finder, room detail (photos + schedule), notifications, announcements, settings (theme, day/week view, my QR) |
| Student | Dashboard (today, next highlighted), **My Schedule** (day/week, statuses, Meet links, download), join (regular/irregular + My Requests), attendance, petitions, my QR |
| Mayor | Pending joins (confirm/reject only), QR scan when allowed, room requests |
| Faculty | Dashboard, timetable (on/off toggle, move, online), claim offerings, meeting-slot editor, reservations (check → book / queue / overwrite / request on overwrite, my queue, my overwrites + undo), attendance (room used, roll call, QR), class lists, petition claims |
| Batch Adviser | Dashboard, sections (code builder), offerings + reassign, students (+ set mayor) |
| Program Head | Dashboard (today's classes), approvals inbox, petitions (demand, best slots, open/confirm/schedule/close), reports + exports, announcements |
| Admin | Dashboard charts, terms, pre-electives, subjects, rooms + photos, users + roles, blocked dates + holiday sync, import/export, integrations, settings, API keys, audit log |
| Defense | `/demo/state`: what is in the session and in each cookie, with set → store → retrieve |

What to look for on every page: works for its role and is refused (403) for others; every API error message is shown;
phone and desktop layouts; light/dark theme; 15-minute time pickers; no teacher names on released classes for
students; Program Head has no overwrite controls.

---

## 6. How it is built

### 6.1 Stack
PHP 8.1+ (OOP, MVC, no framework, PSR-4 `App\`), MySQL 8 / MariaDB (InnoDB), Apache on XAMPP (or `php -S`),
HTML5/CSS3/ES6, Bootstrap 5, Chart.js. Outside services through REST with curl (no Google or Brevo SDK).
Tools: Composer (autoload only), Postman, Git/GitHub (four repos), MySQL Workbench / Graphviz for the ERD.

### 6.2 A request, from root to leaf
`public/index.php` → `app/bootstrap.php` (`.env`, session, errors) → `config/routes.php` (loads `app/Routes/web/*`
and `app/Routes/api/*`) → **middleware chain** (Decorator): Logger → Housekeeping (once a minute: complete past
bookings, expire queues/locks/tokens, retry calendar sync) → RateLimit → ApiKey → Auth → Role → Csrf → **controller**
→ **service** (business rules, transactions, patterns) → **model** (PDO prepared statements) → tables.
Every function is connected to an entry point (`docs/WIRING.md` maps each route to the services and tables it reaches).

### 6.3 Folders
| Folder | Holds |
|---|---|
| `app/Core` | Database (Singleton), Router, Request, Response, Session, Cookie, Csrf, Validator, View, Env |
| `app/Middleware` | the Decorator chain |
| `app/Controllers/Api/V1`, `app/Controllers/Web` | one controller per module; `PageController` serves the front-end pages |
| `app/Services` | business rules (Facades: ReservationService, PetitionService, EnrollmentService …) |
| `app/Patterns` | Command, Observer, State, Strategy |
| `app/Domain` | User + role objects (Factory Method) |
| `app/Adapters` | outside services: Contracts, Brevo, Google, Nager, Fake |
| `app/Auth` | Google sign-in adapter |
| `app/Models` | table access |
| `app/Views` | pages (front end) |
| `database/` | migrations 001–009, seeds, `space_db.sql`, `import.php`, `sync_holidays.php` |
| `docs/` | API contracts, Postman, ERD, WIRING, defense notes, planning |
| `tests/` | 7 suites + tools (call graph, coverage, mock outside services) |

### 6.4 Design patterns (instructor requirement: all three categories)
| Category | Pattern | Where | What it solves |
|---|---|---|---|
| Creational | **Singleton** | `app/Core/Database.php` | one PDO connection; `afterCommit` queue |
| Creational | **Factory Method** | `app/Domain/UserFactory.php` | builds a User with Student/Mayor/Faculty/… role objects |
| Creational | **Builder** | `ScheduleBuilder` + `ScheduleDirector` | assembles My Schedule step by step (slots → releases → changes → overwrites → holidays → time status) |
| Structural | **Adapter** | `app/Adapters/*`, `app/Auth/GoogleAuthAdapter` | outside services behind our own interfaces, each with a Fake |
| Structural | **Facade** | `ReservationService`, `PetitionService`, `EnrollmentService` | one call does validate → lock → check → save → notify → log |
| Structural | **Decorator** | `app/Middleware/*` + `Pipeline` | wraps controllers with logging, rate limit, auth, roles, CSRF |
| Behavioral | **State** | `app/Patterns/State/Reservation`, `State/Petition` | which actions each status allows |
| Behavioral | **Strategy** | `ReservationType/*`, `ConflictCheck/*`, `BestSlot/*` | rules per booking type; room/teacher/section checks; petition best slot |
| Behavioral | **Command** | `OverwriteCommand` | an overwrite is stored and undoable |
| Behavioral | **Observer** | `app/Patterns/Observer/*` | one event → bell, email, shared calendar |

Defense notes per member: `docs/DEFENSE_NOTES.md` (BE-1), `docs/DEFENSE_NOTES_BE2.md` (BE-2 + adapters/Observer).

---

## 7. Database (34 tables, MySQL InnoDB)

| Group | Tables |
|---|---|
| People | `users`, `roles`, `user_roles`, `student_profiles`, `remember_tokens` |
| Academic | `terms`, `pre_electives`, `sections`, `subjects`, `offerings`, `meeting_slots` |
| Membership | `join_requests`, `enrollments` |
| Rooms and booking | `rooms`, `room_photos`, `reservations`, `reservation_queue`, `overwrites`, `slot_locks`, `slot_releases`, `slot_changes`, `blocked_dates` |
| Attendance | `attendance_sessions`, `attendance_records` |
| Petitions | `petitions`, `petition_signatures`, `petition_availability` |
| Communication | `notifications`, `announcements` |
| System | `settings`, `audit_logs`, `api_keys`, `rate_limits`, `calendar_events`, `migrations` |

ERD: `docs/erd/erd_core.png` (main tables), `docs/erd/erd_full.svg` (all, 80 relationships). Full export for
phpMyAdmin / Workbench: `database/space_db.sql`. Rows are hidden, not deleted (`deleted_at`), so history stays.

---

## 8. The REST API

- `/api/v1`, JSON, 168 routes, full CRUD for every resource, plus actions (claim, confirm, release, queue,
  overwrite, approve, sign, open, scan …). Envelope `{ok, data, meta}` / `{ok:false, error:{code, message, fields}}`.
- Auth: the browser session (with CSRF header) or an API key (`X-API-Key`, scoped, no CSRF). `GET /config` is public.
- Documentation: `docs/API.md` (summary), `docs/api/contracts/*.md` (every endpoint with real example responses),
  `docs/api/SPACE.postman_collection.json` (169 requests).

---

## 9. Outside services

| Service | Used for | Fake (offline) |
|---|---|---|
| Google OAuth 2.0 | sign-in with the school account | dev login |
| Google Calendar | approved bookings + petition classes on **one shared calendar** (service account) | `storage/fake-calendar.json` |
| Google Sheets | import the schedule/rooms; export reports | `storage/fake-sheets/` |
| Brevo | email copy of notifications; test email | `storage/logs/mail.log` |
| Nager.Date | Philippine public holidays | built-in list of 9 |
| reCAPTCHA | bot check on sign-in | refuses only the token `fail` |

- Switched per service in `.env` (`*_DRIVER=fake|real`); keys only in `.env`, never in Git.
- **Outages never block SPACE:** email/calendar run after the save is committed and their errors are only logged
  (`storage/logs/integrations.log`); calendar changes are retried every minute and can be fully re-sent; holiday sync
  and Sheets answer 502 and change nothing. Tested against local copies of each service, including an outage.

---

## 10. Security as built
Google token + server-side domain check · role and scope checks on every page and endpoint · prepared statements
everywhere · output escaping · CSRF token on every state change · `session_regenerate_id` on login, idle timeout ·
server-side validation with field errors · rate limiting per user/key · audit log · hashed API keys and remember-me
tokens · reCAPTCHA · dev login impossible in production · `.env` ignored by Git · QR holds a random token, never ids ·
uploads checked by type and size · delete = hide.

## 11. Sessions and cookies (instructor requirement)
- **Session:** logged-in user, active role, profile-form step, flash messages, CSRF token, last activity.
- **Cookies:** remember-me token, theme, preferred day/week view, last-viewed rooms (`HttpOnly`, `SameSite=Lax`).
- The `/demo/state` page shows each one being set, stored and read back (`docs/DEFENSE_NOTES.md` §4–5).

---

## 12. Running and testing

**Run:** copy `.env.example` → `.env` (all drivers fake, `AUTH_DRIVER=dev`), make database `space`,
`php database/migrate.php --fresh --seed`, open `/login` → log in as a seeded user
(`admin`, `programhead`, `adviser1`, `faculty1`, `faculty2`, `mayor1`, `student1` regular, `student2` irregular,
`student3` 3rd year). Command-line helpers: `php database/import.php schedule <file.csv | --sheets>`,
`php database/sync_holidays.php 2027`.

**Tests** (reseed before each): `tests/api_smoke_test.php`, `be2_scheduling_test.php`, `be2_wiring_test.php`,
`web_pages_test.php`, `integrations_test.php`, `state_machine_test.php`, `real_drivers_test.php` — 641 checks, all passing.
Plus a 7,680-call sweep of every route × role × bad input (0 server errors, 0 PHP warnings), the call-graph check
(0 unreachable functions) and code coverage (99% of functions ran). Details: `docs/WIRING.md`, `tests/tools/README.md`.

**Minimum demo path** (must work end to end): sign in → profile → student joins a section → mayor/teacher/adviser
confirms → My Schedule shows the classes (with "There's no class in this hour") → teacher books a room → another
teacher queues / overwrites (chain visible) → teacher takes attendance → admin dashboard.

---

## 13. Final check list (after the front end)
- [ ] Every page in section 5 exists, with a screenshot in `docs/screenshots/` (instructor: every page)
- [ ] Minimum demo path works on a fresh seed, on a phone and a laptop
- [ ] Real Google sign-in with a school account; another domain is refused
- [ ] Real drivers on for the demo: Brevo (verified sender), shared Google Calendar, Sheets, Nager.Date, reCAPTCHA
- [ ] Approval switch on and off both behave as described (4.7)
- [ ] Overwrite chain + undo by Scheduled/Reserved; Program Head sees no overwrite controls
- [ ] Released class: students see "There's no class in this hour", no teacher name
- [ ] QR: draw, reset, teacher scan, mayor scan only in TEACHER_MAYOR mode
- [ ] Reports show today's classes, teaching load with student counts, charts
- [ ] `/demo/state` demonstrates session and cookies
- [ ] Documentation: name, purpose/objectives, description/users, tech, MySQL, APIs, ERD, screenshots, AI usage disclosure
- [ ] Postman collection runs; ERD final (Dec 15); release tag `v1.0.0` (Dec 21)

## 14. Known limits and open items
- The last step of real Google sign-in (fetching the profile after Google accepts the code) can only be tested with
  real Google keys; everything before it is tested. Real Brevo/Calendar/Sheets/Nager/reCAPTCHA were tested against
  local stand-ins of those services, not the real ones, until the keys are set.
- Google sign-in on phones needs an https address (tunnel or hosting); LAN IPs are not allowed by Google.
  Demo hosting is still to be decided.
- Member names per slot are still to be filled in; milestone tag names follow CLAUDE.md §15.
- Should-have extras (iCal feed, door QR per room, "Now Showing" page, PWA, exam-week mode) are not built.

## 15. Decisions made while building (Dec 3–6, 2026)
1. Instructor's must-haves added: daily class status (past gray, next highlighted), online classes with a Meet link,
   dashboards of who teaches each day/month, teaching load with student counts, charts.
2. 15-minute time grid, 07:00–22:00.
3. Meeting slots: claiming teacher, section adviser, Program Head, admin may edit; weekly conflict check.
4. Class on/off toggle per date or weekly; back on while the room is taken → queue as schedule owner (`WAITING_ROOM`).
5. Program Head and admin may see who released a class; students and other teachers never.
6. Queue: automatic promotion of the first person, no acceptance window.
7. Overwrite words: Reserved · / Scheduled ·; requests on an overwrite grow the chain; **only Scheduled or Reserved
   can undo; the Program Head is out of overwrites and is not notified.**
8. Attendance: room used required (+ "Others…"); a different room → MOVED for that date; someone else's room →
   automatic overwrite.
9. Account QR moved into v1.0.0; teacher scans, mayor only in TEACHER_MAYOR mode; the QR is drawn in the browser.
10. Approval switch (admin only): off = everything approved at once; on = listed types wait (students always wait).
11. Holidays added later keep existing bookings; suspensions cancel them.
12. Delete = hide everywhere.
13. Outside services: no SDKs; fakes for all; email/calendar never block a save; calendar retries every minute.
14. FE-2 and BE-2 swapped people (Dec 5).
15. Front-end pages are view files served by `PageController` (no route edits for the front end).
