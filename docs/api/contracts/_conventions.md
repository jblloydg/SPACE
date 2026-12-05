# API conventions (all modules)

Owner: BE-2 (router, middleware, API keys) · Status: **implemented** · Generated examples are real responses from the seed data (2026-12-05).

## Base URL and auth
- Base: `{APP_URL}/api/v1` (XAMPP: `http://localhost/SPACE/public/api/v1`; PHP dev server: `http://localhost:8000/api/v1`).
- **Browser pages** use the PHP session cookie (log in first) and send the CSRF token from `GET /me` (`data.csrf_token`) as header `X-CSRF-Token` on every POST/PUT/PATCH/DELETE.
- **Other programs / Postman** send `X-API-Key: space_…`. Keys are created by the Admin (`POST /api-keys`), shown **once**, stored as a SHA-256 hash. Each key has scopes such as `rooms:read`, `reservations:write`, `reports:*` or `*`; a key acts as the admin who created it, limited to its scopes. API-key requests skip CSRF (no cookie is involved).
- Rate limit: `api_rate_limit_per_minute` setting (default 120) per key or per user → `429 RATE_LIMITED`.

## Envelope
Success:
```json
{ "ok": true, "data": {}, "meta": { "page": 1, "per_page": 20, "total": 5, "total_pages": 1 } }
```
Error:
```json
{ "ok": false, "error": { "code": "STRING_CODE", "message": "Human text", "fields": {} } }
```
`meta` is `{}` when a response is not a list. `fields` holds per-field messages (422) or extra details (409 conflicts, 423 lock holder).

## Status codes and error codes
| HTTP | `error.code` | When |
|---|---|---|
| 200 / 201 / 204 | — | OK / created / deleted (hidden) |
| 400 | `BAD_REQUEST` | malformed JSON or query |
| 401 | `UNAUTHENTICATED` | no session and no valid API key |
| 403 | `FORBIDDEN`, `CSRF_INVALID`, `SCOPE_MISSING` | role/permission missing, bad CSRF token, key lacks the scope |
| 404 | `NOT_FOUND` | unknown id (hidden rows count as not found) |
| 405 | `METHOD_NOT_ALLOWED` | wrong method |
| 409 | `CONFLICT` and specific codes (below) | business-rule clash; a state machine refuses a move |
| 422 | `VALIDATION_FAILED` | field errors in `error.fields` |
| 423 | `LOCKED` | someone else holds the slot lock (`fields.lock` says who and for how long) |
| 429 | `RATE_LIMITED` | too many requests |
| 500 | `SERVER_ERROR` | bug — details only in `storage/logs` |

Specific 409 codes the front end can branch on:

| Code | Meaning |
|---|---|
| `BOOKING_CONFLICT` | room / teacher / section not free or date blocked; `fields.conflicts`, `fields.suggestions`, `fields.can_queue`, `fields.can_overwrite` |
| `ROOM_TAKEN` / `ROOM_FREE` | overwrite or queue target is already free / still taken |
| `OWN_SLOT` | you cannot queue for or overwrite your own booking |
| `CHAIN_NOT_LAST` | an overwrite cannot be overwritten directly; request on the latest one |
| `USE_UNDO` / `ALREADY_UNDONE` | use the undo action / it was already undone |
| `ALREADY_CLAIMED` / `NOT_CLAIMED` | claim races (first claim wins) |
| `ALREADY_QUEUED` / `NOT_WAITING` | queue entry rules |
| `ALREADY_RELEASED` / `RELEASED` | class date already released |
| `NOT_ACTIVE` | record is cancelled, hidden or closed |
| `INVALID_STATUS_CHANGE` | the State pattern refused the transition |
| `ALREADY_SIGNED` / `CLOSED_FOR_SIGNING` / `PETITION_EXISTS` | petition rules |
| `DUPLICATE_REQUEST` | the same join request is already pending |
| `QR_MODE_OFF` | the teacher has not opened QR scanning |
| `NO_ROOM` / `NO_SECTION_CODE` | missing room for attendance / section code could not be built |

Database deadlocks / lock wait timeouts (MySQL 1205/1213) are returned as `409 CONFLICT` "try again".

## Lists
`?page=&per_page=` (max 100), `?q=` search, plus the filters each contract lists. `PUT` and `PATCH` are partial updates.

## Time grid
All times are `HH:MM`, 24-hour, on the **15-minute grid** between settings `schedule_day_start` and `schedule_day_end` (default 07:00–22:00). Dates are `YYYY-MM-DD`; `week_of` may be any day of the week (the Monday is used).

## Deleting
`DELETE` on rooms, subjects, blocked dates, announcements, users and enrollments **hides** the row (`deleted_at` / status) — nothing is really deleted. Admin lists accept `include_hidden=1`; `PUT {"restore": true}` brings a row back.

## Labels used in schedule and room responses
- `"Reserved · <name>"` — the original holder of a class or reservation.
- `"Scheduled · <name>"` — whoever got the slot through the queue or an overwrite.
- Released class: the public sees the room as free, with **no teacher name**; the section sees "There's no class in this hour."

## Real error examples
**401 not logged in** (HTTP 401)

```json
{
  "ok": false,
  "error": {
    "code": "UNAUTHENTICATED",
    "message": "Please log in first.",
    "fields": {}
  }
}
```

**403 wrong role** (HTTP 403)

```json
{
  "ok": false,
  "error": {
    "code": "FORBIDDEN",
    "message": "Your role is not allowed to do this (rooms.manage).",
    "fields": {}
  }
}
```

**403 bad CSRF** (HTTP 403)

```json
{
  "ok": false,
  "error": {
    "code": "CSRF_INVALID",
    "message": "Invalid or missing CSRF token. Refresh the page and try again.",
    "fields": {}
  }
}
```

**422 validation** (HTTP 422)

```json
{
  "ok": false,
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "The given data was invalid.",
    "fields": {
      "start_time": [
        "Must be on the 15-minute grid between 07:00 and 22:00 (e.g. 07:15, 08:45)."
      ],
      "purpose": [
        "This field is required."
      ]
    }
  }
}
```

**409 room conflict** (HTTP 409)

```json
{
  "ok": false,
  "error": {
    "code": "BOOKING_CONFLICT",
    "message": "The room, teacher or section is not free at that time.",
    "fields": {
      "conflicts": [
        {
          "check": "ROOM",
          "kind": "CLASS",
          "id": 1,
          "start_time": "08:00",
          "end_time": "10:00",
          "label": "IT 101 IT1X",
          "holder": {
            "id": 4,
            "name": "One S. Faculty"
          },
          "holder_label": "Reserved"
        }
      ],
      "suggestions": [
        {
          "room_id": 3,
          "room_code": "LAB-201",
          "date": "2026-12-07",
          "start_time": "08:00",
          "end_time": "09:00",
          "why": "Other free room, same time"
        },
        {
          "room_id": 4,
          "room_code": "LAB-202",
          "date": "2026-12-07",
          "start_time": "08:00",
          "end_time": "09:00",
          "why": "Other free room, same time"
        },
        {
          "room_id": 2,
          "room_code": "RM-102",
          "date": "2026-12-07",
          "start_time": "08:00",
          "end_time": "09:00",
          "why": "Other free room, same time"
        },
        {
          "room_id": 1,
          "room_code": "RM-101",
          "date": "2026-12-07",
          "start_time": "12:00",
          "end_time": "13:00",
          "why": "Same room, later time"
        }
      ],
      "can_queue": true,
      "can_overwrite": true
    }
  }
}
```

**423 slot locked** (HTTP 423)

```json
{
  "ok": false,
  "error": {
    "code": "LOCKED",
    "message": "Two Faculty Jr. is reserving this right now. Please wait.",
    "fields": {
      "lock": {
        "holder": {
          "id": 5,
          "name": "Two Faculty Jr."
        },
        "action": "RESERVE",
        "expires_at": "2026-12-05 17:45:47",
        "seconds_left": 90,
        "message": "Two Faculty Jr. is reserving this room…"
      }
    }
  }
}
```
