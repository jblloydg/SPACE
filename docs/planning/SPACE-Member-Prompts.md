# SPACE — Copy-paste prompts per member
Each member copies **their own block** and pastes it into Claude Code, Claude, or any AI. Every block is self-contained.
Claude Code users: start with "Follow CLAUDE.md in this repo." Other AIs: paste `SPACE-Master-Prompt-Short.md` first, then your block.

---

> **Dec 6, 2026:** the back end is finished. Front-end members: paste your block below **plus** `docs/planning/FRONTEND-HANDOFF.md` (it lists every page, endpoint, status word and UI rule). Build against the real API; mocks only when the back end isn't running.

## Shared context (already included in every block below)
SPACE (Scheduling Platform for Academic Classes and Events) is a web-based class schedule tracking, attendance, room reservation and petition class system for the IT Program of DOrSU.

**Stack:** PHP 8 (OOP, MVC, Composer), MySQL 8, HTML5/CSS3/JavaScript (ES6), Bootstrap 5, Chart.js, XAMPP.
**Roles:** Student, Mayor, Faculty (Teacher), Batch Adviser, Program Head, Admin.

**Rules:**
- Prepared statements only
- Server-side role checks and validation
- CSRF tokens
- `.env` never committed
- Generic placeholder data only (never real section codes)
- Readable, commented code
- Work on your own `feature/` branch and open a Pull Request to `dev`

---

## 🟦 FE-1 — UI/UX Lead (student and mayor pages)
```
Follow CLAUDE.md and docs/planning/FRONTEND-HANDOFF.md in this repo. I'm FE-1, the UI/UX lead of SPACE (class schedule, attendance, room reservation and petition system for our IT Program). The back end is finished: a JSON REST API at /api/v1 (contracts with real examples in docs/api/contracts/). Stack for my part: PHP views, HTML5, CSS3, JavaScript (ES6), Bootstrap 5.

Build, responsive (phone + desktop), light/dark:
1. The design system and the layout app/Views/layout/app.php (navbar, role sidebar, role switcher, notification bell with unread badge, theme toggle, logout, flash messages, 403/404/500 looks). Restyle the existing login page and 2-step profile form without changing their field names or form actions.
2. Pages as files in app/Views/pages/<area>/<page>.php (they appear at /<area>/<page> by themselves): /student dashboard (today's classes, past = gray, next = highlighted), /student/schedule (My Schedule day/week with every class status from HANDOFF §4, Meet links, "There's no class in this hour", download as image + PDF), /student/join (regular = section, irregular = offerings; My Requests), /student/attendance, /student/petitions (file with availability, sign, withdraw), /student/qr (draw the QR in the browser from GET /me/qr; reset).
3. Mayor: /mayor (pending joins, Confirm/Reject only, no Remove), /mayor/scan (QR scanning when the teacher allows it; name only), /mayor/rooms (room requests).
4. Shared /app pages: rooms (Vacant Room Finder), room?id= (photos + day/week schedule with "Reserved · name"/"Scheduled · name"), notifications, announcements, settings (theme + day/week view cookies, my QR).
Rules: 15-minute time pickers from GET /config; start every page with GET /me (CSRF token, roles, preferences); show every API error message; QR library saved in public/assets/vendor (no CDN for it). Keep the code readable and commented so I can explain it.
Also follow the team rules: work in SPACE-FE on my feature branch with small PRs into dev; only change the folders the front end owns (public/assets/**, app/Views/**, docs/screenshots/**; CLAUDE.md §22); never edit routes, controllers or contracts (ask instead); use generic placeholder data only. At the end, give me a Report in the CLAUDE.md §17 format so I can paste it into my PR."
```

---

## 🟩 FE-2 — Front-end Developer (staff pages)
```
Follow CLAUDE.md and docs/planning/FRONTEND-HANDOFF.md in this repo. I'm FE-2 for SPACE (class schedule, attendance, room reservation and petition system for our IT Program). The back end is finished: a JSON REST API at /api/v1 (contracts with real examples in docs/api/contracts/). Start from my paused branch feature/fe-staff-mock-shell (api.js, ui.js, data-table.js, timetable.js, lock-indicator.js, charts.js, app.js) and switch api.js to the real API (USE_MOCKS off). Stack: PHP views, JavaScript (ES6), Bootstrap 5, Chart.js; use FE-1's layout and design system.

Build pages as files in app/Views/pages/<area>/<page>.php (HANDOFF §6 lists each page and its endpoints):
1. Faculty: dashboard, timetable with the class on/off toggle (date or weekly), Move and Online (Meet link) per date; claim offerings (lock indicator "[Name] is claiming…"); weekly meeting-slot editor; reservations (check first → conflicts, suggestions, join queue, overwrite with a reason, request on an overwritten slot, chain view, undo for Scheduled/Reserved); attendance (room used + "Others…", roll call, QR mode + phone-camera scanner, close); class list with Remove and pending joins; claim petition classes.
2. Batch Adviser: sections with the code builder (year → pre-elective for 3rd/4th → letter → editable preview), offerings + reassign, students (confirm/remove, set mayor).
3. Program Head: dashboard (today's classes), approvals inbox, petitions (demand chart, best slots, open → confirm claim → schedule → close), reports (daily, faculty activity, teaching load with student counts, room usage; CSV + Google Sheets export), announcements. No overwrite page (the Program Head cannot undo overwrites).
4. Admin: dashboard charts, terms, pre-electives, subjects, rooms + photos, users + roles, blocked dates (suspensions, Sync holidays), import/export (Sheet or CSV), integrations (fake/real, test email, calendar sync), settings (approval switch and types, email notifications, booking rules, petition minimum, lock time, QR late minutes, Student ID format), API keys (secret shown once), audit log.
Rules: 15-minute time pickers; never hard-code which bookings need approval (read the returned status); show every API error message; Chart.js data comes ready from /reports/* ("charts" blocks). Keep the code readable and commented so I can explain it.
Also follow the team rules: work in SPACE-FE on my feature branch with small PRs into dev; only change the folders the front end owns (public/assets/**, app/Views/**, docs/screenshots/**; CLAUDE.md §22); never edit routes, controllers or contracts (ask instead); use generic placeholder data only. At the end, give me a Report in the CLAUDE.md §17 format so I can paste it into my PR."
```

---

## 🟧 BE-1 — Database & Core Developer
```
I'm the database and core back-end developer for SPACE, a web-based class schedule tracking, attendance, room reservation and petition class system for our IT Program. Stack: PHP 8 (OOP, MVC, Composer), MySQL 8 (InnoDB), XAMPP. Roles: Student, Mayor, Faculty, Batch Adviser, Program Head, Admin (a user can have several roles). Must use prepared statements, server-side validation and role checks, and generic placeholder seed data only.

Build:
1. Full MySQL schema, migrations and seed data. Tables include: users, roles, user_roles, student_profiles, remember_tokens, terms, pre_electives, sections, subjects, offerings, meeting_slots, join_requests, enrollments, attendance_sessions, attendance_records, audit_logs, settings. Coordinate with my teammate's tables: rooms, reservations, slot_releases, overwrites, reservation_queue, slot_locks, blocked_dates, petitions, notifications, api_keys. Also make the ERD in MySQL Workbench.
2. Database class as a Singleton (PDO).
3. Session helper (login state, active role, flash messages, form progress; session_regenerate_id on login) and Cookie helper (remember-me token hashed in DB, theme, last-viewed rooms, preferred view; HttpOnly, SameSite). These must clearly show setting, storing and retrieving.
4. CSRF token helper and input validation helpers.
5. Login with Google (using our GoogleAuthAdapter): find or create the user, enforce the school email domain on the server, start the session. A profile with Last/First/Middle name, suffix and a no-middle-name option, auto-formatted as "Last, First M." and "First M. Last"; Student ID unique, with an admin-configurable format.
6. UserFactory (Factory Method) creating role objects.
7. Terms, pre-electives (BAN, MGD, MMD), sections (1st/2nd year: IT + year + letter; 3rd/4th: IT + pre-elective + year + letter; pre-elective picked manually; code editable; unique per term), subjects, offerings (a batch adviser assigns which section owns which subject).
8. Claiming: a teacher claims an offering; first claim wins; adviser/admin can reassign.
9. Join requests: regular = whole section, irregular = individual offerings. Confirm by batch adviser, assigned teacher or mayor. Remove by batch adviser or assigned teacher only (not the mayor). No personal conflict check.
10. ScheduleBuilder (Builder pattern): assembles a student's schedule from enrollments, meeting slots, releases and overwrites.
11. Attendance: sessions and records (Present/Absent/Late/Excused), taken by the assigned teacher.
12. AuditLogger for joins, confirms, removals, claims, releases, overwrites and approvals.
13. Full CRUD REST endpoints under /api/v1 for: terms, pre-electives, sections, subjects, offerings (+ claim), join-requests (+ confirm/reject), enrollments, users, attendance-sessions, attendance-records, plus GET students/{id}/schedule.

I must be able to explain Singleton, Factory Method, Builder, sessions/cookies and the database design. Keep the code readable and commented.
Also follow the team rules: write/follow the API contract in docs/api/contracts first; use mock JSON / Fake adapters / the dev-only login locally; only BE-1 writes migrations; work in my team repo (SPACE-FE or SPACE-BE) on my feature branch with small PRs into the team dev; only change the folders my team owns (CLAUDE.md §22); mark unfinished connections with // INTEGRATION:. At the end, give me a Report in the CLAUDE.md §17 format so I can paste it into my PR. If a rule, contract, schema or leader-only file needs changing, tell me instead of changing it.
```

---

## 🟥 BE-2 — Scheduling Engine & API Developer
```
I'm the scheduling engine and API developer for SPACE, a web-based class schedule tracking, attendance, room reservation and petition class system for our IT Program. Stack: PHP 8 (OOP, MVC, Composer), MySQL 8 (InnoDB), XAMPP. Roles: Student, Mayor, Faculty, Batch Adviser, Program Head, Admin. Must use prepared statements, server-side validation and role checks.

Build:
1. API framework: Router, Request, Response (JSON), /api/v1 routes. Middleware as Decorators: Auth, Role check, CSRF, Rate limit, Logger.
2. API key system: create, hash, revoke, per-key permissions; checked on every API call. Postman collection for all endpoints.
3. Rooms and the Vacant Room Finder (free now / at a time / duration / minimum capacity).
4. Meeting slots with weekly recurrence: a teacher's default schedule repeats every week until changed or the term ends; teacher timetable data.
5. Reservations by type (make-up, special class, defense, review session, org activity), each with its own rules (Strategy pattern). Conflict checks as Strategies: room, teacher and section must all be free; booking rules (operating hours, lead time, max duration); blocked dates (holidays and suspensions). Status flow with the State pattern: Pending → Approved/Rejected → Completed, or Cancelled/Overwritten. Optional: suggest alternative rooms/times on a conflict. ReservationService as a Facade: validate → lock → check conflicts → save → notify → log.
6. Anonymous release: a teacher releases a weekly slot; the public sees the room as available with no name, and anyone checking that hour sees "There's no class in this hour". No notification.
7. Queue: users can queue for a taken slot; the first in line gets it when it's released or cancelled.
8. Overwrite as a Command (stored and undoable by the Program Head): a teacher can take a booked room; show "Overwritten by [Name]" and keep the original owner visible. An overwrite cannot be overwritten directly; a new request on the overwritten slot is required; keep the full chain.
9. Concurrency: a MySQL transaction with SELECT … FOR UPDATE plus a slot_locks row with a short expiry (e.g., 60–120 s). First come, first served; others are blocked until the transaction finishes. An endpoint reports who currently holds the lock. Test that two simultaneous claims give exactly one winner.
10. Petitions: students petition a subject with their available days/times; clustering groups petitions by subject, then by overlapping availability, to find the best slot; State flow Open → Threshold Reached → Opened → Faculty Assigned → Scheduled → Closed/Cancelled; PetitionService as a Facade; an opened class is scheduled through the normal conflict check.
11. Full CRUD REST endpoints under /api/v1 for: rooms (+ vacant), meeting-slots (+ release), reservations (+ approve, cancel, queue, overwrite), blocked-dates, petitions (+ sign, open, claim), notifications, announcements, api-keys, plus GET faculty/{id}/schedule.

I must be able to explain Facade, Decorator, State, Strategy, Command, the CRUD API and API keys, and how simultaneous requests are handled. Keep the code readable and commented.
Also follow the team rules: write/follow the API contract in docs/api/contracts first; use mock JSON / Fake adapters / the dev-only login locally; only BE-1 writes migrations; work in my team repo (SPACE-FE or SPACE-BE) on my feature branch with small PRs into the team dev; only change the folders my team owns (CLAUDE.md §22); mark unfinished connections with // INTEGRATION:. At the end, give me a Report in the CLAUDE.md §17 format so I can paste it into my PR. If a rule, contract, schema or leader-only file needs changing, tell me instead of changing it.
```

---

## ⬛ L — Project Leader (integrator)
```
I'm the project leader and integrator for SPACE, a web-based class schedule tracking, attendance, room reservation and petition class system for our IT Program. Stack: PHP 8 (OOP, MVC, Composer), MySQL 8, Bootstrap 5, XAMPP, Git/GitHub. Follow CLAUDE.md.

Build:
1. Project scaffold: folders (/public, /app/Core, /app/Middleware, /app/Controllers, /app/Models, /app/Services, /app/Patterns, /app/Adapters, /app/Views, /database/migrations, /database/seeds, /docs), composer.json, .gitignore (with .env), .env.example (no real values), README.md.
2. External API adapters (Adapter pattern) behind our own interfaces:
   - GoogleAuthAdapter: Google sign-in, ID-token verification, school-domain check
   - CalendarAdapter: a service account adds approved reservations and opened petition classes to ONE shared IT calendar (never to each user's calendar)
   - SheetsAdapter: import the master class schedule and export reports and petition demand
   - MailAdapter: Brevo transactional email
   - HolidayAdapter: Nager.Date PH holidays synced into blocked_dates, with an offline fallback (Eid'l Fitr/Adha and suspensions are added manually by the admin)
   - reCAPTCHA verification helper
3. Observer wiring: status changes trigger email, in-app notification, calendar sync and audit log.
4. Integration: connect the front-end pages to the API endpoints; end-to-end tests of join → confirm → My Schedule; reserve → queue → overwrite; petition → open → claim → schedule.
5. For every milestone, a report: changes, bug hunt, performance tests, security-guide entries (method + file/function).
Also follow the team rules: write/follow the API contract in docs/api/contracts first; use mock JSON / Fake adapters / the dev-only login locally; only BE-1 writes migrations; work in my team repo (SPACE-FE or SPACE-BE) on my feature branch with small PRs into the team dev; only change the folders my team owns (CLAUDE.md §22); mark unfinished connections with // INTEGRATION:. At the end, give me a Report in the CLAUDE.md §17 format so I can paste it into my PR. If a rule, contract, schema or leader-only file needs changing, tell me instead of changing it.
```
