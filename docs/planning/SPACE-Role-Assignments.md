# SPACE — Role Assignments (v1.0.0)
**SPACE: Scheduling Platform for Academic Classes and Events**
Team of 5: Project Leader (solo) · Front-end pair (FE-1, FE-2) · Back-end pair (BE-1, BE-2)

> **Anti-bottleneck rules (CLAUDE.md §20) apply to everyone:** contract first, mock data, Fake adapters, dev-only login, one owner per shared thing, seed data early, small PRs with peer review.
> Due dates are flexible. What matters is the **build order** (section 7), because some work depends on other work being done first.
> **Status Dec 6, 2026:** the back end (BE-1, BE-2 and L's adapters + Observer) is **finished and merged**. FE-2 and BE-2 swapped people on Dec 5. The front-end pair now builds every page from **`docs/planning/FRONTEND-HANDOFF.md`** (pages, endpoints, statuses, UI rules) against the real API. Lines marked *(Dec 5–6)* below replace older wording.
> Names: **L** = ______ · **FE-1** = ______ · **FE-2** = ______ · **BE-1** = ______ · **BE-2** = ______

---

## 1. L — Project Leader (all-rounder + integrator)

**Mission:** keep all 5 people building the same system, connect the front end to the back end, own every outside service, and deliver the proposal, documentation and defense.

### Responsibilities
**Project management**
- Final say on scope, priorities and the feature list (with the group's input)
- Writes the Claude Code **Briefs** with Claude chat and reviews every Claude Code **Report**
- Tracks progress and unblocks members; decides what gets cut if time runs short

**Repositories and releases**
- Creates the **shared group repo** (4 collaborators) and the **private repo** (real `.env`, `accounts.md`, `PRIVATE-NOTES.md`, `SYSTEM-AND-SECURITY-GUIDE.md`)
- Branches `main` / `release` / `stable` / `dev` on both repos; members work on `feature/<fe|be|lead>-<name>`
- Integrates team handovers (`SPACE-BE` main, then `SPACE-FE` main) into `SPACE` at least once a day during the build, runs the minimum demo path, then announces so teams merge `upstream/dev` (feature → dev → release → main/stable); changes flow **shared → private only**
- Tags milestones (`v1.0.0-alpha.1` … `v1.0.0`) and writes each milestone report: changes, bug hunt, performance tests

**Setup**
- Project scaffold (Brief 00): folder structure, Composer, router core, JSON envelope, **adapter interfaces + Fake adapters**, **dev-only login**, PR template, contracts template (see CLAUDE.md §21)
- Google Cloud project: OAuth client, **service account**, Calendar API, Sheets API, the shared "IT Reservations" calendar
- Brevo account with a **verified sender**; reCAPTCHA keys

**External API adapters** (`/app/Adapters`)
- `GoogleAuthAdapter`: sign-in, ID-token verification, school-domain check (shared with BE-1's login flow)
- `CalendarAdapter`: approved reservations and opened petition classes → the shared calendar
- `SheetsAdapter`: import the master class schedule; export reports and petition demand
- `MailAdapter` (Brevo): all emails
- `HolidayAdapter` (Nager.Date): sync PH holidays into `blocked_dates`, with an offline fallback
- reCAPTCHA verification helper
- **Observer wiring:** status changes → email, in-app notification, calendar sync, audit log

**Integration and quality**
- Connects the front-end pages to the back-end endpoints and fixes mismatches
- End-to-end testing of full flows (join → confirm → My Schedule; reserve → queue → overwrite; petition → open → claim → schedule)
- Keeps `SYSTEM-AND-SECURITY-GUIDE.md` updated (method + file/function for each security feature)
- Decides demo hosting (LAN IP / tunnel / free PHP hosting)

**Proposal, documentation and defense**
- Proposal slides 1–5: name and members, purpose and objectives, description and users, tech stack, APIs and purposes
- Compiles the final documentation (PDF/DOCX), including the **AI Usage Disclosure**
- Leads the rehearsal and the defense

### Deliverables
Scaffold · both repos · all adapters · integrated system · milestone reports · security guide · proposal slides · final documentation · `v1.0.0` release

### Must be able to explain at the defense
**Adapter** (every external API) · **Observer** (notifications) · overall architecture · API integration and authentication

---

## 2. FE-1 — UI/UX Lead (student-facing pages)

**Mission:** own the look and feel of SPACE and build every page a student or mayor uses.

### Responsibilities
**Design**
- Owner of the base layout, design system and theme (others use the components)
- Figma style guide: colors, fonts, spacing, buttons, cards, forms, tables, badges for statuses
- Figma prototype of all **student** screens (shared with FE-2 for the rest)
- Responsive layouts using **percentage-based / relative sizes** (phone and desktop)
- Bootstrap 5 base layout: navbar, sidebar, footer, alerts, modals, empty states, error pages (403, 404, 500)
- Light/dark **theme toggle** (stored in a cookie by the back end)

**Student pages**
- Google sign-in page
- **First-login profile form**: Last, First, Middle name, suffix, "No middle name", Student ID
- **My Schedule**: day and week views; badges for every class status (Scheduled, Moved, Online + Meet link, "There's no class in this hour", Waiting for the room, Overwritten, Holiday, Suspended); past classes gray, next class highlighted *(Dec 5–6)*; change highlights
- **Download My Schedule** as an image (phone wallpaper size) and as a PDF
- **Join requests**: regular (whole section) and irregular (pick subjects from several sections); "My Requests" status list
- **Vacant Room Finder**: free now / chosen time and duration / minimum capacity
- Room detail page: today's and this week's schedule
- **Petitions**: browse petitions, sign one, pick available days and times
- My Attendance (per subject)
- **My QR** (account QR drawn in the browser from `GET /me/qr`; reset button) *(Dec 5–6)*
- Notifications page and bell, announcements
- Settings: theme, preferred timetable view (day/week)

**Mayor additions**
- Pending join requests for their section (**confirm only, no remove**)
- **QR scan screen** for sessions where the teacher allowed the mayor (shows only the scanned name, never the list) *(Dec 5–6)*
- Room requests for review sessions / org activities

### Deliverables
Figma style guide and student prototype · all student and mayor pages · schedule download · screenshots of every student page

### Must be able to explain at the defense
The UI flow; how pages call the API; where sessions and cookies appear (login state, remember me, theme, last-viewed rooms, timetable view)

---

## 3. FE-2 — Front-end Developer (faculty, adviser, Program Head and admin pages)

**Mission:** build every staff-facing page and the shared JavaScript that talks to the API.

### Responsibilities
**Shared front-end code**
- `api.js`: one `fetch()` wrapper for all API calls (JSON envelope, error handling, CSRF header) with a `USE_MOCKS` switch; owner of the `public/assets/mock/` structure
- Reusable components: data tables with search/filter, confirmation modals, toasts, calendar/timetable grid
- **Live "who is claiming" indicator**: polls the lock status during claim/overwrite and shows "[Name] is claiming this room…"
- Chart.js setup for all charts

**Faculty (Teacher) pages**
- Dashboard and **My Timetable**
- **Claim subjects**: list of unclaimed offerings; "Claimed by [Teacher]" state
- **Meeting slots editor**: lecture/lab, room, day, time (weekly default)
- **Class on/off toggle** per date or weekly (anonymous), **Move** and **Online** (Meet link) for one date *(Dec 5–6)*
- **Reservations**: create (by type), view conflicts and suggestions, **join the queue**, **overwrite** (shows the chain: original → overwritten by …)
- **Attendance**: open a session with the **room used** (+ "Others…"), roll call Present / Absent / Late / Excused, QR mode + phone-camera scanner *(Dec 5–6)*
- Enrolled students list with **Remove**; pending join requests with **Confirm**

**Batch Adviser pages**
- **Section manager** with the code builder: year → pre-elective dropdown (3rd/4th year) → letter → editable generated code
- **Assign subjects to sections**; reassign a claimed subject
- Confirm or remove students

**Program Head pages**
- Approvals queue
- Petitions: demand dashboard (count per subject, best time slot), **open a class**, confirm a teacher's claim
- ~~Overwrite disputes~~ — removed *(Dec 5: the Program Head cannot undo or change overwrites)*
- Reports: daily class status (who teaches today, online, no class), faculty activity per month, **teaching load with student counts**, room usage; CSV / Google Sheets export *(Dec 5–6)*
- Announcements

**Admin pages**
- Terms, pre-electives (BAN, MGD, MMD…), rooms (with photos), subjects
- Users and role assignment (Student, Mayor, Faculty, Batch Adviser, Program Head, Admin)
- **Blocked dates and class suspensions**
- **Import/export** screen (Google Sheet or CSV file) and **Integrations** page (fake/real services, calendar sync, test email) *(Dec 6)*
- Settings (booking rules, **approval switch** + approval types, email notifications, petition minimum, lock timeout, QR late minutes, Student ID format) and **API keys** management; audit log
- Admin dashboard charts: room usage, peak hours, reservations per type, petition demand

### Deliverables
Figma screens for staff roles · all staff pages · `api.js` and shared components · charts · screenshots of every staff page

### Must be able to explain at the defense
How the front end calls the REST API; the claim/overwrite screens and the lock indicator; the charts

---

## 4. BE-1 — Database & Core Developer

**Mission:** own the database and the "who belongs where" side of SPACE: accounts, sections, subjects, enrollment and attendance.

### Responsibilities
**Database**
- **Sole owner of migrations**: full MySQL schema (InnoDB), numbered append-only migrations; teammates request schema changes from you
- **Seed data in your first PR** (generic placeholders only, never real section codes): one term, sections across year levels incl. pre-elective sections, subjects, offerings with meeting slots, rooms, one user per role, a regular and an irregular student; plus a reset script
- **ERD** in MySQL Workbench: draft for the proposal, final by the database deadline
- Indexes and foreign keys; unique rules (section code per term, student ID, one active booking per slot with BE-2)

**Core**
- `Database` class (**Singleton**, PDO, prepared statements only)
- `Session` helper: login state, active role, flash messages, form progress; `session_regenerate_id(true)` on login
- `Cookie` helper: **remember-me** token (hashed in `remember_tokens`), theme, last-viewed rooms, preferred view; flags HttpOnly and SameSite
- `Csrf` token generation and checking
- Server-side **input validation** helpers

**Accounts**
- Login flow with L's `GoogleAuthAdapter`: create/find the user, enforce the school domain, start the session
- Profile: name fields with **auto-formatting** ("Last, First M." and "First M. Last"), suffix, no-middle-name, **unique Student ID** with an admin-set format check
- Roles and `user_roles` (a user can have several roles); **UserFactory** (Factory Method) builds the right role object

**Sections and enrollment**
- Terms, pre-electives, sections (code builder rules), subjects, offerings
- **Claiming:** first claim wins; adviser/admin can reassign
- **Join requests:** regular (whole section) or irregular (per offering); confirm by batch adviser, assigned teacher or mayor
- **Enrollments:** remove by batch adviser or assigned teacher only (**not** the mayor)
- **ScheduleBuilder** (Builder): assembles a student's My Schedule from enrollments, meeting slots, releases and overwrites (uses BE-2's slot data)

**Attendance**
- Attendance sessions and records; only the assigned teacher takes attendance (default)

**Audit log**
- `AuditLogger`: records joins, confirms, removals, claims, releases, overwrites, approvals

**REST endpoints** (full CRUD): `terms`, `pre-electives`, `sections`, `subjects`, `offerings` (+ claim), `join-requests` (+ confirm/reject), `enrollments`, `users`, `attendance-sessions`, `attendance-records`, `students/{id}/schedule`

### Deliverables
Schema, migrations, seeds · ERD · core classes · login and profile · sections/offerings/claims/joins/enrollments · My Schedule data · attendance · audit log · DBMS and ERD sections of the documentation

### Must be able to explain at the defense
**Singleton** · **Factory Method** · **Builder** · sessions and cookies (set, store, retrieve) · the database design

---

## 5. BE-2 — Scheduling Engine & API Developer

**Mission:** own everything about time and rooms, plus the API framework and petitions.

### Responsibilities
**API framework**
- `Router`, `Request`, `Response` (JSON envelope); `/api/v1/` routing; one routes file per module
- Does **not** write migrations: sends schema needs to BE-1
- **Middleware as Decorators:** Auth, Role check, CSRF (using BE-1's token), Rate limit, Logger
- **API key system:** create, hash, revoke; per-key permissions; key checked on every API call
- **Postman collection** for every endpoint; API documentation section

**Rooms and timetables**
- Rooms; **Vacant Room Finder** query (free now / at a time / duration / capacity)
- **Meeting slots** and **weekly recurrence** (default schedule repeats until changed or term ends); teacher timetable data

**Reservations**
- Reservation types (make-up, special class, defense, review session, org activity), each with its own rules (**Strategy**)
- **Conflict checks** (Strategy): room, teacher and section must all be free; booking rules (hours, lead time, max duration); blocked dates
- Status flow (**State**): Pending → Approved / Rejected → Completed, or Cancelled / Overwritten
- Smart alternatives on a conflict (Should-have)
- `ReservationService` (**Facade**): validate → lock → check conflicts → save → notify → log

**Release, queue and overwrite**
- **Anonymous release** of a weekly slot ("There's no class in this hour"; no name shown publicly; no notification)
- **Queue:** first in line gets a released or cancelled slot
- **Overwrite** as a **Command** (stored, undoable by the Program Head); "Overwritten by [Name]"; the original owner stays visible
- **An overwrite can't be overwritten directly**: a new request on the overwritten slot is required; keep the full chain

**Concurrency**
- MySQL transaction + `SELECT … FOR UPDATE` on the slot, plus a `slot_locks` row with a **short expiry**
- First come, first served; anyone else is cut off until the transaction ends; endpoint that reports **who holds the lock** (for FE-2's indicator)
- **Performance and concurrency tests:** two simultaneous claims → exactly one wins

**Petitions**
- Petitions, signatures, availability; **clustering** (group by subject, then by overlapping times → best slot)
- Status flow (**State**): Open → Threshold Reached → Opened → Faculty Assigned → Scheduled → Closed / Cancelled
- `PetitionService` (**Facade**); an opened class is scheduled through the normal conflict check

**REST endpoints** (full CRUD): `rooms` (+ vacant), `meeting-slots` (+ release), `reservations` (+ approve, cancel, queue, overwrite), `blocked-dates`, `petitions` (+ sign, open, claim), `notifications`, `announcements`, `api-keys`, `faculty/{id}/schedule`

### Deliverables
Router and middleware · API key system · rooms and timetables · reservations with conflicts, release, queue, overwrite and locking · petitions with clustering · Postman collection · design patterns and API sections of the documentation

### Must be able to explain at the defense
**Facade** · **Decorator** · **State** · **Strategy** · **Command** · the CRUD API and API keys · how simultaneous requests are handled

---

## 6. Requirement coverage (who makes sure each requirement is met)
| Instructor requirement | Owner(s) |
|---|---|
| Creational patterns (Singleton, Factory Method, Builder) | BE-1 |
| Structural patterns (Adapter, Facade, Decorator) | L (Adapter), BE-2 (Facade, Decorator) |
| Behavioral patterns (State, Observer, Strategy, Command) | BE-2 (State, Strategy, Command), L (Observer) |
| CRUD API endpoints | BE-1 + BE-2 (split by resource) |
| API integration | L |
| Authentication (OAuth + API keys) | L + BE-1 (OAuth login), BE-2 (API keys) |
| Security best practices | Everyone; checklist kept by L |
| PHP sessions and cookies | BE-1 (logic), FE-1 (visible in the UI) |
| Documentation | L compiles; each owner writes their section |
| ERD | BE-1 |
| Screenshots of every page | FE-1 (student/mayor), FE-2 (staff) |
| Proposal prototype | FE-1 + FE-2 |

---

## 7. Build order (flexible dates, fixed dependencies)
1. **L:** scaffold, repos, `.env.example`, Google Cloud and Brevo setup → everyone can start
2. **BE-1:** schema + Singleton + sessions/cookies + login/profile; **BE-2:** router + middleware + API keys; **FE-1/FE-2:** layouts and dashboard shells
3. **BE-1:** terms/sections/subjects/offerings/claims/joins → **BE-2:** meeting slots and weekly recurrence → **BE-1:** ScheduleBuilder → **FE-1:** My Schedule
4. **BE-2:** rooms, reservations, conflicts, release, queue, overwrite, locking → **FE-2:** reservation screens; **BE-1:** attendance → **FE-2:** roll call
5. **L:** adapters (Holidays, Brevo, Calendar, Sheets) and Observer wiring
6. **BE-2:** petitions and clustering → **FE-1/FE-2:** petition pages and dashboard
7. **Everyone:** full CRUD check, Postman, bug hunt, performance tests, security review
8. **FE pair:** screenshots · **BE-1:** final ERD · **L:** documentation, release tag, defense

*(Dec 6)* Steps 1–7 are done for the back end. What is left: FE pages (`FRONTEND-HANDOFF.md` §6) → L integrates FE handovers daily and runs the demo path → step 8.

Proposal work comes **before** step 1: L (slides 1–5), FE pair (Figma prototype), BE-1 (room list + class schedule + ERD draft), BE-2 (interview + proof of the problem).

---

## 8. Rules for everyone (full version: CLAUDE.md §20; communication: docs/planning/COMMUNICATION.md)
- **Write the API contract before coding** a module (`docs/api/contracts/`); front end works on mock JSON until the endpoint exists.
- Locally use **fake adapters** and the **dev-only login**; you don't need Google keys to work.
- Peer review by your pair partner before L merges.
- Work in your **team repo** (`SPACE-FE` or `SPACE-BE`) on your own `feature/` branch; PR into your team `dev`; partner reviews; hand finished work over through your team `main` (CLAUDE.md §22).
- Merge `upstream/dev` from `SPACE` often; never edit leader-only files (adapters, root files, `CLAUDE.md`).
- `git pull` before you start; small, clear commits; push when done.
- **Never commit `.env` or real keys.**
- Use generic placeholder data; never real section codes from examples.
- Follow `CLAUDE.md`. If you use Claude Code, big features go through L's Briefs so everyone builds the same way.
- Keep code readable and commented: you must be able to explain what you present.
- Blocked for more than half a day? Tell L.
- **Done means:** it works, the acceptance checklist passes, there are no console or PHP errors, it is responsive, role checks are in place, and your documentation section is written.
