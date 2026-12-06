# API contract — Attendance: roll call, room used, QR scanning

Owner: BE-1 + BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/attendance-sessions/room-suggestion` | `AttendanceSessionController::roomSuggestion` |
| GET | `/api/v1/attendance-sessions/qr-open` | `AttendanceSessionController::qrOpen` |
| GET | `/api/v1/attendance-sessions` | `AttendanceSessionController::index` |
| GET | `/api/v1/attendance-sessions/{id}` | `AttendanceSessionController::show` |
| POST | `/api/v1/attendance-sessions` | `AttendanceSessionController::store` |
| PUT | `/api/v1/attendance-sessions/{id}` | `AttendanceSessionController::update` |
| DELETE | `/api/v1/attendance-sessions/{id}` | `AttendanceSessionController::destroy` |
| PUT | `/api/v1/attendance-sessions/{id}/qr-mode` | `AttendanceSessionController::qrMode` |
| POST | `/api/v1/attendance-sessions/{id}/scan` | `AttendanceSessionController::scan` |
| POST | `/api/v1/attendance-sessions/{id}/records` | `AttendanceSessionController::mark` |
| GET | `/api/v1/attendance-records` | `AttendanceRecordController::index` |
| GET | `/api/v1/attendance-records/{id}` | `AttendanceRecordController::show` |
| POST | `/api/v1/attendance-records` | `AttendanceRecordController::store` |
| PUT | `/api/v1/attendance-records/{id}` | `AttendanceRecordController::update` |
| DELETE | `/api/v1/attendance-records/{id}` | `AttendanceRecordController::destroy` |

`PUT` routes also accept `PATCH` (partial update).

## AttendanceSessionController

```text
/api/v1/attendance-sessions
  GET    /room-suggestion?offering_id=1&date=2026-12-07&start_time=08:00   pre-fill the room used
  POST   {"offering_id":1,"session_date":"2026-12-07","start_time":"08:00","end_time":"10:00",
          "room_id":1  (or "room_other":"Covered court"),  "default_status":"PRESENT"}
  POST   /{id}/records  {"records":[{"student_id":7,"status":"LATE","remarks":"10 min"}]}
  PUT    /{id}          {"status":"CLOSED"} lock the session · {"room_id":3} change the room used
  PUT    /{id}/qr-mode  {"mode":"OFF|TEACHER|TEACHER_MAYOR"}
  POST   /{id}/scan     {"qr":"SPACE-QR:…"}   teacher, or mayor in TEACHER_MAYOR mode
  GET    /qr-open       mayor: sessions open for their QR scanning (no lists)
```

## AttendanceRecordController

```text
/api/v1/attendance-records
Students only ever see their own rows; teachers see their offerings;
advisers their sections; program head/admin everything.
```

## Example responses (real, from the seed data)

**GET /attendance-sessions/room-suggestion** — as `faculty1`

```json
{
  "ok": true,
  "data": {
    "meeting_slot_id": 1,
    "start_time": "08:00",
    "end_time": "10:00",
    "class_status": "SCHEDULED",
    "suggested_room": {
      "id": 1,
      "code": "RM-101",
      "name": "Room 101"
    },
    "rooms": [
      {
        "id": 3,
        "room_no": "RM-0003",
        "code": "LAB-201",
        "name": "Computer Lab 1",
        "room_type": "LABORATORY"
      },
      {
        "id": 4,
        "room_no": "RM-0004",
        "code": "LAB-202",
        "name": "Computer Lab 2",
        "room_type": "LABORATORY"
      },
      {
        "id": 1,
        "room_no": "RM-0001",
        "code": "RM-101",
        "name": "Room 101",
        "room_type": "CLASSROOM"
      },
      {
        "id": 2,
        "room_no": "RM-0002",
        "code": "RM-102",
        "name": "Room 102",
        "room_type": "CLASSROOM"
      },
      {
        "id": 5,
        "room_no": "RM-0005",
        "code": "RM-103",
        "name": "Room 103",
        "room_type": "CLASSROOM"
      }
    ],
    "others_label": "Others…",
    "time_grid": {
      "step_minutes": 15,
      "from": "07:00",
      "to": "22:00"
    }
  },
  "meta": {}
}
```
