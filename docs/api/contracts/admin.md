# API contract — Settings and audit log

Owner: BE-1 + BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/settings` | `SettingsController::index` |
| PUT | `/api/v1/settings` | `SettingsController::update` |
| GET | `/api/v1/audit-logs` | `AuditLogController::index` |

`PUT` routes also accept `PATCH` (partial update).

## SettingsController

```text
/api/v1/settings — admin-configurable values (e.g. Student ID format).
```

## AuditLogController

```text
GET /api/v1/audit-logs ?action= ?entity_type= ?entity_id= ?actor_id= ?page=
```

## Example responses (real, from the seed data)

**GET /settings** — as `admin`

```json
{
  "ok": true,
  "data": {
    "api_rate_limit_per_minute": "120",
    "booking_approval_required": "1",
    "booking_approval_types": "SPECIAL,DEFENSE,ORG",
    "booking_max_minutes": "300",
    "booking_min_lead_minutes": "30",
    "default_signup_role": "STUDENT",
    "email_notifications": "1",
    "petition_min_default": "15",
    "qr_late_after_minutes": "15",
    "schedule_day_end": "22:00",
    "schedule_day_start": "07:00",
    "slot_lock_seconds": "90",
    "student_id_example": "2026-0001",
    "student_id_pattern": "^[0-9]{4}-[0-9]{4}$"
  },
  "meta": {}
}
```
