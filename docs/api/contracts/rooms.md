# API contract — Rooms, Vacant Room Finder, room schedule

Owner: BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/rooms/vacant` | `RoomController::vacant` |
| GET | `/api/v1/rooms` | `RoomController::index` |
| GET | `/api/v1/rooms/{id}` | `RoomController::show` |
| POST | `/api/v1/rooms` | `RoomController::store` |
| PUT | `/api/v1/rooms/{id}` | `RoomController::update` |
| DELETE | `/api/v1/rooms/{id}` | `RoomController::destroy` |
| GET | `/api/v1/rooms/{id}/schedule` | `RoomController::schedule` |
| POST | `/api/v1/rooms/{id}/photos` | `RoomController::addPhoto` |
| DELETE | `/api/v1/rooms/{id}/photos/{photoId}` | `RoomController::deletePhoto` |

`PUT` routes also accept `PATCH` (partial update).

## RoomController

```text
/api/v1/rooms — rooms (admin CRUD) + Vacant Room Finder + room schedule.

  GET    /rooms                ?q&room_type=CLASSROOM|LABORATORY&is_active&include_hidden=1 (admin)
  GET    /rooms/vacant         ?at=2026-12-07T08:00&duration=90&capacity=30&room_type=
  GET    /rooms/{id}           with photos
  GET    /rooms/{id}/schedule  ?date=2026-12-07&days=1|7
  POST   /rooms                admin {"code","name","room_type","building","floor","capacity","notes"}
  PUT    /rooms/{id}           admin (partial); {"restore":true} un-hides
  DELETE /rooms/{id}           admin — HIDES the room (never really deleted)
  POST   /rooms/{id}/photos    admin, multipart "photo" (jpg/png/webp, max 3 MB), "caption"
  DELETE /rooms/{id}/photos/{photoId}
```

## Example responses (real, from the seed data)

**GET /rooms** — as `student1`

```json
{
  "ok": true,
  "data": [
    {
      "id": 3,
      "room_no": "RM-0003",
      "code": "LAB-201",
      "name": "Computer Lab 1",
      "building": "IT Building",
      "floor": 2,
      "capacity": 35,
      "room_type": "LABORATORY",
      "is_active": 1,
      "notes": "PCs not working; used as a plain room",
      "deleted_at": null,
      "created_at": "2026-12-06 14:07:31",
      "updated_at": "2026-12-06 14:07:31",
      "photo_count": 0
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 1,
    "total": 5,
    "total_pages": 5
  }
}
```

**GET /rooms/vacant** — as `student1`

```json
{
  "ok": true,
  "data": [
    {
      "id": 3,
      "room_no": "RM-0003",
      "code": "LAB-201",
      "name": "Computer Lab 1",
      "building": "IT Building",
      "floor": 2,
      "capacity": 35,
      "room_type": "LABORATORY",
      "notes": "PCs not working; used as a plain room",
      "free_from": "08:00",
      "free_until": "22:00"
    }
  ],
  "meta": {
    "date": "2026-12-14",
    "from": "08:00",
    "to": "09:00",
    "duration": 60,
    "capacity": 0,
    "total": 4
  }
}
```

**GET /rooms/1/schedule** — as `student1`

```json
{
  "ok": true,
  "data": [
    {
      "date": "2026-12-07",
      "day_name": "Monday",
      "blocked": [],
      "items": [
        {
          "kind": "CLASS",
          "id": 1,
          "start_time": "08:00",
          "end_time": "10:00",
          "status": "SCHEDULED",
          "label": "IT 101 · IT1X",
          "holder_label": "Reserved · One S. Faculty",
          "note": null,
          "meet_link": null,
          "overwrite": null,
          "uses_room": true
        },
        {
          "kind": "CLASS",
          "id": 5,
          "start_time": "10:00",
          "end_time": "12:00",
          "status": "SCHEDULED",
          "label": "IT 101 · IT1Y",
          "holder_label": "Reserved · One S. Faculty",
          "note": null,
          "meet_link": null,
          "overwrite": null,
          "uses_room": true
        }
      ],
      "queue": [],
      "free": [
        {
          "from": "07:00",
          "to": "08:00"
        },
        {
          "from": "12:00",
          "to": "22:00"
        }
      ]
    }
  ],
  "meta": {
    "date": "2026-12-07",
    "days": 1
  }
}
```
