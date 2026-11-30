# SPACE — Copy-paste prompts per member
Each member copies **their own block** and pastes it into Claude Code, Claude, or any AI. Every block is self-contained.
Claude Code users: start with "Follow CLAUDE.md in this repo." Other AIs: paste `SPACE-Master-Prompt-Short.md` first, then your block.

---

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

## 🟦 FE-1 — UI/UX Lead (student pages)
```
I'm the UI/UX lead (front end) for SPACE, a web-based class schedule tracking, attendance, room reservation and petition class system for our IT Program. Stack: PHP 8 MVC views, HTML5, CSS3, JavaScript (ES6), Bootstrap 5. The back end exposes a JSON REST API at /api/v1 (built by teammates). Roles: Student, Mayor, Faculty, Batch Adviser, Program Head, Admin.

Build these, responsive (percentage/relative sizes, phone + desktop):
1. A design system: colors, fonts, buttons, cards, forms, tables, status badges; Bootstrap base layout (navbar, sidebar, footer, alerts, modals, empty states, 403/404/500 pages); light/dark theme toggle (the theme is saved in a cookie by the back end).
2. Google sign-in page.
3. First-login profile form: Last Name, First Name, Middle Name (+ "No middle name" checkbox), optional suffix, Student ID.
4. My Schedule: day and week views; status badges ("Overwritten", "Moved", "There's no class in this hour"); highlight changed classes.
5. Download My Schedule as an image (phone wallpaper size) and as a PDF.
6. Join requests: regular student joins a whole section; irregular student picks individual subjects from different sections; a "My Requests" status list.
7. Vacant Room Finder (free now / at a chosen time and duration / minimum capacity) and a room detail page with today's and this week's schedule.
8. Petitions: browse, sign, choose the days and times I can attend.
9. My Attendance per subject; notifications page and bell; announcements; settings (theme, preferred day/week view).
10. Mayor view: pending join requests for my section with Confirm only (mayors cannot remove students).

Use placeholder data until the API is ready, and call the API with fetch() through a shared api.js. Keep the code readable and commented so I can explain it.
Also follow the team rules: write/follow the API contract in docs/api/contracts first; use mock JSON / Fake adapters / the dev-only login locally; only BE-1 writes migrations; work in my team repo (SPACE-FE or SPACE-BE) on my feature branch with small PRs into the team dev; only change the folders my team owns (CLAUDE.md §22); mark unfinished connections with // INTEGRATION:. At the end, give me a Report in the CLAUDE.md §17 format so I can paste it into my PR. If a rule, contract, schema or leader-only file needs changing, tell me instead of changing it.
```

---

## 🟩 FE-2 — Front-end Developer (staff pages)
```
I'm a front-end developer for SPACE, a web-based class schedule tracking, attendance, room reservation and petition class system for our IT Program. Stack: PHP 8 MVC views, HTML5, CSS3, JavaScript (ES6), Bootstrap 5, Chart.js. The back end exposes a JSON REST API at /api/v1. Roles: Student, Mayor, Faculty, Batch Adviser, Program Head, Admin. Follow the team's design system (made by our UI/UX lead).

Build these, responsive:
1. api.js: one fetch() wrapper for all API calls (JSON, error handling, CSRF header); reusable components: searchable tables, confirmation modals, toasts, a weekly timetable grid.
2. Faculty: dashboard and My Timetable; claim unclaimed subject offerings ("Claimed by [Teacher]" when taken); meeting slot editor (Lecture/Lab, room, day, time, repeating weekly); release this week's slot (anonymous); enrolled students list with Remove; pending join requests with Confirm.
3. Reservations: create by type (make-up, special class, defense, review session, org activity); show conflicts and suggested alternatives; join the queue for a taken slot; overwrite a booking. While someone is claiming or overwriting, show "[Name] is claiming this room…" by polling the lock-status endpoint. Show the overwrite chain (original owner → overwritten by …).
4. Attendance roll call: open a session and mark Present / Absent / Late / Excused.
5. Batch Adviser: section manager with a code builder (year level → pre-elective dropdown only for 3rd/4th year: BAN, MGD, MMD → letter → editable generated code; 1st/2nd year = IT + year + letter; 3rd/4th = IT + pre-elective + year + letter); assign subjects to sections; reassign a claimed subject; confirm or remove students.
6. Program Head: approvals queue; petition demand dashboard (count per subject, best time slot); open a petition class and confirm a teacher's claim; overwrite disputes (view chain, undo); reports with anonymous statistics only.
7. Admin: terms, pre-electives, rooms (with photos), subjects, users and role assignment, blocked dates and class suspensions, Google Sheets import/export screen, settings (booking rules, petition minimum, lock timeout), API key management, and dashboard charts (room usage, peak hours, reservations per type, petition demand).

Use placeholder data until the endpoints exist. Keep the code readable and commented so I can explain it.
Also follow the team rules: write/follow the API contract in docs/api/contracts first; use mock JSON / Fake adapters / the dev-only login locally; only BE-1 writes migrations; work in my team repo (SPACE-FE or SPACE-BE) on my feature branch with small PRs into the team dev; only change the folders my team owns (CLAUDE.md §22); mark unfinished connections with // INTEGRATION:. At the end, give me a Report in the CLAUDE.md §17 format so I can paste it into my PR. If a rule, contract, schema or leader-only file needs changing, tell me instead of changing it.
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
