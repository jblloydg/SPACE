# Defense notes — BE-2 (Rooms, Reservations, Middleware, API)

Short explanations you can say out loud, each pointing at the file to show.
BE-1's patterns (Singleton, Factory Method, Builder, sessions, cookies) are in `DEFENSE_NOTES.md`.

---

## 1. Decorator — `app/Middleware/*` + `Pipeline.php`

**Problem:** every API endpoint needs the same checks (logging, rate limit, API key, login, role, CSRF).
Copying them into 30 controllers would be error-prone; forgetting one is a security hole.
**Pattern:** each check is a small class that *wraps* the next handler and has the same interface
(`Handler::handle()`). `Pipeline::build()` stacks them around `ControllerHandler`:

```
Logger( RateLimit( ApiKey( Auth( Role( Csrf( ControllerHandler ))))))
```

Each layer can stop the request (throw 401/403/429) or let it through. The router only calls
`Pipeline::build(...)->handle()`.

`HousekeepingMiddleware` (between Logger and RateLimit) runs `HousekeepingService::run()` at most once a minute:
past bookings → COMPLETED, old queue entries → EXPIRED, expired locks / rate-limit rows / remember-me tokens deleted.
That is how statuses stay true without a cron job on XAMPP.

**Benefit:** adding a check (say, maintenance mode) = one new class + one line in `Pipeline`, no controller edits.

---

## 2. Facade — `app/Services/ReservationService.php` (also `PetitionService`)

**Problem:** booking a room touches many parts: validation, the 15-minute grid, blocked dates,
locks, three conflict checks, the state machine, the queue, notifications and the audit log.
**Pattern:** controllers call **one** method, `ReservationService::create($user, $input)`, and the facade runs:

validate → `SELECT … FOR UPDATE` on the room → lock check → conflict checks → save → notify → audit log.

Show the comment at the top of the file — it lists the steps in order.

---

## 3. Adapter — `app/Adapters/*` (leader)

External services sit behind **our own interfaces** (`app/Adapters/Contracts/`), so the rest of the code never
knows which company is behind them:

| Interface | Real adapter | Fake (offline) | `.env` switch |
|---|---|---|---|
| `MailAdapter::send()` | `Brevo/BrevoMailAdapter` (POST `/smtp/email`) | `Fake/FakeMailAdapter` → `storage/logs/mail.log` | `MAIL_DRIVER=fake\|brevo` |
| `CalendarAdapter::upsertEvent()/deleteEvent()` | `Google/GoogleCalendarAdapter` (service account, one shared calendar) | `Fake/FakeCalendarAdapter` → `storage/fake-calendar.json` | `CALENDAR_DRIVER=fake\|google` |
| `SheetsAdapter::readRows()/writeRows()` | `Google/GoogleSheetsAdapter` | `Fake/FakeSheetsAdapter` → `storage/fake-sheets/` | `SHEETS_DRIVER=fake\|google` |
| `HolidayAdapter::holidays()` | `Nager/NagerHolidayAdapter` | `Fake/FakeHolidayAdapter` (9 PH holidays) | `HOLIDAY_DRIVER=fake\|nager` |
| `CaptchaAdapter::verify()` | `Google/GoogleRecaptchaAdapter` | `Fake/FakeCaptchaAdapter` (refuses the token `fail`) | `RECAPTCHA_DRIVER=fake\|google` |

`Adapters::mail()` (and `calendar()`, …) reads the switch and returns the right object — a small **factory** in
front of the Adapter. The Google adapters sign their own service-account token (RS256 JWT with `openssl_sign`),
so no Google SDK is needed. **If Google or Brevo is down, bookings still save**: the outside calls run after the
database commit and failures are written to `storage/logs/integrations.log` (proved by `tests/real_drivers_test.php`).

---

## 4. Strategy — `app/Patterns/Strategy/`

Three families, each "same question, different rules":

| Family | Files | Question it answers |
|---|---|---|
| Reservation types | `ReservationType/` — `MakeUpClass`, `SpecialClass`, `Defense`, `ReviewSession`, `OrgActivity` | Who may book this type? Does it need approval? Which conflict checks apply? |
| Conflict checks | `ConflictCheck/` — `RoomIsFree`, `TeacherIsFree`, `SectionIsFree` | Is the room / teacher / section free? |
| Best slot | `BestSlot/MostPetitionersFit` | Which time fits most petitioners? |

Class-related types (make-up, special) extend `ClassRelatedType` and add the teacher and section checks;
the others check only the room. `ReservationTypes::get('DEFENSE')` picks the strategy.

**Likely question:** "Why not an `if/else` on type?" — the rules per type live in one class each; a new type
is a new class, and the service code never changes.

---

## 5. State — `app/Patterns/State/Reservation/`, `State/Petition/`

**Reservation:** `Pending → Approved / Rejected → Completed`, or `Cancelled / Overwritten`.
`PendingState` allows approve/reject/cancel; `ApprovedState` allows cancel/overwrite/complete;
`FinalState` allows nothing. A wrong move returns `409 INVALID_STATUS_CHANGE`.

**Petition:** `Open → Threshold Reached → Opened → Faculty Assigned → Scheduled → Closed`
(or `Cancelled – low demand`). Each state class says which actions are allowed (`sign`, `open`, `claim`,
`confirmClaim`, `schedule`, `close`).

**Benefit:** the rules for "what can happen next" are in one small class per status, not scattered `if`s.

---

## 6. Command — `app/Patterns/Command/OverwriteCommand.php`

**Problem:** an overwrite must be recorded, shown as a chain, and **undoable**.
**Pattern:** the overwrite is an object with `execute()` and `undo()`, stored as a row in `overwrites`
(who, what, previous overwrite in the chain, status ACTIVE/UNDONE).

- `execute()` — marks the old booking OVERWRITTEN, creates the new one ("Scheduled · name"), links the chain.
- `undo()` — gives the slot back to the previous holder ("Reserved · name"), marks the row UNDONE.
  A request that was still PENDING when it was overwritten comes back as PENDING (undo never skips the approval);
  in a chain, the slot goes back to the previous Scheduled person, who is notified.

**Rules to say:** no approval needed (teachers are trusted); an overwrite cannot be overwritten directly — you
request on the latest one (`CHAIN_NOT_LAST`); **only the Scheduled or the Reserved person can undo — the Program
Head cannot change it and is not notified** (group decision, Dec 5).

---

## 7. Observer — `app/Patterns/Observer/` (leader)

One event, many listeners. Services **publish** an event; they don't know who listens.

- `EventBus::publish('notification', …)` ← `NotificationService::notify()` (every join, claim, booking, overwrite, petition change)
  → `InAppNotificationObserver` (the bell) and `EmailNotificationObserver` (Brevo; only if the admin setting
  `email_notifications` is on).
- `EventBus::publish('reservation.changed', ['ids' => …])` ← `ReservationService`, `QueueService`, `OverwriteCommand`,
  `BlockedDateService` → `CalendarSyncObserver` puts approved bookings on the shared calendar and removes cancelled ones.
- `EventBus::publish('petition.changed', ['id' => …])` ← `PetitionService` → `CalendarSyncObserver` (weekly class events).
- Outside observers are wrapped in `BestEffort`: an error is logged, never shown to the user, and the
  booking is not rolled back. `Database::afterCommit()` delays the email/calendar call until the save is final.
- Missed calendar updates are retried by `CalendarSyncService::reconcile()` once a minute (housekeeping).

---

## 8. Concurrency — "first come, first served" (§4.10)

Three layers, each catches what the one before might miss:

1. **Visible lock** — `LockService::take()` writes a `slot_locks` row ("[Name] is reserving this room…") that
   expires after `slot_lock_seconds` (90 s) so an abandoned attempt never blocks a slot forever. Others get
   `423 LOCKED` with who holds it and the seconds left.
2. **Transaction lock** — every booking runs in an InnoDB transaction that starts with
   `SELECT id FROM rooms WHERE id = ? FOR UPDATE`. Two requests at the same instant: the second waits until
   the first commits, then sees the new booking and gets `409 BOOKING_CONFLICT`.
3. **Database guarantee** — a unique generated column `reservations.active_slot` (room + date + start, only for
   APPROVED rows) makes two active bookings of the same slot impossible even if code had a bug.

Queue order: `reservation_queue.created_at` has millisecond precision; when a slot frees up, `QueueService::promote()`
gives it to the first WAITING entry.

Test: `tests/be2_scheduling_test.php` fires parallel requests and checks exactly one wins.

---

## 9. API keys — `app/Services/ApiKeyService.php`, `app/Middleware/ApiKeyMiddleware.php`

- Key format `space_<random>`; shown **once** on creation; only the SHA-256 hash is stored (`api_keys.key_hash`).
- Sent as header `X-API-Key`. Scopes like `rooms:read`, `reservations:write`, `reports:*`, `*`.
  `RoleMiddleware` checks the scope (`403 SCOPE_MISSING`) on top of the creator's role.
- API-key requests skip CSRF (no browser cookie is involved, so CSRF cannot happen).
- Revoke = immediate; `last_used_at` is updated; per-key rate limit (`429`).

---

## 10. Business rules quick reference (BE-2)

- **Class on/off toggle:** a teacher turns a class off for one date or WEEKLY (rest of the term). Turning it back on
  when someone booked the room meanwhile puts the teacher in the queue as the schedule owner (named in the queue); the
  class shows `WAITING_ROOM` and comes back by itself when the room frees up (`QueueService::promote()`).
- **Room used ≠ scheduled room:** the class is recorded as MOVED there for that date (`AttendanceService::syncClassRoom()`);
  the old room goes to the queue. Deleting the session or changing the room used takes it back.
- **Weekly edits:** room, teacher and section must be free every week (`MeetingSlotService::assertWeeklyFree()`);
  students are told; dates already booked in the new room wait in the queue.

- **Time grid:** 15-minute steps, 07:00–22:00 (settings). Booking rules: lead time 30 min, max 300 min.
- **Approval needed:** a global admin switch `booking_approval_required`. On: SPECIAL, DEFENSE, ORG (setting
  `booking_approval_types`) wait for the Program Head; others go straight to Approved. Off: every type is booked
  straight away; the type and purpose are just the reason. Only a signed-in admin account can flip it
  (`SettingsController::update()` refuses it from an API key; `ReservationType::needsApproval()` reads it).
- **Release:** anonymous, no notification; public sees the room free, the section sees "There's no class in this hour".
  Program Head/Admin can see who (instructor's rule).
- **Moved / online class:** teacher posts a room/time change or a Google Meet link for one date; students notified.
- **Attendance room used:** required; "Others…" allowed (counted as *Others* in reports). If the room is not the
  class's own and someone holds it, it is auto-overwritten (holder notified, undo possible); attendance is saved either way.
- **QR attendance:** each student has one account QR (`SPACE-QR:<token>`). The teacher scans, or opens scanning for the
  mayor (`TEACHER_MAYOR`); the mayor only scans, never sees the list. Late after `qr_late_after_minutes`.
- **Blocked dates:** holidays (Nager.Date + manual) block booking; a suspension cancels affected bookings and notifies.
- **Reports:** daily who-is-teaching (online/no-class), faculty activity per month, teaching load with student counts,
  room usage — all with chart-ready `series`.
- **Delete = hide** (`deleted_at`) for rooms, subjects, blocked dates, announcements.

---

## 11. How we know every function is connected (and runs)

- **Static proof** — `tests/tools/callgraph.php` builds a call graph from the real entry points
  (`public/index.php` → `config/routes.php` → every route → controller → services / patterns / models)
  and the CLI scripts. Result: 806 functions, 193 routes, **0 unreachable**, 0 calls to missing functions.
- **Run-time proof** — with code coverage (pcov), the seven test suites + a 7,680-call sweep of every route ×
  every role × bad input ran **800 of 806 functions (99%)**. The 6 that did not run are explained in
  `docs/WIRING.md` (a real Google login, constant-only helpers, Singleton guards).
- **The map** — `docs/WIRING.md` lists every route with the services/patterns it calls and the tables it reaches.
- **The State diagrams as a test** — `tests/state_machine_test.php` prints every state × every action
  (next status or refused), for reservations and petitions.
