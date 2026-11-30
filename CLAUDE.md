# CLAUDE.md — SPACE v1.0.0
## IT Program Class Scheduling, Attendance & Room Reservation System (DOrSU IT Program)

> **Handoff from Claude chat (planner/reviewer) to Claude Code (builder).** Compiled Nov 30, 2026.
> Save this file as `CLAUDE.md` at the repo root. Claude chat writes numbered **Briefs**; the project leader pastes them here; Claude Code builds and returns a **Report** (format in §17).
> Markers: ✅ decided · 🟡 proposed/default (build it this way unless told otherwise) · ❓ open question (use the stated default until answered)

---

## 0. Quick facts
| Item | Value |
|---|---|
| System name | **SPACE: Scheduling Platform for Academic Classes and Events** ✅ |
| Proposed full title | *SPACE: A Web-Based Class Schedule Tracking, Attendance, Room Reservation, and Petition Class Management System for the IT Program of DOrSU* 🟡 |
| Client / scope | **IT Program only** ✅ (a `departments` table is optional, for future FaCET scope) |
| Version | **v1.0.0** |
| Team | **5 members**: front-end pair, back-end pair, and the **project leader** (all-rounder + integrator) ✅ |
| Delivery | Web-based; users open a link (responsive for phones) ✅ |
| Proposal defense | **Dec 3, 2026, 6 PM** |
| Database final | **Dec 15, 2026** |
| Final submission + defense | **Dec 21, 2026** (Google Drive upload by 11:59 PM) |

---

## 1. Instructor requirements (verbatim)

### Project proposal
1. Form a group consisting of exactly 6 members. *(The group reads this as a maximum; 5 members is treated as fine.)*
2. Propose a user-friendly System Website Project that addresses an actual organizational need or problem.

**Presentation content**
1. System Name/Title – proposed name or title of the system and members' names.
2. Purpose and Objectives – purpose and specific objectives of the proposed system.
3. System Description and Intended Users – brief overview, main functions, intended users.
4. Technologies and Tools (Tech Stack) – programming languages, frameworks, databases, development tools.
5. Integrated APIs and Their Purposes – APIs to be integrated and their intended functions.
6. Prototype Design – initial interface design, wireframes, or interactive prototype.

### Final project
1. Apply the three categories of Design Patterns: Creational, Structural, and Behavioral.
2. Design and implement well-structured API endpoints with CRUD operations (Create, Read, Update, Delete).
3. Implement API integration, authentication (e.g., API Keys or OAuth), and security best practices.
4. Demonstrate PHP session and cookie management, including setting, storing, and retrieving data.
5. System Documentation (PDF or DOCX): system name/title; purpose and objectives; brief description and intended users; technologies and tools used; DBMS (MySQL) applied; APIs integrated and their purposes.
6. Entity Relationship Diagram (ERD) – complete database design.
7. System Screenshots – every page of the developed system website.

- No separate rubric was given.
- **AI use is allowed** (the instructor said so in a call). The group **declares it anyway**: the documentation gets an "AI Usage Disclosure" section naming Claude Code as the AI coding assistant, stating that all generated code was reviewed, tested and integrated by members. Code must stay readable: every member must be able to explain the code they present.

---

## 2. The problem and purpose
**Problem.** IT students' official COR (Certificate of Registration) schedules are inaccurate, and real schedules change constantly. Students end up making their own "schedule pictures", which go out of date. On top of that:
- Rooms are informally claimed and released, so nobody knows which IT room is truly free.
- Make-up classes, defenses and org activities struggle to find rooms.
- Petition and summer classes are organized through group chats with no clear demand count.
- Nobody can easily confirm who really belongs to a subject.

**Purpose.** One always-current source of truth for the IT Program:
- who belongs to which section and subject
- who teaches it
- where and when it meets, and whether a class is held this hour
- attendance
- which rooms are free
- how many students need a petition or summer class

**Context.** The IT lab rooms function as plain rooms: the PCs do not work and there is no borrowable equipment or server. **Equipment borrowing and PC monitoring are out of scope.**

### Objectives (draft for the proposal) 🟡
1. Give every IT student an accurate, always-updated personal class schedule they can view and download.
2. Let batch advisers assign subjects to sections and teachers claim them, so teaching assignments are visible.
3. Provide a conflict-safe room reservation process with queueing, anonymous release and a transparent overwrite record.
4. Record class attendance to confirm subject membership.
5. Measure demand for petition and summer classes and turn approved petitions into scheduled classes.
6. Provide the Program Head with reports on room usage and scheduling.

---

## 3. Users and roles ✅
| Role | Can do |
|---|---|
| **Student** | Sign in; complete profile; request to join a section (regular) or individual subjects (irregular); view **My Schedule** and download it; check whether a class is held this hour; vacant-room finder; file petitions; view own attendance |
| **Mayor** (class representative; can be assigned to a student at any time, even early) | Student + **confirm** join requests for their section (**cannot remove students**); request rooms for review sessions / org activities. ❓ Taking attendance: default **no** (teacher only) |
| **Faculty (Teacher)** | **Claim** a section's subject; confirm or **remove** students in their subject+section; **take attendance** (manual roll call); set/maintain their weekly default schedule; release a class slot (anonymous); reserve, queue for, or **overwrite** rooms |
| **Batch Adviser** | Manage sections for their batch; assign **which section owns which subject**; confirm or remove students; can reassign a claimed subject (default) |
| **Program Head** | Approve requests that need approval (e.g., petition classes opening, special room requests); resolve overwrite disputes; view reports and anonymous statistics |
| **Admin** (program secretary / system admin) | Terms, pre-elective list, rooms, subjects, users and role assignment, blocked dates and class suspensions, Google Sheets import/export, settings, API keys |

A user may hold more than one role (e.g., a faculty member who is also a batch adviser), so use a `user_roles` table.

---

## 4. Core concepts and business rules

### 4.1 Terms and sections ✅
- A **term** is a school year + semester (or summer). Sections are **recreated every term**: sectioning is not fixed and changes every year.
- **Section code format** (exceptions exist, "not always"):
  - **1st & 2nd year:** `IT` + year number + section letter (A, B, C, …)
  - **3rd & 4th year:** `IT` + **pre-elective code** + year number + section letter
- **Pre-electives:** **BAN** (Business Analytics), **MGD** (Mobile Game Development), **MMD** (Multimedia). Store them as an admin-managed list, never hard-coded.
- No pattern decides which pre-elective gets which letter, so the pre-elective is **picked manually**.
- Section creation form: year level → (3rd/4th only) pre-elective dropdown → letter → system shows the **generated code**. The code stays **editable** for exceptions and must be **unique per term**.
- ⚠️ **Never use real section codes from the user's examples as samples, seed data or examples in the program.** Use generic placeholders.

### 4.2 Subjects, offerings and claiming ✅
- **Subjects** come from the IT curriculum (code, title, units, year level, pre-elective if any).
- An **offering** = one subject for one section in one term. The **batch adviser** decides which section owns which subject (especially for the 3rd/4th-year pre-electives).
- **Teachers freely claim** an offering.
  - ❓ Default: **first claim wins**; others see "Claimed by [Teacher]"; the batch adviser or admin can reassign.
- ❓ **Lecture/lab split** (different teacher, room or time): default — an offering has one or more **meeting slots** (each with its own type Lecture/Lab, room, day, time), and one claiming teacher. Design the table so a per-slot teacher can be added later.

### 4.3 Weekly default schedule ✅
- Each offering's meeting slots form a **weekly default schedule** that repeats automatically every week until changed or until the term ends; teachers never re-enter it weekly.
- ❓ Who sets room/day/time — default: the **claiming teacher** sets or edits it, with the conflict check (§4.6); the admin can bulk-import from **Google Sheets** (CSV upload fallback).

### 4.4 Joining sections/subjects ✅
- **Regular** students request to join a **whole section** (all its offerings).
- **Irregular** students request **individual offerings** from any sections. Examples:
  - 3rd-year standing with some 2nd-year subjects
  - all 3rd-year subjects but in different sections
  - missing from one section
- **Who can confirm a join request:** batch adviser, the assigned teacher of that offering, or the mayor of that section.
- **Who can remove ("kick out") a student from a subject:** batch adviser or assigned teacher only — **not** the mayor.
- **No personal conflict check** for students; in-charge roles remove anyone who doesn't belong.

### 4.5 My Schedule (central feature) ✅
- Built automatically from the student's confirmed sections/offerings; always current.
- Day and week views; **"There's no class in this hour"** shown for released slots (§4.7).
- 🟡 **Download as image** (phone wallpaper/lock-screen size) and **PDF**: this replaces hand-made schedule pictures.
- 🟡 Highlight permanent changes ("Room changed from X to Y"); notify affected students of permanent room/time changes.
- Teachers' timetables are likewise built from their claimed offerings.

### 4.6 Rooms and reservations ✅
- Rooms: name, building/floor, capacity, notes/amenities, photos. (No equipment or PC tracking.)
- **Vacant Room Finder:** free now / at a chosen time and duration / minimum capacity.
- **Reservation types:** make-up class, special class, defense/presentation, review session, org activity/meeting. Each type has its own rules (Strategy pattern).
- **Conflict check:** the **room** must be free; for class-related types, the **teacher** and the **section** must also be free.
- 🟡 Smart alternatives: on a conflict, suggest other free rooms or time slots.
- Booking rules (admin settings): operating hours, minimum lead time, maximum duration.
- Status flow: **Pending → Approved / Rejected → Completed**, or **Cancelled / Overwritten**. Types that don't need approval go straight to Approved.
- **Holidays and blocked dates:** synced from Nager.Date into `blocked_dates`, plus admin-added dates (Eid'l Fitr/Adha, local holidays, sudden proclamations). **Class suspensions:** the admin declares one → affected bookings are cancelled and everyone affected is notified.

### 4.7 Anonymous release ✅
- When a teacher won't hold a class, they **release** that week's slot.
- The public sees the room as **Available**, **without the teacher's name**.
- **No notification is sent.** Anyone who checks that hour (including the section's students) sees **"There's no class in this hour."**
- The Program Head sees only **anonymous totals**, never who released.

### 4.8 Queue ✅
- A user can **queue** for a taken slot. If the slot is released or cancelled, the **first in the queue** gets it (or is offered it with a short acceptance window 🟡).

### 4.9 Overwrite ✅
- A teacher can **overwrite** a room booking (e.g., the owner forgot to release it). Teachers are trusted, so no prior approval is needed.
- The slot shows **"Overwritten by [Name]"**, and the **original owner stays visible** for disputes.
- The original owner is notified 🟡; every overwrite goes into the audit log; the **Program Head resolves disputes** (and can undo an overwrite: Command pattern).
- **An overwrite cannot be overwritten directly.** To take an already-overwritten slot, the user must make a **new request on that overwritten slot**. The full chain stays visible (original → overwritten by → …).

### 4.10 Concurrency (claim / overwrite / queue) ✅
- Show **who is currently trying** to claim/overwrite a slot ("[Name] is claiming this room…").
- **First come, first served:** whoever reaches the server first gets the **transaction lock**; anyone else (even at the same moment, or due to lag) is cut off until that transaction finishes. Queue order is respected.
- Implementation:
  - MySQL InnoDB transactions with `SELECT … FOR UPDATE` on the slot, plus a `slot_locks` row with a **short expiry** (e.g., 60–120 s) so an abandoned attempt can't block a slot forever.
  - A unique constraint so one slot can't have two active bookings.

### 4.11 Attendance (v1.0.0: manual roll call) ✅
- The teacher opens a **session** for a class meeting and marks each enrolled student.
  - ❓ Statuses, default: **Present / Absent / Late / Excused**.
  - ❓ Mayor can take attendance — default: **no**.
- Purpose: confirms students really belong to the subject; a teacher can remove those who don't.
- Students see their own attendance.
- **Future (not v1.0.0):** teacher and mayor scan QR codes. **Each student gets one account-level QR code** (the whole account, not per subject or section).

### 4.12 Petition / summer classes 🟡 (proposed by the leader; include in v1.0.0 in a lean form)
- Students file a petition for a subject (summer, or a petitioned class during a regular term), with the **days/times they can attend**.
- **Clustering:**
  - Group petitions by subject, then by overlapping availability.
  - The **demand dashboard** shows the count per subject and the best time slot (e.g., "27 petitioners; best slot fits 22 of 27").
- An admin-set minimum moves a petition to **Threshold Reached**.
- The Program Head **opens** the class → **teachers claim it** (Program Head confirms the claim; load limits respected) → the class is scheduled into a room through the normal conflict check → petitioners are notified.
- Flow: **Open → Threshold Reached → Opened → Faculty Assigned → Scheduled → Closed** (or **Cancelled – low demand**).
- It gauges **demand only; it is not enrollment** (eligibility is self-declared and verified by the Program Head).

---

## 5. Sign-in and profile ✅
- **Sign in with a Google account (school email).** Verify the ID token and **enforce the school email domain on the server**; the account-picker hint alone is not security.
- ❓ Email/password login, default: **Google-only** (simpler, more secure). The REST API uses **API keys**.
- On first login, students complete a profile:
  - **Last Name, First Name, Middle Name** as separate fields, auto-formatted by the system:
    - lists and attendance: `Last, First M.`
    - display: `First M. Last`
  - 🟡 optional **suffix** (Jr., III) and a **"No middle name"** option.
  - **Student ID number**, self-declared and trusted (their own schedule and attendance depend on it). 🟡 It must be unique, with an admin-configurable format check.

---

## 6. Feature priority for v1.0.0
### Must have (v1.0.0)
1. Google sign-in (domain enforced), profile with name formatting and student ID, role assignment
2. Terms, pre-electives, sections (code builder), subjects, offerings (adviser assigns section ownership)
3. Teacher claiming of offerings; weekly default meeting slots
4. Join requests (regular = whole section, irregular = per offering), confirm and remove rules
5. **My Schedule** (student) and teacher timetable, with day/week views and "no class this hour"
6. Rooms, Vacant Room Finder, reservations with conflict check, blocked dates and suspensions
7. Anonymous release, queue, overwrite with the chain record, concurrency locking
8. Manual roll-call attendance
9. Petition/summer classes (lean: petition with availability, demand dashboard, threshold, open, claim, schedule)
10. Notifications: Brevo email + in-app bell; announcements
11. Google Calendar (shared IT calendar), Google Sheets import/export, Nager.Date sync
12. Role-based dashboards and basic reports (Chart.js)
13. REST API `/api/v1` with full CRUD + API keys; audit log
14. Sessions and cookies (§11); security checklist (§12)

### Should have (if time allows)
- My Schedule **image/PDF download** (strongly recommended: it is the story of the project)
- Smart alternative suggestions on a conflict
- Change highlighting on schedules
- Room utilization heatmap, exports (PDF/CSV)
- iCal subscription feed per student/teacher (own endpoint)
- Door QR code per room showing today's status/schedule, check-in and auto-release of unused bookings
- "Now Showing" hallway display page
- Exam-week mode; org event booking with adviser endorsement; installable web app (PWA)

### Future versions (not v1.0.0)
- Account-level student QR + attendance scanning by teacher and mayor
- Live updates (Pusher); room-condition reports; clickable floor map; FaCET-wide scope

---

## 7. Tech stack ✅ (the leader's table, updated with later decisions)
| Category | Technology |
|---|---|
| Frontend | HTML5, CSS3, JavaScript (ES6), Bootstrap 5, Chart.js |
| Backend | PHP 8 (OOP, MVC), Composer |
| Database | MySQL 8 (phpMyAdmin) |
| Local Server | XAMPP (Apache) |
| Libraries | Google API PHP Client, Brevo PHP SDK (or plain HTTP), phpdotenv, PHP QR code library (e.g., chillerlan/php-qrcode; Should-have/future), a PDF/image library for schedule export (e.g., Dompdf / html2canvas) |
| APIs | Google OAuth 2.0, Google Calendar API, Google Sheets API, Brevo, Nager.Date, Google reCAPTCHA |
| Design & Prototyping | Figma |
| Database Design | MySQL Workbench (ERD) |
| API Testing | Postman |
| Version Control | Git, GitHub |
| IDE | Visual Studio Code |
| AI Assistant | Claude Code (declared) |
| Documentation | MS Word / Google Docs |

**Changes from the earlier table:**
- **Brevo replaces Gmail SMTP/PHPMailer.**
- **Google Sheets API** was added.
- **QR is a library, not an API.**
- Languages, libraries or APIs may be swapped if they cause problems; the plan is not rigid.

---

## 8. External APIs and their purposes ✅
| API | Purpose | Notes |
|---|---|---|
| **Google OAuth 2.0** | Sign in with a school Google account | Domain enforced on the server |
| **Google Calendar API** | Adds approved reservations and opened petition classes to **one shared IT calendar** | **Service account** writing to a shared calendar. **Do not write to each user's calendar** (sensitive scope; Testing mode allows at most 100 users; refresh tokens expire after 7 days, which could break the demo). |
| **Google Sheets API** | Import the master class schedule; export reports and petition demand | Same service account |
| **Brevo** | Transactional email: join confirmations, reservation updates, overwrites, petition milestones | **Verify the sender address early** |
| **Nager.Date** | Philippine public holidays, to block booking | PH data works for 2026–2027 but **lacks Eid'l Fitr/Eid'l Adha** and sudden proclamations → **sync into `blocked_dates`** and keep the admin Blocked Dates page; booking must still work if the API is down |
| **Google reCAPTCHA** | Bot protection on public forms | One security point among many (§12) |
| **Own REST API** | CRUD for all resources; API-key protected | Documented in Postman |

Optional later: Pusher (live status). Gemini is left out.

---

## 9. Design patterns (at least three per category; each member must be able to explain theirs)
| Category | Pattern | Where |
|---|---|---|
| Creational | **Singleton** | `Database` (one PDO connection) |
| Creational | **Factory Method** | `UserFactory` → Student, Mayor, Faculty, BatchAdviser, ProgramHead, Admin objects |
| Creational | **Builder** | `ScheduleBuilder` (assembles a student's My Schedule from enrollments, slots, releases and overwrites) and/or `ReservationBuilder` (multi-step form) |
| Structural | **Adapter** | `CalendarAdapter`, `SheetsAdapter`, `MailAdapter` (Brevo), `HolidayAdapter` (Nager.Date) behind your own interfaces |
| Structural | **Facade** | `ReservationService` (validate → lock → conflict check → save → notify → log) and `EnrollmentService` |
| Structural | **Decorator** | Middleware wrapping controllers/API handlers: auth, role check, CSRF, rate limit, logging |
| Behavioral | **State** | Reservation status, Petition status, Join-request status |
| Behavioral | **Observer** | Status changes → email, in-app notification, calendar sync, audit log |
| Behavioral | **Strategy** | Rules per reservation type; conflict checks (Room / Teacher / Section); petition best-slot selection |
| Behavioral | **Command** | Overwrite as a stored, undoable action (Program Head can undo) |

---

## 10. Database (draft; MySQL InnoDB)
**Core tables**
- `users`, `roles`, `user_roles`, `student_profiles` (last/first/middle/suffix, student_id_no), `remember_tokens`
- `terms`, `pre_electives`, `sections` (term, year_level, pre_elective_id NULL, letter, code UNIQUE per term, batch_adviser_id, mayor_user_id NULL)
- `subjects`, `offerings` (term, section, subject, claimed_by, claimed_at), `meeting_slots` (offering, type Lecture/Lab, room, weekday, start, end)
- `join_requests` (student, section OR offering, status, confirmed_by), `enrollments` (student ↔ offering, active, removed_by)
- `rooms`, `room_images`
- `reservations` (room, type, date, start, end, requester, status, offering NULL, section NULL)
- `slot_releases` (meeting_slot, date; anonymous to the public)
- `overwrites` (target booking/slot + date, overwritten_by, previous_overwrite_id NULL → chain, reason, undone_by NULL)
- `reservation_queue` (slot/date, user, position, status), `slot_locks` (slot key, holder, expires_at)
- `blocked_dates` (date, type Holiday/Suspension/Admin, source Nager.Date/manual, note)
- `attendance_sessions` (offering, date, taken_by), `attendance_records` (session, student, status)
- `petitions` (term, subject, status, min_required), `petition_signatures` (petition, student), `petition_availability` (signature, weekday, start, end)
- `approvals`, `notifications`, `announcements`, `audit_logs`, `api_keys`, `settings`

The ERD is built in MySQL Workbench and **finalized by Dec 15**.

---

## 11. Sessions and cookies (must be demonstrable) ✅
- **Session (`$_SESSION`):** logged-in user, active role, profile completion step, multi-step request form progress, flash messages, CSRF token.
- **Cookies (`setcookie` / `$_COOKIE`):**
  - **remember-me token** (hashed in `remember_tokens`)
  - **theme** (light/dark)
  - **last-viewed rooms**
  - **preferred timetable view** (day/week)
- Show the **setting, storing and retrieving** of each in the code and the documentation.
- Flags: `HttpOnly`, `SameSite=Lax`; `Secure` only works over HTTPS (note this for localhost).

---

## 12. Security checklist ✅
- Google ID-token verification + **server-side school-domain check**
- **Server-side role checks** on every page and endpoint
- PDO **prepared statements**
- `htmlspecialchars()` output escaping
- **CSRF tokens**
- `session_regenerate_id(true)` on login
- **Input validation** on the server
- **Rate limiting**
- **Audit log** of every sensitive action (joins, removals, claims, releases, overwrites, approvals)
- **API keys** for the REST API (hashed in the DB; per-key permissions)
- reCAPTCHA on public forms
- `.env` in `.gitignore` **from the first commit**; share `.env.example` with no real values
- Never put raw DB IDs or personal data in QR codes or URLs (use opaque IDs)
- Data Privacy: store only what's needed (name, school email, student ID, schedule, attendance); use simulated data in demos

---

## 13. REST API (`/api/v1`, JSON, API-key auth) — full CRUD
`terms`, `pre-electives`, `sections`, `subjects`, `offerings` (+ `POST /offerings/{id}/claim`), `meeting-slots` (+ `POST /meeting-slots/{id}/release`), `join-requests` (+ `/confirm`, `/reject`), `enrollments` (+ `DELETE` = remove), `rooms` (+ `GET /rooms/vacant?at=&duration=&capacity=`), `reservations` (+ `/approve`, `/cancel`, `/overwrite`, `/queue`), `blocked-dates`, `attendance-sessions`, `attendance-records`, `petitions` (+ `/sign`, `/open`, `/claim`), `users`, `notifications`, `announcements`, `api-keys`.

Plus `GET /students/{id}/schedule` and `GET /faculty/{id}/schedule`. Each resource supports GET (list/one), POST, PUT/PATCH, DELETE where it makes sense. Document everything in a Postman collection.

---

## 14. Team split ✅
| Who | Owns |
|---|---|
| **Front-end pair** | Figma prototype/wireframes; Bootstrap pages for every role (responsive, percentage-based sizing); My Schedule views and download; timetable views; vacant room finder; reservation/queue/overwrite UI (shows who is claiming); attendance roll-call UI; petition and demand dashboard; charts; JS `fetch()` to the API; theme; screenshots of every page |
| **Back-end pair** | MySQL schema/migrations/seed data (generic placeholders), ERD draft; MVC models/controllers; auth, roles, sessions/cookies, CSRF; sections/offerings/claims/joins; scheduling engine, conflict checks, locking, queue, overwrite chain; attendance; petitions and clustering; REST API + API keys; audit log; design patterns |
| **Project leader (solo)** | Architecture and `CLAUDE.md`; both repos, branches, PR reviews/merges, release tags; Claude Code briefs (with Claude chat); **external API adapters** (Google OAuth/Calendar/Sheets, Brevo, Nager.Date + blocked dates, reCAPTCHA) 🟡; front-to-back integration; filling gaps; security guide and private repo; documentation compilation; proposal and defense lead |

Every member documents their own part; the leader compiles.

---

## 15. Repo, branching and releases (adapted from the leader's Find-IT workflow) ✅
- **Two repos for every release:**
  - **shared group repo** (private on GitHub; created by the project leader; the 4 members are collaborators; **no sensitive data**)
  - **the leader's private repo**: same code **plus** real `.env`, `accounts.md` (tester sign-ins), `PRIVATE-NOTES.md`, `SYSTEM-AND-SECURITY-GUIDE.md`
- Changes flow **shared → private only**. Never merge a private branch into the shared repo.
- **Branches on both repos:**
  - `main` (current approved release)
  - `release` (release candidate)
  - `stable` (last known-good, for rollback)
  - `dev` (integration)
  - `feature/<fe|be|lead>-<name>`
- PR flow: feature → dev → release → main/stable, merged by the leader. Tag releases.
- 🟡 Milestone tags toward v1.0.0 (confirm with the leader): `v1.0.0-alpha.1` (scaffold + auth), `alpha.2` (sections/offerings/joins/My Schedule), `beta.1` (rooms/reservations/queue/overwrite/attendance), `rc.1` (petitions, APIs, reports, polish), **`v1.0.0` (Dec 21)**.
- **Every milestone/version ships with a report:** changes, **bug hunt**, **performance tests**, and **security guide updates** (for each new security feature: method name + file/function, in `SYSTEM-AND-SECURITY-GUIDE.md`, private repo only).
- Members clone into `C:\xampp\htdocs\`.
- **Hosting for the demo:** phones must reach the site for Google sign-in callbacks, the shared links and any QR. Use one of: the laptop's LAN IP on the same Wi-Fi, a tunnel (e.g., ngrok), or online PHP hosting. ❓ Decide before Dec 21.
- **The database is MySQL everywhere, locally (XAMPP) and if hosted online.** The instructor requires MySQL, so pick a host that offers PHP 8 + MySQL. Do not switch to PostgreSQL or another DBMS. All DB settings come from `.env`, so moving from local to hosted only changes `.env` values, not code.

---

## 16. Suggested folder structure
```
/public            index.php (front controller), assets/ (css, js, img)
/app
  /Core            Database (Singleton), Router, Request, Response, Session, Cookie, Csrf
  /Middleware      Auth, Role, Csrf, RateLimit, Logger (Decorators)
  /Controllers     web + Api/V1
  /Models
  /Services        ReservationService, EnrollmentService, ScheduleService, PetitionService (Facades)
  /Patterns        Factory/, Builder/, State/, Observer/, Strategy/, Command/
  /Adapters        CalendarAdapter, SheetsAdapter, MailAdapter, HolidayAdapter
  /Views
/database          migrations/, seeds/ (generic placeholder data only)
/docs              api (Postman collection), erd, screenshots
.env.example  .gitignore  composer.json  CLAUDE.md  README.md
```

---

## 17. How Claude chat and Claude Code work together ✅
**Claude chat** (in the leader's Claude Project) is the **planner and reviewer**: it writes numbered **Briefs**. The **leader** pastes each brief into Claude Code and pastes Claude Code's **Report** back to Claude chat for review (accept → next brief, or a fix brief).

**Brief format:** ID and title · target milestone · branch · context (sections of this file) · goal · scope (in/out) · step-by-step tasks · rules · acceptance criteria · tests · Git instructions · what to report.

**Report format (Claude Code must return):**
1. Summary
2. Files changed
3. Design patterns touched
4. Endpoints added or changed
5. DB changes (migrations)
6. **Bug hunt** findings
7. **Performance test** results
8. **Security guide entries** (method + file/function)
9. Known issues
10. Questions or blockers
11. Screenshots needed

**Standing rules for Claude Code:**
- Follow this file.
- Never commit secrets.
- Keep code readable and commented enough for students to explain it.
- No hard-coded section codes or pre-electives.
- Ask before changing the scope.

---

## 18. Proposal deliverables (Dec 3) — handled in Claude chat
Slides covering all 6 presentation items:
1. Name and members
2. Purpose and objectives (§2)
3. Description and users (§3)
4. Tech stack (§7)
5. APIs and purposes (§8)
6. **Figma prototype** (front-end pair)

Supporting evidence to gather:
- the IT room list
- the posted IT class schedule
- examples of COR schedule inaccuracies or student-made schedule pictures (proof of the problem)
- a short interview with the Program Head, a batch adviser or the secretary

---

## 19. Open questions (defaults in place until answered)
1. ~~System name~~ ✅ SPACE.
2. **Member names** and who is in each pair.
3. **Who sets room/day/time per offering** — default: the claiming teacher, plus admin Sheets import.
4. **Two teachers claiming the same offering** — default: first claim wins; adviser/admin can reassign.
5. **Lecture/lab split with different teachers** — default: one claiming teacher, multiple slots.
6. **Batch adviser scope** — per year level, or per year level + pre-elective?
7. **Attendance** — the mayor too? Statuses — default: teacher only; Present/Absent/Late/Excused.
8. **Email/password login** — default: dropped (Google-only).
9. **Milestone tag naming** — default as in §15.
10. **Demo hosting** method.
11. **Instructor's OK** on the direction (pending).
