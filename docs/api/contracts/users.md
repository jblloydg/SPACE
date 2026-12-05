# API contract — Users and roles

Owner: BE-1 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/users` | `UserController::index` |
| GET | `/api/v1/users/{id}` | `UserController::show` |
| POST | `/api/v1/users` | `UserController::store` |
| PUT | `/api/v1/users/{id}` | `UserController::update` |
| DELETE | `/api/v1/users/{id}` | `UserController::destroy` |
| PUT | `/api/v1/users/{id}/roles` | `UserController::updateRoles` |

`PUT` routes also accept `PATCH` (partial update).

## UserController

```text
/api/v1/users
Admin pre-registers staff (email + roles) so their first Google login
already has the right roles. Students usually self-register by logging in.
DELETE disables the account (keeps history) instead of erasing it.
```

## Example responses (real, from the seed data)

**GET /users** — as `admin`

```json
{
  "ok": true,
  "data": [
    {
      "id": 1,
      "email": "admin@school.edu.ph",
      "last_name": "Admin",
      "first_name": "System",
      "middle_name": null,
      "no_middle_name": 1,
      "suffix": null,
      "avatar_url": null,
      "status": "ACTIVE",
      "profile_completed_at": "2026-12-05 20:19:04",
      "last_login_at": "2026-12-05 20:19:04",
      "created_at": "2026-12-05 20:19:04",
      "student_number": null,
      "year_level": null,
      "student_type": null,
      "pre_elective_id": null,
      "roles": "ADMIN"
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 1,
    "total": 9,
    "total_pages": 9
  }
}
```
