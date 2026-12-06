# API contract — Dashboards and reports

Owner: BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/reports/summary` | `ReportController::summary` |
| GET | `/api/v1/reports/daily` | `ReportController::daily` |
| GET | `/api/v1/reports/faculty-activity` | `ReportController::facultyActivity` |
| GET | `/api/v1/reports/teaching-load` | `ReportController::teachingLoad` |
| GET | `/api/v1/reports/room-usage` | `ReportController::roomUsage` |
| GET | `/api/v1/faculty/{id}/load` | `ReportController::facultyLoad` |

`PUT` routes also accept `PATCH` (partial update).

## ReportController

```text
/api/v1/reports — dashboards (Program Head + admin; a teacher sees only their own load).
  GET /reports/summary                          tiles + small charts (admin/Program Head dashboard)
  GET /reports/daily?date=&teacher_id=&section_id=&status=
                                                every class that day: holding class / online / no class …,
                                                DONE/ONGOING/NEXT/UPCOMING, enrolled count, room used
  GET /reports/faculty-activity?month=2026-12   who teaches on which day, chart per day
  GET /reports/teaching-load?term_id=           faculty -> subjects -> enrolled students
  GET /reports/room-usage?date_from=&date_to=   scheduled vs used vs booked hours, "Others", peak hours
  GET /faculty/{id}/load?term_id=               one teacher's subjects + student counts (self, PH, admin)
```

## Example responses (real, from the seed data)

**GET /reports/daily** — as `programhead`

```json
{
  "ok": true,
  "data": {
    "date": "2026-12-07",
    "blocked": [],
    "totals": {
      "classes": 2,
      "held": 2,
      "online": 0,
      "no_class": 0,
      "waiting_room": 0
    },
    "classes": [
      {
        "meeting_slot_id": 1,
        "offering_id": 1,
        "subject_code": "IT 101",
        "subject_title": "Introduction to Computing",
        "section_code": "IT1X",
        "slot_type": "LEC",
        "teacher": {
          "id": 4,
          "name": "One S. Faculty"
        },
        "start_time": "08:00",
        "end_time": "10:00",
        "room": {
          "id": 1,
          "code": "RM-101",
          "name": "Room 101"
        },
        "status": "SCHEDULED",
        "status_label": "Holding class",
        "time_status": "NEXT",
        "meet_link": null,
        "note": null,
        "released_by": null,
        "overwrite": null,
        "enrolled_count": 2,
        "attendance_taken": false,
        "room_used": null
      },
      {
        "meeting_slot_id": 5,
        "offering_id": 4,
        "subject_code": "IT 101",
        "subject_title": "Introduction to Computing",
        "section_code": "IT1Y",
        "slot_type": "LEC",
        "teacher": {
          "id": 4,
          "name": "One S. Faculty"
        },
        "start_time": "10:00",
        "end_time": "12:00",
        "room": {
          "id": 1,
          "code": "RM-101",
          "name": "Room 101"
        },
        "status": "SCHEDULED",
        "status_label": "Holding class",
        "time_status": "UPCOMING",
        "meet_link": null,
        "note": null,
        "released_by": null,
        "overwrite": null,
        "enrolled_count": 0,
        "attendance_taken": false,
        "room_used": null
      }
    ],
    "faculty": [
      {
        "teacher": {
          "id": 4,
          "name": "One S. Faculty"
        },
        "classes": 2,
        "held": 2,
        "online": 0,
        "no_class": 0,
        "subjects": [
          "IT 101 IT1X (Holding class)",
          "IT 101 IT1Y (Holding class)"
        ],
        "status": "TEACHING"
      }
    ],
    "charts": {
      "status": {
        "labels": [
          "Holding class"
        ],
        "series": [
          {
            "name": "Classes",
            "values": [
              2
            ]
          }
        ]
      }
    }
  },
  "meta": {}
}
```

**GET /reports/teaching-load** — as `programhead`

```json
{
  "ok": true,
  "data": {
    "term_id": 1,
    "faculty": [
      {
        "teacher": {
          "id": 4,
          "name": "One S. Faculty"
        },
        "subjects": [
          {
            "offering_id": 1,
            "subject_code": "IT 101",
            "subject_title": "Introduction to Computing",
            "subject_type": "LEC_LAB",
            "section_code": "IT1X",
            "units": 3,
            "enrolled_count": 2,
            "sessions_taken": 0
          },
          {
            "offering_id": 4,
            "subject_code": "IT 101",
            "subject_title": "Introduction to Computing",
            "subject_type": "LEC_LAB",
            "section_code": "IT1Y",
            "units": 3,
            "enrolled_count": 0,
            "sessions_taken": 0
          }
        ],
        "subject_count": 2,
        "student_count": 2,
        "units": 6
      },
      {
        "teacher": {
          "id": 5,
          "name": "Two Faculty Jr."
        },
        "subjects": [
          {
            "offering_id": 3,
            "subject_code": "IT 103",
            "subject_title": "Discrete Mathematics",
            "subject_type": "LECTURE",
            "section_code": "IT1X",
            "units": 3,
            "enrolled_count": 2,
            "sessions_taken": 0
          }
        ],
        "subject_count": 1,
        "student_count": 2,
        "units": 3
      }
    ],
    "charts": {
      "students_per_faculty": {
        "labels": [
          "One S. Faculty",
          "Two Faculty Jr."
        ],
        "series": [
          {
            "name": "Students",
            "values": [
              2,
              2
            ]
          },
          {
            "name": "Subjects",
            "values": [
              2,
              1
            ]
          }
        ]
      },
      "students_per_subject": {
        "labels": [
          "IT 101 IT1X",
          "IT 101 IT1Y",
          "IT 103 IT1X"
        ],
        "series": [
          {
            "name": "Enrolled",
            "values": [
              2,
              0,
              2
            ]
          }
        ]
      }
    }
  },
  "meta": {}
}
```
