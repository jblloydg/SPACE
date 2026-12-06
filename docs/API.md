# SPACE REST API v1

Base URL: `/api/v1` · JSON in, JSON out. Full per-module contracts with real example responses:
[`docs/api/contracts/`](api/contracts/) (start with [`_conventions.md`](api/contracts/_conventions.md)).
Postman: [`docs/api/SPACE.postman_collection.json`](api/SPACE.postman_collection.json).

- Success: `{"ok": true, "data": ..., "meta": {"page","per_page","total","total_pages"}}`
- Error: `{"ok": false, "error": {"code": "VALIDATION_FAILED", "message": "...", "fields": {"field": ["..."]}}}`
- Codes: 200 OK, 201 Created, 204 No Content, 401 `UNAUTHENTICATED`, 403 `FORBIDDEN` / `CSRF_INVALID` / `SCOPE_MISSING`,
  404 `NOT_FOUND`, 405, 409 `CONFLICT` (+ specific codes such as `BOOKING_CONFLICT`), 422 `VALIDATION_FAILED`,
  423 `LOCKED` (someone else holds the slot lock), 429 `RATE_LIMITED`, 502 `HOLIDAY_SERVICE_DOWN` / `SHEETS_SERVICE_DOWN` / `MAIL_SERVICE_DOWN` (an outside service failed; nothing was changed).
- **Auth:** a logged-in session (browser) **or** header `X-API-Key: space_…` (scoped keys made by the Admin).
- **CSRF (session only):** call `GET /me` once, then send its `csrf_token` as header `X-CSRF-Token` on every POST/PUT/PATCH/DELETE. API-key requests skip CSRF.
- Lists accept `?page=&per_page=` (max 100) and `?q=` search, plus the filters listed.
- `PUT` and `PATCH` are partial: only the fields you send are validated and changed.
- Times are on the 15-minute grid, 07:00–22:00 by default (settings `schedule_day_start` / `schedule_day_end`).
- DELETE hides rows (`deleted_at`); nothing is really deleted.

## Me
| Method | Path | Notes |
|---|---|---|
| GET | /me | user, roles, active role, csrf_token, cookie preferences, Student ID format |
| PUT | /me/profile | `last_name, first_name, middle_name, no_middle_name, suffix` (+ `student_id, year_level, pre_elective_id` for students) |
| POST | /me/active-role | `{"role":"FACULTY"}` |
| GET/PUT | /me/preferences | `{"theme":"light|dark|system","view":"week|day|list"}` (cookies) |
| POST | /me/recent-rooms | `{"room_id":3}` (cookie, last 5) |
| GET | /me/schedule | same as students/{me}/schedule |
| GET | /me/qr | my account QR (`SPACE-QR:<token>`, + SVG when the QR library is installed) |
| POST | /me/qr/reset | new token; the old QR stops working |

## Academic structure
| Resource | Read | Write |
|---|---|---|
| /terms (+ POST /terms/{id}/activate) | everyone | Program Head, Admin |
| /pre-electives | everyone | Program Head, Admin |
| /subjects `?year_level&semester&pre_elective_id&is_active` | everyone | Program Head, Admin |
| /sections `?term_id&year_level&pre_elective_id&adviser_id` | everyone | Batch Adviser (own sections), Program Head, Admin |
| GET /sections/preview-code `?year_level&pre_elective_id&letter` | everyone | — |
| /offerings `?term_id&section_id&teacher_id&unclaimed=1&mine=1` | everyone | Adviser of the section, Program Head, Admin |
| /meeting-slots `?offering_id&room_id&day_of_week&section_id` | everyone | Claiming teacher, adviser of the section, Program Head, Admin. Room, teacher and section must be free every week (409 `WEEKLY_CONFLICT`). A change tells the students; dates already booked in the new room wait in the queue (`effects.queued_dates`) |

Section code: left empty → generated (`IT1X`, `ITBAN3X`); typed → kept (uppercased). Unique per term.

### Claims
| POST | Who | Effect |
|---|---|---|
| /offerings/{id}/claim | Faculty | first claim wins; loser gets 409 |
| /offerings/{id}/unclaim | the claiming teacher | only before any attendance |
| /offerings/{id}/reassign `{"teacher_id": 5|null, "reason"}` | Adviser of the section, Admin | new teacher must have Faculty role |

## Joining
| Method | Path | Who |
|---|---|---|
| GET | /join-requests `?status&request_type&section_id&offering_id&term_id&student_id` | scoped: own requests, + sections you advise / are mayor of / teach in; Program Head & Admin see all. Each row has `can_decide`. |
| POST | /join-requests | Student: `{"request_type":"REGULAR","section_id":1}` or `{"request_type":"IRREGULAR","offering_id":4}`, optional `message` |
| PUT | /join-requests/{id} | owner edits `message` while pending |
| DELETE | /join-requests/{id} | owner cancels while pending |
| POST | /join-requests/{id}/confirm `{"note"}` | Batch adviser of the section, assigned teacher, section mayor, Admin — never your own request |
| POST | /join-requests/{id}/reject `{"note"}` | same as confirm |

Confirm REGULAR → enrolled in every offering of the section. IRREGULAR → that offering only.
No personal schedule-conflict check (overlaps are only reported in the schedule's `overlaps` list).

## Enrollments (class lists)
| Method | Path | Who |
|---|---|---|
| GET | /enrollments `?offering_id&section_id&term_id&status&student_id` | scoped like join requests |
| POST | /enrollments `{"student_id","offering_id"}` | Adviser of the section, Admin (direct add) |
| PUT | /enrollments/{id} `{"status":"REMOVED","removal_reason"}` or `{"status":"ACTIVE"}` | remove: adviser/teacher; reinstate: adviser/admin |
| DELETE | /enrollments/{id}`?reason=` | **Batch adviser or assigned teacher only — not the mayor** (soft delete) |

## Attendance
| Method | Path | Who |
|---|---|---|
| GET | /attendance-sessions `?offering_id&section_id&session_date&status` | teacher (own), adviser (own sections), Program Head/Admin |
| POST | /attendance-sessions `{"offering_id","session_date","start_time","end_time?","room_id" or "room_other","meeting_slot_id?","topic?","default_status?"}` | assigned teacher only; pre-fills a record per enrolled student. **Room used** is required; if it is not where the class is that day, the class is recorded as **MOVED** there for that date (old room freed); if someone else holds the room used, it is auto-overwritten (holder notified). `meeting_slot_id` is found by itself when left out |
| GET | /attendance-sessions/room-suggestion `?offering_id&date&start_time` | the room the schedule expects (pre-fills the picker) |
| PUT | /attendance-sessions/{id}/qr-mode `{"mode":"OFF|TEACHER|TEACHER_MAYOR"}` | assigned teacher; mayor can scan only in TEACHER_MAYOR |
| POST | /attendance-sessions/{id}/scan `{"qr":"SPACE-QR:…"}` | teacher, or the section mayor when opened for them (no list access) |
| GET | /attendance-sessions/qr-open | mayor: sessions open for scanning |
| PUT | /attendance-sessions/{id} `{"status":"CLOSED"}` etc. | assigned teacher (closed = locked) |
| POST | /attendance-sessions/{id}/records `{"records":[{"student_id":7,"status":"LATE","remarks":"10 min"}]}` | assigned teacher |
| GET | /attendance-records `?session_id&offering_id&student_id&status` | students: own rows only |
| POST/PUT/DELETE | /attendance-records[/{id}] | assigned teacher, session must be OPEN |

Statuses: `PRESENT, ABSENT, LATE, EXCUSED`.

## Schedules
`GET /students/{id}/schedule?term_id=&week_of=YYYY-MM-DD` — the student themself, or Faculty and up.
`GET /faculty/{id}/schedule`, `GET /me/timetable` — teacher timetables.
Without `week_of`: weekly pattern. With it: that Monday–Sunday, entries marked `SCHEDULED`, `RELEASED`,
`MOVED`, `ONLINE` (with `meet_link`), `OVERWRITTEN`, `BLOCKED`, plus `time_status` PAST / NOW / NEXT / LATER
(past classes gray, the next one highlighted).

## Users & admin
| Method | Path | Who |
|---|---|---|
| GET | /users `?role&status&year_level&q` | Faculty and up |
| GET | /users/{id} | self, Faculty and up |
| POST | /users `{"email","roles":[...],"last_name"...}` | Admin (pre-register; email must be school domain) |
| PUT | /users/{id} | Admin (names, `status`) |
| DELETE | /users/{id} | Admin — disables, keeps history |
| PUT | /users/{id}/roles `{"roles":["FACULTY","BATCH_ADVISER"]}` | Admin |
| GET/PUT | /settings | read: everyone; write: Admin (`student_id_pattern`, `student_id_example`, `default_signup_role`, scheduling keys). `booking_approval_required` `1`/`0`: do defense / special class / org activity bookings wait for the Program Head? Only a signed-in admin account can change it (not an API key). `GET /reservations/types` shows `meta.approval_required` and `needs_approval` per type |
| GET | /audit-logs `?action&entity_type&entity_id&actor_id` | Program Head, Admin |


## Rooms (BE-2)
| Method | Path | Who |
|---|---|---|
| GET | /rooms `?q&room_type&is_active&include_hidden` | everyone |
| GET | /rooms/vacant `?at=2026-12-07T08:00&duration=90&capacity=&room_type=` | everyone — Vacant Room Finder |
| GET | /rooms/{id}/schedule `?date&days=1|7` | everyone — classes, reservations, releases (anonymous) |
| POST/PUT/DELETE | /rooms[/{id}], /rooms/{id}/photos | Admin (DELETE hides) |

## Reservations, queue, overwrite, locks (BE-2)
| Method | Path | Who |
|---|---|---|
| GET | /reservations/types | everyone — the 5 types and their rules |
| POST | /reservations/check | dry run: `conflicts`, `suggestions`, `can_queue`, `can_overwrite` |
| GET/POST | /reservations | Faculty, Mayor (review/org types), Program Head, Admin |
| PUT/DELETE | /reservations/{id} | requester (purpose) / cancel |
| POST | /reservations/{id}/approve, /reject | Program Head, Admin |
| POST | /reservations/{id}/cancel `{"reason"}` | requester, Admin — first in queue is promoted |
| POST | /reservations/{id}/queue, /queue, GET/DELETE /queue[/{id}] | queue for a taken slot (first in line wins) |
| POST | /reservations/{id}/overwrite `{"reason"}` | Faculty — no approval; chain kept |
| GET | /overwrites[/{id}] | chain: original → overwritten by → … |
| POST | /overwrites/{id}/undo | only the Scheduled or the Reserved person — **not the Program Head** |
| GET/POST/DELETE | /slot-locks[/status] | "[Name] is reserving this room…" (expires in `slot_lock_seconds`) |

## Class dates (BE-2)
| Method | Path | Who |
|---|---|---|
| POST | /meeting-slots/{id}/release `{"date","scope":"DATE|WEEKLY"}` | claiming teacher — class **off** (WEEKLY = rest of the term); anonymous, no notification |
| DELETE | /meeting-slots/{id}/release `?date=&scope=DATE|WEEKLY` | class back **on**; dates whose room was booked meanwhile → `QUEUED` (schedule owner waits in the queue, class returns by itself) |
| POST | /meeting-slots/{id}/changes `{"date","change_type":"MOVED|ONLINE","room_id?","start_time?","meet_link?"}` | claiming teacher; students notified |
| POST | /meeting-slots/{id}/overwrite `{"date","reason"}` | another teacher takes that one date |
| GET/DELETE | /slot-changes[/{id}], GET /slot-releases | teacher; Program Head/Admin see release details (instructor rule) |

## Blocked dates (BE-2)
`/blocked-dates` CRUD — read: everyone; write: Admin. `type`: HOLIDAY, SUSPENSION, ADMIN. A suspension cancels
the affected bookings and notifies their owners.

## Reports (BE-2) — Program Head, Admin
`/reports/summary`, `/reports/daily?date=` (who teaches today, no-class, online), `/reports/faculty-activity?month=`,
`/reports/teaching-load` (subjects per faculty with student counts), `/reports/room-usage?date_from&date_to`
(includes "Others" rooms), `/faculty/{id}/load`. Every report returns chart-ready `series`.

## Petitions, announcements, approvals (BE-2)
| Method | Path | Who |
|---|---|---|
| GET | /petitions, /petitions/{id}, /petitions/demand, /petitions/{id}/demand | everyone (demand: count + best slot) |
| POST | /petitions, /petitions/{id}/sign (DELETE = unsign) | Student, with availability |
| POST | /petitions/{id}/open, /confirm-claim, /schedule, /close, /cancel | Program Head |
| POST | /petitions/{id}/claim | Faculty (first claim wins) |
| CRUD | /announcements | read: everyone; write: Program Head, Admin |
| GET | /approvals | Program Head/Admin inbox: pending reservations, petitions at threshold, claims to confirm |

## Notifications and API keys (BE-2)
`GET /notifications`, `POST /notifications/read-all`, `POST /notifications/{id}/read`, `DELETE /notifications/{id}` — own only.
`/api-keys` (Admin): `GET /api-keys/scopes`, list, create (secret shown once), `POST /api-keys/{id}/revoke`, DELETE.

## Integrations, imports, exports (leader)
| Method | Path | Who | What |
|---|---|---|---|
| GET | /config | anyone (no login) | Public page settings: reCAPTCHA site key (or null), app name, schedule grid |
| GET | /integrations | Admin | Which driver each service uses (fake / real), calendar sync status, last errors |
| POST | /integrations/test-email | Admin | Sends a test email to the admin |
| POST | /integrations/calendar-sync | Admin | Pushes pending changes to the shared calendar; `{"full": true}` re-sends everything |
| POST | /blocked-dates/sync | Admin | `{"year": 2027}` copies public holidays from Nager.Date into blocked dates (existing dates kept) |
| POST | /imports/{type} | Admin | `type` = rooms or schedule. `{"source":"sheets","range"?}` (the configured Google Sheet) or `{"source":"csv","csv":"<file text>"}`; `"strict": true` stops on weekly clashes. All-or-nothing; 422 `IMPORT_ROW_INVALID` names the row |
| GET | /exports/{report} | Program Head, Admin | `report` = daily, teaching-load, faculty-activity, room-usage, petition-demand. JSON preview; `?format=csv` downloads |
| POST | /exports/{report} | Program Head, Admin | Writes the report to a new tab in Google Sheets; returns the link |

Details and example responses: [`contracts/integrations.md`](api/contracts/integrations.md).
