# API contract — My Schedule and teacher timetables

Owner: BE-1 (builder) + BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/students/{id}/schedule` | `StudentScheduleController::show` |
| GET | `/api/v1/faculty/{id}/schedule` | `FacultyScheduleController::show` |
| GET | `/api/v1/me/timetable` | `FacultyScheduleController::mine` |

`PUT` routes also accept `PATCH` (partial update).

## StudentScheduleController

```text
GET /api/v1/students/{id}/schedule
    ?term_id=2          (default: active term)
    ?week_of=2026-12-07 (optional: concrete week with releases/overwrites)
GET /api/v1/me/schedule  same, for the logged-in student
```

## FacultyScheduleController

```text
GET /api/v1/faculty/{id}/schedule   a teacher's timetable (CLAUDE.md §4.5, §13)
    ?term_id=2           (default: active term)
    ?week_of=2026-12-07  (concrete week: releases, moved/online, overwrites,
                          holidays and DONE/ONGOING/NEXT/UPCOMING applied)
GET /api/v1/me/timetable  same, for the logged-in teacher
```

## Example responses (real, from the seed data)

**GET /me/schedule?week_of=2026-12-07** — as `student1`

```json
{
  "ok": true,
  "data": {
    "student": {
      "id": 7,
      "name": "Student, One S.",
      "student_number": "2026-0002",
      "year_level": 1,
      "student_type": "REGULAR"
    },
    "term": {
      "id": 1,
      "label": "1st Sem 2026-2027",
      "start_date": "2026-08-10",
      "end_date": "2026-12-18"
    },
    "week": {
      "start": "2026-12-07",
      "end": "2026-12-13"
    },
    "total_units": 9,
    "offerings": [
      {
        "offering_id": 1,
        "subject_code": "IT 101",
        "subject_title": "Introduction to Computing",
        "section_code": "IT1X",
        "units": 3
      },
      {
        "offering_id": 2,
        "subject_code": "IT 102",
        "subject_title": "Computer Programming 1",
        "section_code": "IT1X",
        "units": 3
      },
      {
        "offering_id": 3,
        "subject_code": "IT 103",
        "subject_title": "Discrete Mathematics",
        "section_code": "IT1X",
        "units": 3
      }
    ],
    "days": {
      "Monday": [
        {
          "meeting_slot_id": 1,
          "offering_id": 1,
          "subject_code": "IT 101",
          "subject_title": "Introduction to Computing",
          "units": 3,
          "section_code": "IT1X",
          "teacher": "One S. Faculty",
          "slot_type": "LEC",
          "day_of_week": 1,
          "day_name": "Monday",
          "date": "2026-12-07",
          "start_time": "08:00",
          "end_time": "10:00",
          "room": {
            "id": 1,
            "code": "RM-101",
            "name": "Room 101"
          },
          "status": "SCHEDULED",
          "note": null,
          "meet_link": null,
          "original": null,
          "overwrite": null,
          "time_status": "NEXT",
          "room_other": null,
          "from_attendance": false
        }
      ],
      "Tuesday": [
        {
          "meeting_slot_id": 3,
          "offering_id": 2,
          "subject_code": "IT 102",
          "subject_title": "Computer Programming 1",
          "units": 3,
          "section_code": "IT1X",
          "teacher": null,
          "slot_type": "LAB",
          "day_of_week": 2,
          "day_name": "Tuesday",
          "date": "2026-12-08",
          "start_time": "13:00",
          "end_time": "16:00",
          "room": {
            "id": 3,
            "code": "LAB-201",
            "name": "Computer Lab 1"
          },
          "status": "HOLIDAY",
          "note": "Feast of the Immaculate Conception",
          "meet_link": null,
          "original": null,
          "overwrite": null,
          "time_status": "UPCOMING",
          "room_other": null,
          "from_attendance": false
        }
      ],
      "Wednesday": [
        {
          "meeting_slot_id": 2,
          "offering_id": 1,
          "subject_code": "IT 101",
          "subject_title": "Introduction to Computing",
          "units": 3,
          "section_code": "IT1X",
          "teacher": "One S. Faculty",
          "slot_type": "LEC",
          "day_of_week": 3,
          "day_name": "Wednesday",
          "date": "2026-12-09",
          "start_time": "08:00",
          "end_time": "09:00",
          "room": {
            "id": 1,
            "code": "RM-101",
            "name": "Room 101"
          },
          "status": "SCHEDULED",
          "note": null,
          "meet_link": null,
          "original": null,
          "overwrite": null,
          "time_status": "UPCOMING",
          "room_other": null,
    
```
