# API contract — Current user, preferences, my QR

Owner: BE-1 (+ QR: BE-2) · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/me` | `MeController::show` |
| PUT | `/api/v1/me/profile` | `MeController::updateProfile` |
| POST | `/api/v1/me/active-role` | `MeController::switchRole` |
| GET | `/api/v1/me/preferences` | `MeController::getPreferences` |
| PUT | `/api/v1/me/preferences` | `MeController::setPreferences` |
| POST | `/api/v1/me/recent-rooms` | `MeController::pushRecentRoom` |
| GET | `/api/v1/me/schedule` | `StudentScheduleController::mine` |
| GET | `/api/v1/me/qr` | `MeController::qr` |
| POST | `/api/v1/me/qr/reset` | `MeController::resetQr` |

`PUT` routes also accept `PATCH` (partial update).

## MeController

```text
/api/v1/me — the logged-in user, profile, active role and cookie preferences.
A front-end calls GET /me first: it returns the CSRF token to send as the
X-CSRF-Token header on every POST/PUT/DELETE.
```

## StudentScheduleController

```text
GET /api/v1/students/{id}/schedule
    ?term_id=2          (default: active term)
    ?week_of=2026-12-07 (optional: concrete week with releases/overwrites)
GET /api/v1/me/schedule  same, for the logged-in student
```

## Example responses (real, from the seed data)

**GET /me (student)** — as `student1`

```json
{
  "ok": true,
  "data": {
    "id": 7,
    "email": "student1@school.edu.ph",
    "last_name": "Student",
    "first_name": "One",
    "middle_name": "Sample",
    "no_middle_name": false,
    "suffix": null,
    "name_last_first": "Student, One S.",
    "name_first_last": "One S. Student",
    "avatar_url": null,
    "status": "ACTIVE",
    "profile_complete": true,
    "roles": [
      {
        "code": "STUDENT",
        "label": "Student",
        "dashboard": "/student"
      }
    ],
    "active_role": "STUDENT",
    "student_profile": {
      "student_id": "2026-0002",
      "year_level": 1,
      "student_type": "REGULAR",
      "pre_elective_id": null,
      "pre_elective_code": null
    },
    "csrf_token": "8fba386b53fc4d213fd5f68b9dc917fd6eebc8ed7ff3872216d728ef91f426ce",
    "preferences": {
      "theme": "system",
      "view": "week",
      "last_viewed_rooms": []
    },
    "student_id_format": {
      "pattern": "^[0-9]{4}-[0-9]{4}$",
      "example": "2026-0001"
    }
  },
  "meta": {}
}
```

**GET /me/qr** — as `student1`

```json
{
  "ok": true,
  "data": {
    "payload": "SPACE-QR:pYdl85HXRQgNJt5AuqXFY4EYFgLZSO6J",
    "svg": null,
    "library": "not installed: draw the payload in the browser",
    "note": "Show this to your teacher (or class mayor) to be marked present. Reset it if someone copied it."
  },
  "meta": {}
}
```
