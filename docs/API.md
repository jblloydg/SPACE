# SPACE REST API v1

Base URL: `/api/v1` · JSON in, JSON out · every endpoint needs a logged-in session.

- Success: `{"data": ..., "meta": {"page","per_page","total","total_pages"}}`
- Error: `{"error": {"message": "...", "details": {"field": ["..."]}}}`
- Codes: 200 OK, 201 Created, 204 No Content, 401 not logged in, 403 not allowed / bad CSRF,
  404 not found, 405 wrong method, 409 conflict (duplicate, already claimed, still in use), 422 validation.
- **CSRF:** call `GET /me` once, then send its `csrf_token` as header `X-CSRF-Token` on every POST/PUT/PATCH/DELETE.
- Lists accept `?page=&per_page=` (max 100) and `?q=` search, plus the filters listed.
- `PUT` and `PATCH` are partial: only the fields you send are validated and changed.

## Me
| Method | Path | Notes |
|---|---|---|
| GET | /me | user, roles, active role, csrf_token, cookie preferences, Student ID format |
| PUT | /me/profile | `last_name, first_name, middle_name, no_middle_name, suffix` (+ `student_id, year_level, pre_elective_id` for students) |
| POST | /me/active-role | `{"role":"FACULTY"}` |
| GET/PUT | /me/preferences | `{"theme":"light|dark|system","view":"week|day|list"}` (cookies) |
| POST | /me/recent-rooms | `{"room_id":3}` (cookie, last 5) |
| GET | /me/schedule | same as students/{me}/schedule |

## Academic structure
| Resource | Read | Write |
|---|---|---|
| /terms (+ POST /terms/{id}/activate) | everyone | Program Head, Admin |
| /pre-electives | everyone | Program Head, Admin |
| /subjects `?year_level&semester&pre_elective_id&is_active` | everyone | Program Head, Admin |
| /sections `?term_id&year_level&pre_elective_id&adviser_id` | everyone | Batch Adviser (own sections), Program Head, Admin |
| GET /sections/preview-code `?year_level&pre_elective_id&letter` | everyone | — |
| /offerings `?term_id&section_id&teacher_id&unclaimed=1&mine=1` | everyone | Adviser of the section, Program Head, Admin |
| /meeting-slots `?offering_id&room_id&day_of_week&section_id` | everyone | Adviser of the section, Program Head, Admin (room clash → 409) |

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
| POST | /attendance-sessions `{"offering_id","session_date","start_time","end_time?","meeting_slot_id?","topic?","default_status?"}` | assigned teacher only; pre-fills a record per enrolled student |
| PUT | /attendance-sessions/{id} `{"status":"CLOSED"}` etc. | assigned teacher (closed = locked) |
| POST | /attendance-sessions/{id}/records `{"records":[{"student_id":7,"status":"LATE","remarks":"10 min"}]}` | assigned teacher |
| GET | /attendance-records `?session_id&offering_id&student_id&status` | students: own rows only |
| POST/PUT/DELETE | /attendance-records[/{id}] | assigned teacher, session must be OPEN |

Statuses: `PRESENT, ABSENT, LATE, EXCUSED`.

## Schedules
`GET /students/{id}/schedule?term_id=&week_of=YYYY-MM-DD` — the student themself, or Faculty and up.
Without `week_of`: weekly pattern. With it: that Monday–Sunday, entries marked `SCHEDULED`, `RELEASED`
or `MOVED` (with `original` room/time).

## Users & admin
| Method | Path | Who |
|---|---|---|
| GET | /users `?role&status&year_level&q` | Faculty and up |
| GET | /users/{id} | self, Faculty and up |
| POST | /users `{"email","roles":[...],"last_name"...}` | Admin (pre-register; email must be school domain) |
| PUT | /users/{id} | Admin (names, `status`) |
| DELETE | /users/{id} | Admin — disables, keeps history |
| PUT | /users/{id}/roles `{"roles":["FACULTY","BATCH_ADVISER"]}` | Admin |
| GET/PUT | /settings | read: everyone; write: Admin (`student_id_pattern`, `student_id_example`, `default_signup_role`) |
| GET | /audit-logs `?action&entity_type&entity_id&actor_id` | Program Head, Admin |
