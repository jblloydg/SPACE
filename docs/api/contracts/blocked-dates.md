# API contract — Holidays, admin blocks, class suspensions

Owner: BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| POST | `/api/v1/blocked-dates/sync` | `BlockedDateController::sync` |
| GET | `/api/v1/blocked-dates` | `BlockedDateController::index` |
| GET | `/api/v1/blocked-dates/{id}` | `BlockedDateController::show` |
| POST | `/api/v1/blocked-dates` | `BlockedDateController::store` |
| PUT | `/api/v1/blocked-dates/{id}` | `BlockedDateController::update` |
| DELETE | `/api/v1/blocked-dates/{id}` | `BlockedDateController::destroy` |

`PUT` routes also accept `PATCH` (partial update).

## BlockedDateController

```text
/api/v1/blocked-dates — holidays, admin blocks, class suspensions (CLAUDE.md §4.6).
  GET    /blocked-dates          ?date_from&date_to&type   (everyone: shown on calendars)
  POST   /blocked-dates          admin {"blocked_date","type":"HOLIDAY|SUSPENSION|ADMIN","name","note"?,"room_id"?,"start_time"?}
                                 SUSPENSION cancels the covered bookings and notifies everyone affected
  PUT    /blocked-dates/{id}     admin {"name"?,"note"?}
  DELETE /blocked-dates/{id}     admin — hides it
  POST   /blocked-dates/sync     admin {"year"?} copy the year's public holidays (Nager.Date / fake list), source NAGER;
                                 502 HOLIDAY_SERVICE_DOWN when it cannot be reached (add them by hand; booking still works)
```

## Example responses (real, from the seed data)

**GET /blocked-dates** — as `student1`

```json
{
  "ok": true,
  "data": [
    {
      "id": 1,
      "blocked_date": "2026-12-08",
      "type": "HOLIDAY",
      "source": "NAGER",
      "name": "Feast of the Immaculate Conception",
      "note": null,
      "room_id": null,
      "start_time": null,
      "created_by": null,
      "deleted_at": null,
      "created_at": "2026-12-06 14:07:31"
    }
  ],
  "meta": {}
}
```
