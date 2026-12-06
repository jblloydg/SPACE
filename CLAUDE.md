# CLAUDE.md — SPACE v1.0.0
## IT Program Class Scheduling, Attendance & Room Reservation System (DOrSU IT Program)

> **Handoff from Claude chat (planner/reviewer) to Claude Code (builder).** Compiled Nov 30, 2026; **updated Dec 6, 2026** with every decision made while building the back end (Dec 3–6). The full plain-language description of the finished system is `docs/SYSTEM-OVERVIEW.md`; the front end's build guide is `docs/planning/FRONTEND-HANDOFF.md`.
> Save this file as `CLAUDE.md` at the repo root. Claude chat writes numbered **Briefs**; the project leader pastes them here; Claude Code builds and returns a **Report** (format in §17).
> Markers: ✅ decided · 🟡 proposed/default (build it this way unless told otherwise) · ❓ open question (use the stated default until answered)
>
> **New chat or new session? Read §21 (Current status) and §20 (Anti-bottleneck rules) first.** Everything decided in the planning chat of Nov 30, 2026 is captured in this file; the leader should never have to re-explain it.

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
6. Keep students and faculty informed through email and in-app notifications when classes, rooms or petitions change. *(Final proposal wording chosen by the leader on Dec 3; room-usage reports stay as an admin dashboard feature.)*

---

## 3. Users and roles ✅
| Role | Can do |
|---|---|
| **Student** | Sign in; complete profile; request to join a section (regular) or individual subjects (irregular); view **My Schedule** and download it; check whether a class is held this hour; vacant-room finder; file petitions; view own attendance |
| **Mayor** (class representative; can be assigned to a student at any time, even early) | Student + **confirm** join requests for their section (**cannot remove students**); request rooms for review sessions / org activities. Attendance: ✅ the mayor can **scan QR codes only when the teacher turns on QR mode "Teacher + mayor"**, and never sees the attendance list |
| **Faculty (Teacher)** | **Claim** a section's subject; confirm or **remove** students in their subject+section; **take attendance** (roll call + QR); set/maintain their weekly default schedule; turn a class off/on (anonymous), move it or put it online for a date; reserve, queue for, or **overwrite** rooms |
| **Batch Adviser** | Manage sections for their batch; assign **which section owns which subject**; confirm or remove students; can reassign a claimed subject (default) |
| **Program Head** | Approve requests that need approval (e.g., petition classes opening, special room requests); view reports (who teaches each day, teaching load, room usage, petition demand); post announcements. ✅ (Dec 5) **No part in overwrites**: cannot undo or change them and is not notified |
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
  - ✅ **First claim wins**; others see "Claimed by [Teacher]"; the batch adviser of the section or the admin can reassign.
- ❓ **Lecture/lab split** (different teacher, room or time): default — an offering has one or more **meeting slots** (each with its own type Lecture/Lab, room, day, time), and one claiming teacher. Design the table so a per-slot teacher can be added later.

### 4.3 Weekly default schedule ✅
- Each offering's meeting slots form a **weekly default schedule** that repeats automatically every week until changed or until the term ends; teachers never re-enter it weekly.
- ✅ Who sets room/day/time: the **claiming teacher**, the section's **batch adviser**, the Program Head or the admin, with the weekly conflict check (room, teacher and section must be free every week); the admin can bulk-import from **Google Sheets** (CSV upload fallback).
- ✅ A permanent room/day/time change tells the enrolled students; the old room's future dates go to the queue; future dates where the new room already has a one-off booking wait in the queue (the class comes back by itself when it frees up).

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
- ✅ **15-minute time grid**, 07:00–22:00 by default (settings `schedule_day_start` / `schedule_day_end`); every time picker uses 15-minute steps.
- ✅ **Approval switch (admin only, global):** setting `booking_approval_required`. **Off** → every request is approved at once (only the reason differs per type). **On** → the types in `booking_approval_types` (default SPECIAL, DEFENSE, ORG) wait for the Program Head when a teacher asks; requests from students/mayors always wait. Only an admin session can flip it (not an API key).
- Status flow: **Pending → Approved / Rejected → Completed**, or **Cancelled / Overwritten**. Types that don't need approval go straight to Approved.
- **Holidays and blocked dates:** synced from Nager.Date into `blocked_dates` (admin button or `php database/sync_holidays.php <year>`), plus admin-added dates (Eid'l Fitr/Adha, local holidays, sudden proclamations). ✅ A holiday added later **keeps existing bookings** (only new bookings are blocked; classes show HOLIDAY). **Class suspensions:** the admin declares one → affected bookings are cancelled, queues on those dates close, and everyone affected is notified.
- ✅ **Delete = hide:** rooms, subjects, blocked dates, announcements, users and enrollments are hidden (`deleted_at`), never really deleted, so history stays.

### 4.7 Anonymous release ✅
- ✅ **Class on/off toggle.** When a teacher won't hold a class, they turn it **off** for one **DATE** or **WEEKLY** (that date and every later one this term).
- The public sees the room as **Available**, **without the teacher's name**.
- **No notification is sent.** Anyone who checks that hour (including the section's students) sees **"There's no class in this hour."**
- ✅ (changed Dec 5) The **Program Head and admin can see who released** (in the releases list and the daily/faculty reports, for the instructor's teaching-load requirement). Students and other teachers never see it.
- ✅ Turning the class back **on** while someone has booked the room meanwhile puts the teacher in the **queue as the schedule owner** ("Queue · name (schedule owner)", no special priority); the class shows `WAITING_ROOM` and comes back by itself when the room frees up.
- ✅ A teacher can also mark one date **MOVED** (other room/time) or **ONLINE** (with a Google Meet link); the old room is freed for the queue.

### 4.8 Queue ✅
- A user can **queue** for a taken slot. ✅ If the slot is released, cancelled, moved, put online or an overwrite is undone, the **first in the queue automatically gets it** ("Scheduled · name") and is notified; there is no acceptance window. Order = time of joining (milliseconds).

### 4.9 Overwrite ✅
- A teacher can **overwrite** a room booking (e.g., the owner forgot to release it). Teachers are trusted, so no prior approval is needed.
- ✅ Words on screen: **"Reserved · (name)"** = the original holder; **"Scheduled · (name)"** = whoever took it (by overwrite or from the queue). The slot shows "Overwritten · Scheduled · (name)" and the **original owner stays visible**.
- ✅ The original owner is notified; every overwrite goes into the audit log. ✅ (changed Dec 5) **Only the Scheduled or the Reserved person can undo** (Command pattern). **The Program Head cannot undo or change overwrites and is not notified about them.**
- ✅ A teacher can overwrite a booking or one date of someone's class. The attendance "room used" can also cause one automatically (below).
- **An overwrite cannot be overwritten directly.** To take an already-overwritten slot, the user must make a **new request on that overwritten slot**. The full chain stays visible (original → overwritten by → …).

### 4.10 Concurrency (claim / overwrite / queue) ✅
- Show **who is currently trying** to claim/overwrite a slot ("[Name] is claiming this room…").
- **First come, first served:** whoever reaches the server first gets the **transaction lock**; anyone else (even at the same moment, or due to lag) is cut off until that transaction finishes. Queue order is respected.
- Implementation:
  - MySQL InnoDB transactions with `SELECT … FOR UPDATE` on the slot, plus a `slot_locks` row with a **short expiry** (e.g., 60–120 s) so an abandoned attempt can't block a slot forever.
  - A unique constraint so one slot can't have two active bookings.

### 4.11 Attendance (v1.0.0: roll call + account QR) ✅
- The teacher opens a **session** for a class meeting and marks each enrolled student (everyone starts PRESENT; the teacher marks the exceptions). Closing a session locks it.
  - ✅ Statuses: **Present / Absent / Late / Excused**.
  - ✅ **Room used is required**: pre-filled from the schedule, or "Others…" (typed text, counted as "Others" in reports). If that room belonged to someone else at that time, an automatic overwrite is recorded. If the room used is not the scheduled room, the class is recorded as **MOVED** there for that date (the old room is freed for the queue). Changing the room used or deleting the session takes it back.
- Purpose: confirms students really belong to the subject; a teacher can remove those who don't.
- Students see their own attendance.
- ✅ (moved into v1.0.0 on Dec 5) **Account QR:** each person has **one account-level QR** holding `SPACE-QR:<random token>` (never an id or student number). The page draws the QR in the browser from that text (Dec 6); "reset" makes a new token. QR mode per session: OFF / TEACHER / TEACHER_MAYOR. Scans after `qr_late_after_minutes` (default 15) are LATE.

### 4.12 Petition / summer classes 🟡 (proposed by the leader; include in v1.0.0 in a lean form)
- Students file a petition for a subject (summer, or a petitioned class during a regular term), with the **days/times they can attend**.
- **Clustering:**
  - Group petitions by subject, then by overlapping availability.
  - The **demand dashboard** shows the count per subject and the best time slot (e.g., "27 petitioners; best slot fits 22 of 27").
- An admin-set minimum moves a petition to **Threshold Reached**.
- The Program Head **opens** the class → **teachers claim it** (Program Head confirms the claim; load limits respected) → the class is scheduled into a room through the normal conflict check → petitioners are notified.
- Flow: **Open → Threshold Reached → Opened → Faculty Assigned → Scheduled → Closed** (or **Cancelled – low demand**).
- It gauges **demand only; it is not enrollment** (eligibility is self-declared and verified by the Program Head).
- ✅ The minimum comes from setting `petition_min_default` (15) unless the Program Head sets one per petition. Scheduled petition classes go on the shared Google Calendar as weekly events until the term ends.

### 4.13 Daily class status, online classes, teaching load ✅ (instructor's must-haves from the Dec 3 defense)
- **Daily class status:** each class on a date has a status — `SCHEDULED`, `MOVED`, `ONLINE` (+ Meet link), `RELEASED` ("There's no class in this hour"), `WAITING_ROOM`, `OVERWRITTEN`, `HOLIDAY`, `SUSPENDED` — and a time status `DONE` (gray), `ONGOING`, `NEXT` (highlighted), `UPCOMING`.
- **Online classes** are marked per date with a Google Meet link; students see the link on My Schedule.
- **Program Head / Admin dashboards:** who teaches each day (daily report) and over a month (faculty activity), **teaching load** per teacher with student counts, room usage, petition demand, all with Chart.js-ready data. A teacher sees only their own teaching load.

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
8. Attendance: manual roll call + account QR scanning (teacher; mayor when allowed), room used
9. Petition/summer classes (lean: petition with availability, demand dashboard, threshold, open, claim, schedule)
10. Notifications: Brevo email + in-app bell; announcements
11. Google Calendar (shared IT calendar), Google Sheets import/export, Nager.Date sync
12. Role-based dashboards and reports (Chart.js): daily class status, faculty activity, teaching load, room usage, petition demand; CSV + Google Sheets export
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

### Minimum demo path (must work end-to-end before anything else is polished)
1. Sign in (dev-login locally; Google for the real demo) → complete profile
2. Student requests to join a section → mayor/teacher/adviser confirms
3. **My Schedule** shows the section's classes (day/week, "There's no class in this hour")
4. Teacher reserves a room (conflict check) → another teacher queues / overwrites (chain visible)
5. Teacher takes attendance (manual roll call)
6. Admin sees a basic dashboard

### Cut order (if time runs short, cut from the top; never cut the minimum demo path)
1. "Should have" extras (heatmap, door QR, Now Showing, iCal, PWA, exam-week mode, org endorsement)
2. Smart alternative suggestions; change highlighting
3. Google Sheets **export** (keep import, or fall back to CSV upload)
4. Petition polish (keep petition → demand count → open → claim; drop the best-slot clustering UI last)
5. Google Calendar sync (keep the adapter + fake; show it in the defense only if it works)

### Future versions (not v1.0.0)
- ~~Account-level student QR + attendance scanning by teacher and mayor~~ → moved into v1.0.0 (Dec 5)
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
- ✅ (Dec 6) **No Google API PHP Client or Brevo SDK** in the end: the adapters call the REST APIs with PHP's curl and sign the Google service-account token with `openssl_sign`, so `composer install` is not needed for them. The QR is drawn **in the browser** by a JS QR library served from our own assets.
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

### How the outside services are built and switched on ✅ (Dec 6)
- Each service is an interface in `app/Adapters/Contracts/` with a **real** adapter (`Brevo/`, `Google/`, `Nager/`) and a **Fake** (`Fake/`). `App\Adapters\Adapters::mail()`, `calendar()`, `sheets()`, `holidays()`, `captcha()` pick one from `.env`: `MAIL_DRIVER=fake|brevo`, `CALENDAR_DRIVER=fake|google`, `SHEETS_DRIVER=fake|google`, `HOLIDAY_DRIVER=fake|nager`, `RECAPTCHA_DRIVER=fake|google`, `AUTH_DRIVER=dev|google`.
- Fakes write what they would have done to `storage/logs/{mail,calendar,sheets,holidays,recaptcha}.log` (calendar: `storage/fake-calendar.json`; sheets: `storage/fake-sheets/`).
- **No Google SDK:** the Calendar and Sheets adapters sign their own service-account token (RS256 JWT via `openssl_sign`, cached in `storage/cache/`). Keys: `GOOGLE_SERVICE_ACCOUNT_JSON_PATH`, `GOOGLE_SHARED_CALENDAR_ID`, `GOOGLE_SHEETS_SCHEDULE_ID`; Brevo: `BREVO_API_KEY`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`; Nager: `HOLIDAY_COUNTRY`; reCAPTCHA: `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY`. See `.env.example`.
- **Outages never block SPACE:** email and calendar calls run **after the database commit** (`Database::afterCommit`) and inside `BestEffort` observers; failures go to `storage/logs/integrations.log`. Missed calendar updates are retried once a minute (`CalendarSyncService::reconcile`, from housekeeping); `POST /integrations/calendar-sync {"full":true}` re-sends everything. Holiday sync and Sheets import/export answer **502** (`HOLIDAY_SERVICE_DOWN`, `SHEETS_SERVICE_DOWN`) and change nothing.
- Shared calendar event ids: `spaceres<reservation id>` (bookings) and `spacepet<slot id>` (petition classes, weekly until the term ends). Never users' own calendars.
- Email goes out for every in-app notification when the admin setting `email_notifications` is on.

---

## 9. Design patterns (at least three per category; each member must be able to explain theirs)
| Category | Pattern | Where |
|---|---|---|
| Creational | **Singleton** | `Database` (one PDO connection) |
| Creational | **Factory Method** | `UserFactory` → Student, Mayor, Faculty, BatchAdviser, ProgramHead, Admin objects |
| Creational | **Builder** | `ScheduleBuilder` (assembles a student's My Schedule from enrollments, slots, releases and overwrites) and/or `ReservationBuilder` (multi-step form) |
| Structural | **Adapter** | `app/Adapters/`: `MailAdapter` (Brevo), `CalendarAdapter`, `SheetsAdapter` (Google), `HolidayAdapter` (Nager.Date), `CaptchaAdapter` (reCAPTCHA), `GoogleAuthAdapter` — each with a Fake |
| Structural | **Facade** | `ReservationService` (validate → lock → conflict check → save → notify → log) and `EnrollmentService` |
| Structural | **Decorator** | Middleware wrapping controllers/API handlers: auth, role check, CSRF, rate limit, logging |
| Behavioral | **State** | Reservation status, Petition status, Join-request status |
| Behavioral | **Observer** | `app/Patterns/Observer/EventBus`: events `notification`, `reservation.changed`, `petition.changed` → `InAppNotificationObserver`, `EmailNotificationObserver`, `CalendarSyncObserver` (audit log is written directly by `AuditLogger`) |
| Behavioral | **Strategy** | Rules per reservation type; conflict checks (Room / Teacher / Section); petition best-slot selection |
| Behavioral | **Command** | `OverwriteCommand`: overwrite as a stored, undoable action (only the Scheduled or Reserved person can undo) |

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

✅ **As built (Dec 6): 168 API routes** (193 routes with the web pages). Added beyond the list above: `/me/*` (profile, schedule, timetable, QR), `/meeting-slots/{id}/changes` (MOVED/ONLINE), `/slot-changes`, `/slot-releases`, `/overwrites` (+ `/undo`), `/meeting-slots/{id}/overwrite`, `/queue`, `/slot-locks` (+ `/status`), `/reservations/check` (dry run), `/rooms/{id}/schedule`, `/attendance-sessions/{id}/qr-mode` + `/scan`, `/petitions/demand`, `/petitions/{id}/confirm-claim|schedule|close|cancel`, `/approvals`, `/reports/*`, `/settings`, `/audit-logs`, `/blocked-dates/sync`, `/imports/{rooms|schedule}`, `/exports/{report}`, `/integrations` (+ `/test-email`, `/calendar-sync`) and the public `GET /config`. Every endpoint with a real example response: `docs/api/contracts/`; Postman: `docs/api/SPACE.postman_collection.json` (169 requests); root→leaf map: `docs/WIRING.md`.

---

## 14. Team split ✅
| Slot | Pair | Owns |
|---|---|---|
| **L** (project leader) | Solo | Architecture, `CLAUDE.md`, both repos, PR merges, release tags, Claude Code briefs (with Claude chat), **scaffold**, **external API adapters** (Google OAuth/Calendar/Sheets, Brevo, Nager.Date + blocked dates, reCAPTCHA) and Observer wiring, integration, security guide, documentation compilation, proposal and defense lead |
| **FE-1** | Front end | UI/UX lead: Figma, design system, base layout and theme, **student and mayor pages**, My Schedule download |
| **FE-2** | Front end | **Faculty, batch adviser, Program Head and admin pages**, `api.js` and shared JS components, lock indicator, charts |
| **BE-1** | Back end | **All migrations/schema** and seed data, ERD, Database (Singleton), sessions/cookies/CSRF, login + profile, UserFactory, terms/sections/subjects/offerings/claims/joins/enrollments, ScheduleBuilder, attendance, audit log |
| **BE-2** | Back end | Router, middleware (Decorators), API keys, rooms + Vacant Room Finder, meeting slots + weekly recurrence, reservations (Strategy/State/Facade), release, queue, overwrite (Command), locking, petitions + clustering, Postman collection |

✅ Dec 5: the people in **FE-2 and BE-2 swapped**; the slots themselves are unchanged. The whole back end (BE-1, BE-2 and L's adapters/Observer) is **done and merged** as of Dec 6; the remaining work is the front end (FE-1, FE-2) plus integration and documentation (L).

Details per slot: `docs/planning/SPACE-Role-Assignments.md`. Paste-ready prompts per slot: `docs/planning/SPACE-Member-Prompts.md`.
Every member documents their own part; the leader compiles.

---

## 15. Repo, branching and releases (adapted from the leader's Find-IT workflow) ✅
- **Four repos (details and sync rules in §22):** `SPACE-FE` (front-end pair works here), `SPACE-BE` (back-end pair works here), `SPACE` (integration hub, leader writes; members pull), `SPACE-Private` (leader only).
- **Two repos for every release:**
  - **shared group repo** `SPACE` (created by the project leader; members can read/pull; **no sensitive data**)
  - **the leader's private repo**: same code **plus** `accounts.md` (tester sign-ins), `PRIVATE-NOTES.md`, `SYSTEM-AND-SECURITY-GUIDE.md` and private planning notes. Real API keys are **not** committed by default; the leader may force-add a private copy deliberately (see `PRIVATE-NOTES.md` in the private repo).
- Changes flow **shared → private only**. Never merge a private branch into the shared repo.
- **Branches on both repos:**
  - `main` (current approved release)
  - `release` (release candidate)
  - `stable` (last known-good, for rollback)
  - `dev` (integration)
  - `feature/<fe|be|lead>-<name>`
- Flow: team `feature/*` → team `dev` → team `main` (handover) → `SPACE` integration branch → `SPACE` `dev` → `release` → `main`/`stable`; the leader merges and tags releases in `SPACE`, then syncs `SPACE-Private`.
- 🟡 Milestone tags toward v1.0.0 (confirm with the leader): `v1.0.0-alpha.1` (scaffold + auth), `alpha.2` (sections/offerings/joins/My Schedule), `beta.1` (rooms/reservations/queue/overwrite/attendance), `rc.1` (petitions, APIs, reports, polish), **`v1.0.0` (Dec 21)**.
- **Every milestone/version ships with a report:** changes, **bug hunt**, **performance tests**, and **security guide updates** (for each new security feature: method name + file/function, in `SYSTEM-AND-SECURITY-GUIDE.md`, private repo only).
- Members clone into `C:\xampp\htdocs\`.
- **Local development is fully supported:** Google OAuth allows `http://localhost` redirect URIs; Calendar, Sheets, Brevo and Nager.Date are outgoing calls (internet needed, no public URL); reCAPTCHA needs `localhost` added as a domain. **Private LAN IPs (e.g., 192.168.x.x) are NOT allowed as OAuth redirect URIs**, so phones on Wi-Fi can't use Google sign-in via the laptop's IP; use a tunnel with an https URL (e.g., ngrok) or online hosting for a phone demo.
- OAuth consent screen: **External**, **Testing** mode, with all members and demo accounts listed as test users. Basic scopes only (openid, email, profile). Redirect URIs must match exactly.
- **Hosting for the demo:** phones must reach the site for Google sign-in callbacks, the shared links and any QR. Use one of: the laptop's LAN IP on the same Wi-Fi, a tunnel (e.g., ngrok), or online PHP hosting. ❓ Decide before Dec 21.
- **The database is MySQL everywhere, locally (XAMPP) and if hosted online.** The instructor requires MySQL, so pick a host that offers PHP 8 + MySQL. Do not switch to PostgreSQL or another DBMS. All DB settings come from `.env`, so moving from local to hosted only changes `.env` values, not code.

---

## 16. Suggested folder structure
```
/public            index.php (front controller), assets/ (css, js, img)
/app
  /Core            Database (Singleton), Router, Request, Response, Session, Cookie, Csrf
  /Middleware      Auth, Role, Csrf, RateLimit, Logger (Decorators)
  /Controllers     web + Api/V1 (one controller per module)
  /Routes          one routes file per module (auth.php, sections.php, rooms.php, reservations.php, attendance.php, petitions.php, admin.php, api.php …)
  /Models
  /Services        ReservationService, EnrollmentService, ScheduleService, PetitionService (Facades)
  /Patterns        Factory/, Builder/, State/, Observer/, Strategy/, Command/
  /Adapters        Contracts/ (interfaces), Google*/Brevo*/Nager* (real), Fake/ (offline fakes)
  /Views
/database          migrations/, seeds/ (generic placeholder data only)
/docs              api/ (contracts + Postman collection), erd/, screenshots/, design/, planning/
.env.example  .gitignore  composer.json  CLAUDE.md  README.md
```

---

## 17. How Claude chat and Claude Code work together ✅
**Claude chat** (in the leader's Claude Project) is the **planner and reviewer**: it writes numbered **Briefs** (stored with the reports in the leader's private repo). The **leader** pastes each brief into Claude Code and pastes Claude Code's **Report** back to Claude chat for review (accept → next brief, or a fix brief).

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
3. ~~Who sets room/day/time per offering~~ ✅ claiming teacher, section's batch adviser, Program Head, admin; plus admin Sheets/CSV import.
4. ~~Two teachers claiming the same offering~~ ✅ first claim wins; adviser/admin can reassign.
5. ~~Lecture/lab split~~ ✅ one claiming teacher, multiple slots (LEC/LAB), each with its own room/day/time.
6. ~~Batch adviser scope~~ ✅ per section: the adviser named on a section manages it (an adviser may hold several sections).
7. ~~Attendance~~ ✅ teacher takes attendance; the mayor may only scan QR codes when the teacher allows it; Present/Absent/Late/Excused.
8. ~~Email/password login~~ ✅ dropped (Google-only; dev login for local work).
9. **Milestone tag naming** — default as in §15.
10. **Demo hosting** method.
11. **Instructor's OK** on the direction (pending).

---

## 20. Anti-bottleneck rules (binding for everyone, every brief, every AI session)
These exist so that **integration never stalls**. Claude Code must follow them without being reminded.

**A. Contract first (front end never waits for back end)**
1. Before a module is coded, its **API contract** is written in `docs/api/contracts/<module>.md`: endpoint, method, request JSON, response JSON (success + error), status codes, required role. The Postman collection mirrors it.
2. Standard JSON envelope for every endpoint: `{ "ok": true, "data": …, "meta": {…} }` or `{ "ok": false, "error": { "code": "STRING_CODE", "message": "…", "fields": {…} } }`.
3. The front end builds against **mock JSON** in `public/assets/mock/<module>/*.json` (same shape as the contract) behind a single switch in `api.js` (`USE_MOCKS`). Switching to the real API must need no page changes.
4. Contract changes go through a PR that updates the contract file, the mock and the Postman collection together.

**B. Adapters always have a fake (nobody waits for Google, Brevo or the internet)**
1. Every external service has an **interface** in `app/Adapters/Contracts/` and two implementations: the **real** one and a **Fake** in `app/Adapters/Fake/`.
2. `.env` chooses per service: `CALENDAR_DRIVER=fake|google`, `SHEETS_DRIVER=fake|google`, `MAIL_DRIVER=fake|brevo`, `HOLIDAY_DRIVER=fake|nager`, `RECAPTCHA_DRIVER=fake|google`, `AUTH_DRIVER=dev|google`.
3. Fakes log what they would have done (e.g., `storage/logs/mail.log`) so features can be demonstrated offline.
4. Default for members' machines: **all fake**. Only the leader runs the real drivers until integration.

**C. Dev-only login (nobody needs Google credentials to work)**
1. When `APP_ENV=local` **and** `AUTH_DRIVER=dev`, the login page shows "Log in as a seeded test user" (one per role).
2. It must be **impossible in production**: the route is not registered unless both conditions are true, it refuses any non-local request (`REMOTE_ADDR` not 127.0.0.1/::1), and the app refuses to boot if `APP_ENV=production` with `AUTH_DRIVER=dev`. Record this in the security guide.

**D. One owner per shared thing (no edit wars)**
| Shared thing | Owner (repo) | Everyone else |
|---|---|---|
| Migrations, schema, seeds | **BE-1** (SPACE-BE) | Request changes via a PR comment or an issue; BE-1 writes the migration |
| Router core, middleware, API key system | **BE-2** (SPACE-BE) | Add routes only in their module's routes file |
| Base layout, design system, theme | **FE-1** (SPACE-FE) | Use the components; propose changes to FE-1 |
| `api.js`, shared JS components, mocks folder structure | **FE-2** (SPACE-FE) | Add mocks for their pages |
| Adapters, `.env.example`, `CLAUDE.md`, `composer.json`, root files, `public/index.php` | **L** (SPACE) | Ask L |
Migrations are **numbered and append-only** (`database/migrations/NNNN_description.sql`); never edit a migration that is already on `dev`; write a new one.

**E. Seed data early**
BE-1's first PR ships seed data (generic placeholders only): one term, a few sections across year levels including 3rd/4th-year pre-elective sections, subjects, offerings with meeting slots, rooms, and **one user per role** plus a regular and an irregular student. Everyone tests against the same seed. A single command or SQL file resets the database to the seed state.

**F. Small PRs, fast reviews**
1. One feature per branch; PRs should be small (ideally under ~400 changed lines). Rebase/merge `dev` into your branch before opening a PR.
2. **Peer review first, inside the team repo:** BE-1 ↔ BE-2 review each other's PRs in SPACE-BE; FE-1 ↔ FE-2 in SPACE-FE. The pair merges into its own `dev`, then into its own `main` when a piece is finished and tested (= **handover**).
3. L integrates handovers into SPACE at least **once a day** during the build (§22); a handover waiting more than 24 hours is escalated in the group chat.
4. A PR must pass the checklist: works locally on the seed data, no PHP warnings/console errors, role checks present, contract/mocks updated if the API changed, no secrets, no real section codes.

**G. Module boundaries (to avoid merge conflicts)**
Each module has its own controller(s), model(s), service, routes file, views folder and mocks folder. Cross-module calls go through **services**, never by reaching into another module's tables directly from a controller.

**H. Build-order dependencies are explicit**
Briefs state what they depend on. If a brief depends on unfinished work, it uses the contract + mock/fake and marks the integration point with `// INTEGRATION: <what to connect>` so L can find all of them (`grep -R "INTEGRATION:"`).

**I. Proposal before features**
No feature code is merged to `dev` before the instructor approves the proposal (Dec 3). Scaffold, setup, contracts, ERD and Figma are allowed before that.

**J. AI consistency**
Every AI session starts with this file (Claude Code loads it automatically). Members using another AI paste `docs/planning/SPACE-Master-Prompt-Short.md` **and** their block from `docs/planning/SPACE-Member-Prompts.md`. Code that ignores the folder structure, contracts or patterns is sent back in review.

**K. Integration checkpoints**
At the end of each milestone L runs the **minimum demo path** (§6) end to end on a fresh seed with real drivers where available, then writes the milestone report (changes, bug hunt, performance tests, security guide entries). Anything blocking the path is fixed before new features start.

**L. Communication**
Messages, handovers, requests and AI Reports follow `docs/planning/COMMUNICATION.md` (templates for updates, blockers, handovers, contract/schema/leader requests; every AI session ends with a §17 Report pasted into the PR).

---

## 21. Current status and next steps (update this section at every milestone)
**As of Nov 30, 2026 (planning chat closed):**
- ✅ Idea, name (**SPACE**), scope (IT Program), features, rules, stack, APIs, patterns, DB draft, API list, roles, team split, workflow: all in this file.
- ✅ Four repos set up with the same baseline and history: `SPACE` (hub) and `SPACE-Private` (branches `main`, `release`, `stable`, `dev`); `SPACE-FE` and `SPACE-BE` (branches `main`, `dev`). No application code yet.
- ✅ `docs/planning/`: role assignments, member prompts, short master prompt.
- 🔒 The leader's integration playbook, briefs, reports and planning-chat analysis are kept in the leader's private repo, not here.
- ⏳ Waiting: instructor's OK on the proposal (defense **Dec 3, 6 PM**); member names per slot.

**As of Dec 6, 2026 (back end finished):**
- ✅ Proposal defended Dec 3; instructor's must-haves added (§4.13).
- ✅ **Back end v1.0.0 complete** in `SPACE` `dev` (and `SPACE-BE` `dev`/`main`): 34 tables (`database/migrations/001–009`), 168 API routes (+ login, profile, demo and front-end page routes), all 10 patterns, adapters + Fakes for every outside service, Observer wiring, imports/exports, reports. ERD: `docs/erd/`; full SQL export: `database/space_db.sql`.
- ✅ Tests: 7 suites, 641 checks, all passing (`tests/`); 7,680-call fuzz with 0 server errors; call graph 0 unreachable functions; 99% of functions ran under coverage (`docs/WIRING.md`).
- ⏳ **Front end:** build every page from `docs/planning/FRONTEND-HANDOFF.md` against the real API (mocks only where needed). FE-2's paused work is on `SPACE-FE` `feature/fe-staff-mock-shell`.
- ⏳ L: Google Cloud / Brevo / reCAPTCHA accounts and keys for the real demo; demo hosting; documentation + screenshots; tag `v1.0.0` by Dec 21.

**Next steps (Nov 30 plan, kept for history):**
1. **Proposal (before Dec 3):** L makes slides 1–5 with Claude chat (name/members, purpose/objectives, description/users, tech stack, APIs); FE pair makes the Figma key screens (login, My Schedule, Vacant Room Finder, reservation with overwrite, attendance, one admin screen); BE-1 gathers the room list + posted schedule and drafts the ERD; BE-2 does the interview and collects proof of the problem.
2. **Accounts (L, in parallel):** Google Cloud project (External, Testing, test users; OAuth web client with `http://localhost/...` redirect URI; service account; Calendar + Sheets APIs; shared calendar shared with the service account), Brevo account with a verified sender, reCAPTCHA keys with `localhost`.
3. **Brief 00 — Scaffold** (L, in `SPACE`): folder structure, router core, JSON envelope, adapter interfaces + Fake adapters, dev-only login, base helpers, first migration + seed script, PR template. Both teams pull it from `SPACE` `dev` afterwards (§22).
4. **Contracts sprint:** each owner writes the API contracts for their module before coding (§20-A).
5. Build per `docs/planning/SPACE-Role-Assignments.md` §7, milestone by milestone (§15), with an integration checkpoint after each (§20-K).

---

## 22. Four-repo workflow (team repos → integration hub) ✅
| Repo | Who writes | Purpose |
|---|---|---|
| **`SPACE-FE`** | FE-1, FE-2 | Front-end work (pages, assets, mocks) |
| **`SPACE-BE`** | BE-1, BE-2 | Back-end work (schema, models, services, API) |
| **`SPACE`** | **L only** (members read/pull) | **Integration hub** and source of truth: `CLAUDE.md`, scaffold, adapters, integrated code, releases |
| **`SPACE-Private`** | L only | Same as `SPACE` + private files (§15) |

**All four repos share the same history and folder structure** (the team repos were created from the `SPACE` baseline). This is what makes integration a clean merge instead of copy-pasting. **Never re-initialize, squash-rewrite or force-push a team repo's `main`/`dev`.**

### Folder ownership (what each team repo may change)
| Path | SPACE-FE | SPACE-BE | SPACE (L) |
|---|---|---|---|
| `public/assets/**` (css, js, img, `mock/`) | ✅ | ❌ | ✅ |
| `app/Views/**` | ✅ | ❌ (BE may add a minimal view only to test an endpoint, in `app/Views/_dev/`) | ✅ |
| `app/Core/**`, `app/Middleware/**`, `app/Controllers/**`, `app/Routes/**`, `app/Models/**`, `app/Services/**`, `app/Patterns/**`, `app/Domain/**`, `app/Auth/**`, `config/**` | ❌ | ✅ | ✅ |
| `tests/**` (test suites and tools) | ❌ (front-end tests go in `tests/fe/` after asking L) | ✅ | ✅ |
| `storage/**` (logs, cache; git-ignored except `.gitkeep`) | ❌ | ❌ | ✅ |
| `database/**` (migrations, seeds) | ❌ | ✅ (BE-1) | ✅ |
| `docs/api/**` (contracts, Postman) | comment/request only | ✅ | ✅ |
| `docs/erd/**` | ❌ | ✅ | ✅ |
| `docs/screenshots/**`, Figma links in `docs/design/` | ✅ | ❌ | ✅ |
| `app/Adapters/**`, `public/index.php`, `composer.json`, `.env.example`, `.gitignore`, `.github/**`, `CLAUDE.md`, `README.md`, `docs/planning/**` | ❌ | ❌ | ✅ **L only** |

If a team needs a change in an L-only file (a new Composer package, an `.env` key, a rule change), it asks L; L changes it in `SPACE` and the team pulls it. Edits to L-only files inside a team repo are **dropped at integration**.

### Downstream: teams pull from SPACE (one-time setup, then often)
```
git remote add upstream https://github.com/jblloydg/SPACE.git
git fetch upstream
git checkout dev
git merge upstream/dev      # at least daily, and whenever L announces an integration
```
This is how teams receive the scaffold, `CLAUDE.md` updates, adapters, contracts and the **other team's integrated work**.

### Upstream: handover to L
1. Work on `feature/<slot>-<name>` → PR into the team's `dev` → partner review → merge.
2. When a piece is finished and tested on the seed data with fakes, merge team `dev` → team `main`.
3. Post a **handover note** in the group chat using the `[HANDOVER]` template in `docs/planning/COMMUNICATION.md`.

### Integration by L
L integrates handovers into `SPACE` (back end first, then front end), runs the minimum demo path (§6) and announces when done; teams then merge `upstream/dev`. The detailed integration procedure is kept in the leader's private repo.

### Contracts across repos (so the front end never waits)
- The back-end owner writes the contract in `SPACE-BE` `docs/api/contracts/` and hands it over **as soon as it is agreed, before coding** (a contract-only handover is fine and encouraged).
- L merges it into `SPACE` `dev` the same day; `SPACE-FE` pulls it and builds mocks from it.
- The front end requests contract changes from the back-end owner (issue or group chat), never by editing the contract itself.

### Front-end pages (Dec 6)
The back end serves the front end's pages from view files: `app/Views/pages/<area>/<page>.php` appears at `/<area>/<page>` (`dashboard.php` at `/<area>`), where area = `student`, `mayor`, `faculty`, `adviser`, `program-head`, `admin` (role-checked) or `app` (any logged-in user). The layout is `app/Views/layout/app.php` (FE-1). So the front end never edits routes (`app/Controllers/Web/PageController.php`, `app/Routes/web/pages.php`). Details: `docs/planning/FRONTEND-HANDOFF.md` §2.

### Branches in the team repos
`main` (handed-over, tested work) · `dev` (team integration) · `feature/<fe|be>-<name>`. `release`/`stable` exist only in `SPACE` and `SPACE-Private`.
