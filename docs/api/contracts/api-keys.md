# API contract — API keys (admin)

Owner: BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/api-keys/scopes` | `ApiKeyController::scopes` |
| GET | `/api/v1/api-keys` | `ApiKeyController::index` |
| POST | `/api/v1/api-keys` | `ApiKeyController::store` |
| GET | `/api/v1/api-keys/{id}` | `ApiKeyController::show` |
| POST | `/api/v1/api-keys/{id}/revoke` | `ApiKeyController::revoke` |
| DELETE | `/api/v1/api-keys/{id}` | `ApiKeyController::destroy` |

`PUT` routes also accept `PATCH` (partial update).

## ApiKeyController

```text
/api/v1/api-keys — admin only (CLAUDE.md §3).
  GET    /api-keys            list (never shows the key or its hash)
  GET    /api-keys/scopes     the modules a scope can name
  POST   /api-keys            {"name","user_id"?,"scopes":["rooms:read","reservations:write"],"expires_at"?}
                              -> the full key, shown ONCE
  GET    /api-keys/{id}
  POST   /api-keys/{id}/revoke
  DELETE /api-keys/{id}       = revoke (kept for the audit trail)
Use a key: header "X-API-Key: space_…" on any /api/v1 call (no login, no CSRF).
```

## Example responses (real, from the seed data)

**GET /api-keys/scopes** — as `admin`

```json
{
  "ok": true,
  "data": {
    "modules": [
      "me",
      "terms",
      "pre-electives",
      "sections",
      "subjects",
      "offerings",
      "meeting-slots",
      "join-requests",
      "enrollments",
      "users",
      "attendance-sessions",
      "attendance-records",
      "students",
      "faculty",
      "settings",
      "audit-logs",
      "rooms",
      "reservations",
      "queue",
      "overwrites",
      "slot-locks",
      "slot-changes",
      "slot-releases",
      "blocked-dates",
      "petitions",
      "approvals",
      "notifications",
      "announcements",
      "reports",
      "api-keys",
      "imports",
      "exports",
      "integrations"
    ],
    "levels": [
      "read",
      "write",
      "*"
    ],
    "examples": [
      "rooms:read",
      "reservations:write",
      "reports:*",
      "*"
    ]
  },
  "meta": {}
}
```
