# API contract — Reservations, queue, overwrites, slot locks

Owner: BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/reservations/types` | `ReservationController::types` |
| POST | `/api/v1/reservations/check` | `ReservationController::check` |
| GET | `/api/v1/reservations` | `ReservationController::index` |
| GET | `/api/v1/reservations/{id}` | `ReservationController::show` |
| POST | `/api/v1/reservations` | `ReservationController::store` |
| PUT | `/api/v1/reservations/{id}` | `ReservationController::update` |
| DELETE | `/api/v1/reservations/{id}` | `ReservationController::destroy` |
| POST | `/api/v1/reservations/{id}/approve` | `ReservationController::approve` |
| POST | `/api/v1/reservations/{id}/reject` | `ReservationController::reject` |
| POST | `/api/v1/reservations/{id}/cancel` | `ReservationController::cancel` |
| POST | `/api/v1/reservations/{id}/queue` | `ReservationController::queue` |
| POST | `/api/v1/reservations/{id}/overwrite` | `ReservationController::overwrite` |
| GET | `/api/v1/queue` | `QueueController::index` |
| POST | `/api/v1/queue` | `QueueController::store` |
| GET | `/api/v1/queue/{id}` | `QueueController::show` |
| DELETE | `/api/v1/queue/{id}` | `QueueController::destroy` |
| GET | `/api/v1/overwrites` | `OverwriteController::index` |
| GET | `/api/v1/overwrites/{id}` | `OverwriteController::show` |
| POST | `/api/v1/overwrites/{id}/undo` | `OverwriteController::undo` |
| GET | `/api/v1/slot-locks/status` | `SlotLockController::status` |
| POST | `/api/v1/slot-locks` | `SlotLockController::take` |
| DELETE | `/api/v1/slot-locks` | `SlotLockController::release` |

`PUT` routes also accept `PATCH` (partial update).

## ReservationController

```text
/api/v1/reservations — room bookings (CLAUDE.md §4.6–§4.9).

  GET    /reservations                 ?mine=1&pending_approval=1&status&type&room_id&date&date_from&date_to
  GET    /reservations/types           the 5 types (for the form)
  POST   /reservations/check           dry run: conflicts + suggestions + can_queue / can_overwrite
  POST   /reservations                 {"room_id","type","date","start_time","end_time","purpose","offering_id"?,"section_id"?}
                                       or a request on an overwritten slot: {"on_overwrite_id","purpose","type"?}
  GET    /reservations/{id}            with labels (Reserved · / Scheduled ·) and the overwrite chain
  PUT    /reservations/{id}            {"purpose"}
  DELETE /reservations/{id}            = cancel
  POST   /reservations/{id}/approve    {"note"?}  Program Head / admin (or Scheduled, on an overwritten slot)
  POST   /reservations/{id}/reject     {"note"?}
  POST   /reservations/{id}/cancel     {"reason"?}
  POST   /reservations/{id}/queue      join the queue for the same slot {"purpose","type"?}
  POST   /reservations/{id}/overwrite  {"reason","type"?,"purpose"?}  teachers; no approval
```

## QueueController

```text
/api/v1/queue — waiting for a taken slot (CLAUDE.md §4.8).
  GET    /queue            my entries with my position ?status=WAITING
  POST   /queue            {"room_id","type","date","start_time","end_time","purpose","offering_id"?,"section_id"?}
  GET    /queue/{id}
  DELETE /queue/{id}       leave the queue
The first waiting person is promoted automatically ("Scheduled · name") when the slot frees up.
```

## OverwriteController

```text
/api/v1/overwrites — "Overwritten · Scheduled · (name)" (CLAUDE.md §4.9, decisions Dec 5).
  GET  /overwrites            the ones I am part of (Reserved or Scheduled); admin: all  ?status&date&room_id&source
  GET  /overwrites/{id}       with the full chain (original -> A -> B …)
  POST /overwrites/{id}/undo  {"note"?} only Scheduled or Reserved — never the Program Head
  POST /meeting-slots/{id}/overwrite  {"date","reason","type"?,"purpose"?}  take one date of someone's class
```

## SlotLockController

```text
/api/v1/slot-locks — "[Name] is claiming this room…" (CLAUDE.md §4.10).
  GET    /slot-locks/status ?room_id=3&date=2026-12-07   (or ?offering_id=5)   polled every ~2 s
  POST   /slot-locks        {"room_id","date","action":"RESERVE|OVERWRITE|QUEUE"} or {"offering_id","action":"CLAIM"}
  DELETE /slot-locks        same body/query: release my lock
423 LOCKED (with the holder's name) when someone else holds it.
```

## Example responses (real, from the seed data)

**GET /reservations/types** — as `faculty1`

```json
{
  "ok": true,
  "data": [
    {
      "code": "MAKEUP",
      "label": "Make-up class",
      "needs_approval": false
    }
  ],
  "meta": {
    "approval_required": true,
    "time_grid": {
      "step_minutes": 15,
      "from": "07:00",
      "to": "22:00",
      "steps": [
        "07:00",
        "07:15",
        "07:30",
        "07:45",
        "08:00",
        "08:15",
        "08:30",
        "08:45",
        "09:00",
        "09:15",
        "09:30",
        "09:45",
        "10:00",
        "10:15",
        "10:30",
        "10:45",
        "11:00",
        "11:15",
        "11:30",
        "11:45",
        "12:00",
        "12:15",
        "12:30",
        "12:45",
        "13:00",
        "13:15",
        "13:30",
        "13:45",
        "14:00",
        "14:15",
        "14:30",
        "14:45",
        "15:00",
        "15:15",
        "15:30",
        "15:45",
        "16:00",
        "16:15",
        "16:30",
        "16:45",
        "17:00",
        "17:15",
        "17:30",
        "17:45",
        "18:00",
        "18:15",
        "18:30",
        "18:45",
        "19:00",
        "19:15",
        "19:30",
        "19:45",
        "20:00",
        "20:15",
        "20:30",
        "20:45",
        "21:00",
        "21:15",
        "21:30",
        "21:45",
        "22:00"
      ]
    }
  }
}
```

**GET /reservations** — as `admin`

```json
{
  "ok": true,
  "data": [
    {
      "id": 3,
      "type": "REVIEW",
      "type_label": "Review session",
      "room": {
        "id": 5,
        "room_no": "RM-0005",
        "code": "RM-103",
        "name": "Room 103"
      },
      "date": "2026-12-11",
      "start_time": "15:00",
      "end_time": "17:00",
      "purpose": "Midterm review session",
      "offering_id": null,
      "subject_code": null,
      "section_id": 1,
      "section_code": "IT1X",
      "requested_by": 6,
      "holder": {
        "id": 6,
        "name": "Class S. Mayor"
      },
      "source": "DIRECT",
      "holder_label": "Reserved · Class S. Mayor",
      "on_overwrite_id": null,
      "status": "PENDING",
      "decided_by": null,
      "decided_at": null,
      "decision_note": null,
      "cancel_reason": null,
      "created_at": "2026-12-06 14:07:31"
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 1,
    "total": 3,
    "total_pages": 3
  }
}
```

**GET /slot-locks/status** — as `faculty1`

```json
{
  "ok": true,
  "data": {
    "key": "room:1:2026-12-07",
    "locked": false,
    "mine": false,
    "holder": null,
    "action": null,
    "expires_at": null,
    "seconds_left": 0
  },
  "meta": {}
}
```
