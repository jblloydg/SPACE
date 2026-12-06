# API contract — Notifications (bell)

Owner: BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/notifications` | `NotificationController::index` |
| POST | `/api/v1/notifications/read-all` | `NotificationController::readAll` |
| POST | `/api/v1/notifications/{id}/read` | `NotificationController::read` |
| DELETE | `/api/v1/notifications/{id}` | `NotificationController::destroy` |

`PUT` routes also accept `PATCH` (partial update).

## NotificationController

```text
/api/v1/notifications — the in-app bell (only your own).
  GET    /notifications            ?unread=1   meta.unread = count for the badge
  POST   /notifications/{id}/read
  POST   /notifications/read-all
  DELETE /notifications/{id}
```

## Example responses (real, from the seed data)

**GET /notifications** — as `student1`

```json
{
  "ok": true,
  "data": [],
  "meta": {
    "unread": 0
  }
}
```
