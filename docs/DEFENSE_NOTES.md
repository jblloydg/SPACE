# Defense notes — BE-1 (Database & Core)

Short explanations you can say out loud, each pointing at the file to show.

---

## 1. Singleton — `app/Core/Database.php`

**Problem:** every model needs a database connection; opening a new PDO connection for every query is slow
and can hit MySQL's connection limit.
**Pattern:** guarantee exactly one `Database` object per request, reachable everywhere.

Show these three lines:
1. `private static ?Database $instance = null;` — holds the only copy
2. `private function __construct()` — nobody outside can write `new Database()`
3. `public static function getInstance()` — creates it the first time, returns the same one afterwards

Extra: `__clone()` is private and `__wakeup()` throws, so no second copy via `clone` or `unserialize`.

**Likely question:** "Isn't a Singleton a global variable?" — It's a controlled one: created lazily, only once,
and the connection settings (exceptions on, real prepared statements, utf8mb4, Manila time zone) live in one place.

---

## 2. Factory Method — `app/Domain/UserFactory.php`

**Problem:** the database stores role *codes* ("FACULTY"), but the code needs role *objects* with behaviour
(`permissions()`, `dashboard()`). Without a factory, every place that loads a user needs its own `switch`.
**Pattern:** one method — `createRole($code)` — decides which concrete class to create and returns the
abstract type `Role`. Callers never write `new FacultyRole()`.

Show: `ROLE_CLASSES` map → `createRole()` → used in `make()` for every code the user has.
Roles inherit: `MayorRole extends StudentRole` (adds `joins.confirm`), `BatchAdviserRole extends FacultyRole`.

**Benefit:** adding a role = one new class + one line in the map; no controller changes.
**If asked "is this the textbook Factory Method?":** it's the *parameterized* factory method variant the
Gang-of-Four book describes — one creator method whose parameter selects the product.

---

## 3. Builder — `app/Services/ScheduleBuilder.php` (+ `Schedule.php`, `ScheduleDirector.php`)

**Problem:** a student's schedule comes from four sources in a fixed order — enrollments → meeting slots →
releases → overwrites — and sometimes we want the weekly pattern, sometimes a concrete week. One function
with many flags is hard to read and test.
**Pattern:** build the product step by step with chainable methods, then `build()`.

```php
(new ScheduleBuilder())->forStudent(7)->forTerm(null)->forWeekOf('2026-12-07')
    ->withEnrollments()->withMeetingSlots()->applyReleases()->applyOverwrites()->build();
```
- **Builder** = `ScheduleBuilder` (the steps) · **Product** = `Schedule` (read-only result) ·
  **Director** = `ScheduleDirector` (the two standard recipes: term view, week view).
- `build()` refuses to run if required steps are missing (throws `LogicException`).

---

## 4. Sessions — `app/Core/Session.php`

- Data lives **on the server**; the browser only holds a random session ID cookie (`SPACESESSID`).
- **Setting:** `Session::login($id, $role)`, `flash()`, `saveFormProgress()`, `set()`.
- **Retrieving:** `userId()`, `activeRole()`, `getFlash()` (read once, then deleted), `getFormProgress()`.
- **Security:**
  - `session_regenerate_id(true)` on login → defeats *session fixation*.
  - Cookie flags `HttpOnly` (JS can't steal it), `SameSite=Lax` (not sent on cross-site POSTs),
    `Secure` on HTTPS; `use_strict_mode` rejects IDs the server never issued.
  - Idle timeout (`SESSION_IDLE_MINUTES`).
  - Why **Lax** and not Strict: Strict would drop the cookie on the redirect back from Google, breaking login.
- **Demo:** log in → `/profile` (2-step form; step 1 is kept in the session) → `/demo/state` shows the session
  contents next to the cookies.

## 5. Cookies — `app/Core/Cookie.php`

| Cookie | Holds | Lifetime |
|---|---|---|
| `space_remember` | `selector:validator` remember-me token | 30 days |
| `space_theme` | light / dark / system | 1 year |
| `space_view` | week / day / list | 1 year |
| `space_rooms_seen` | last 5 room IDs (JSON) | 30 days |

- **Setting:** `Cookie::set()` → `setcookie()` sends a `Set-Cookie` header.
- **Storing:** the browser keeps it and sends it back on every request.
- **Retrieving:** `Cookie::get()` reads `$_COOKIE` — and every getter **validates** (an edited theme
  `<script>` falls back to `system`), because users can change cookies.

**Remember me (selector/validator)** — `app/Services/RememberMeService.php`:
cookie = `selector:validator`; DB (`remember_tokens`) = selector + **SHA-256 hash** of validator.
Login from cookie compares with `hash_equals` (constant time), then **rotates** the token.
Wrong validator for a real selector = possible theft → all of that user's tokens are deleted.
(The test suite proves an old, replayed cookie is rejected.)

**Session vs cookie in one line:** session = server memory for this visit; cookie = small note the browser keeps.

## 6. CSRF — `app/Core/Csrf.php`
Random 256-bit token in the session; every form has it as a hidden field, API calls send `X-CSRF-Token`.
`Router` checks it on every POST/PUT/PATCH/DELETE with `hash_equals`. A malicious site can make your browser
send the cookie, but it cannot read our page to learn the token.

## 7. Validation and SQL injection
- `app/Core/Validator.php`: every input re-checked on the server (required, int, date, time, in, regex,
  exists, unique…). Only fields listed in the rules are kept → no mass assignment.
- Every query uses `?` placeholders with `PDO::ATTR_EMULATE_PREPARES => false` (real server-side prepared
  statements). Table/column names can't be placeholders, so they only come from whitelists in the models.
- Output in views goes through `e()` (`htmlspecialchars`) → no XSS.

## 8. Google login — `app/Services/LoginService.php`, `app/Auth/GoogleAuthAdapter.php`
1. Random `state` saved in the session, user sent to Google.
2. Callback: `state` must match (OAuth CSRF defence), then **our server** exchanges the code with Google over HTTPS.
3. **Domain enforced on the server:** email verified + ends with `@domain` + Google Workspace `hd` = domain.
   (The `hd` hint in the Google URL is only cosmetic — anyone can remove it.)
4. Find by Google ID → else by pre-registered email (admin-created staff) → else create as Student.
5. `Session::login()` (new session ID), optional remember-me, audit log entry.

---

## 9. Database design — talking points (show `docs/erd/erd_core.png`)

- **3NF, InnoDB everywhere** (foreign keys + transactions). 28 tables; BE-1 owns 17.
- **Many-to-many with junction tables:** `user_roles` (users↔roles), `enrollments` (students↔offerings).
- **1-to-1:** `student_profiles` shares its primary key with `users` (only students have one).
- **Offering = Section × Subject**, `UNIQUE(section_id, subject_id)`. `teacher_id` NULL = unclaimed.
- **Rules enforced by the database itself, not only PHP:**
  - `chk_sections_pe`: 1st/2nd year ⇒ no pre-elective; 3rd/4th ⇒ required.
  - `chk_join_requests_target`: REGULAR has `section_id` only; IRREGULAR has `offering_id` only.
  - `UNIQUE(term_id, code)` on sections; `UNIQUE(student_id)` on profiles.
  - **Only one active term:** generated column `active_marker = IF(is_active,1,NULL)` + UNIQUE index
    (unique indexes allow many NULLs but only one `1`).
  - `chk_meeting_slots_time`, `chk_terms_dates`: end after start.
- **First claim wins without race conditions:**
  `UPDATE offerings SET teacher_id=? WHERE id=? AND teacher_id IS NULL` → InnoDB row lock; the second
  teacher's UPDATE changes 0 rows → 409. The test fires two claims at the same instant to prove it.
- **Double-confirm protection:** `SELECT … FOR UPDATE` on the join request inside a transaction.
- **Soft deletes where history matters:** enrollments → `REMOVED`, users → `DISABLED`. Attendance stays valid.
- **ON DELETE choices:** `CASCADE` for owned children (records of a session, roles of a user),
  `SET NULL` for "who did it" columns, `RESTRICT` for anything with history (can't delete a term that has
  sections → API answers 409).
- **Audit trail:** `audit_logs` written inside the same transaction as the change, so a log exists if and only
  if the change happened. `details` is JSON (before/after, reason).
- **Indexes** on every foreign key and on the common filters (`status`, `(room_id, day_of_week)`).

## 10. Business rules quick reference

| Action | Allowed |
|---|---|
| Confirm/reject join | batch adviser of section, assigned teacher, section mayor, admin — never own request |
| Remove from class | batch adviser of section, assigned teacher, admin — **not the mayor** |
| Claim | any Faculty; first wins |
| Reassign teacher | adviser of section, admin |
| Take attendance | assigned teacher only |
| Personal conflict check on join | none (by design); overlaps only shown in the schedule |

**Active role vs permissions:** a user can hold several roles. By default checks use *all* roles held and the
active role only chooses the dashboard. Set `STRICT_ACTIVE_ROLE=true` to make checks use only the active role.
