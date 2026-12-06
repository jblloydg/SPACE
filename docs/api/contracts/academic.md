# API contract — Terms, pre-electives, sections, subjects, offerings, meeting slots

Owner: BE-1 (slots: BE-2) · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/terms` | `TermController::index` |
| GET | `/api/v1/terms/{id}` | `TermController::show` |
| POST | `/api/v1/terms` | `TermController::store` |
| PUT | `/api/v1/terms/{id}` | `TermController::update` |
| DELETE | `/api/v1/terms/{id}` | `TermController::destroy` |
| POST | `/api/v1/terms/{id}/activate` | `TermController::activate` |
| GET | `/api/v1/pre-electives` | `PreElectiveController::index` |
| GET | `/api/v1/pre-electives/{id}` | `PreElectiveController::show` |
| POST | `/api/v1/pre-electives` | `PreElectiveController::store` |
| PUT | `/api/v1/pre-electives/{id}` | `PreElectiveController::update` |
| DELETE | `/api/v1/pre-electives/{id}` | `PreElectiveController::destroy` |
| GET | `/api/v1/sections/preview-code` | `SectionController::previewCode` |
| GET | `/api/v1/sections` | `SectionController::index` |
| GET | `/api/v1/sections/{id}` | `SectionController::show` |
| POST | `/api/v1/sections` | `SectionController::store` |
| PUT | `/api/v1/sections/{id}` | `SectionController::update` |
| DELETE | `/api/v1/sections/{id}` | `SectionController::destroy` |
| GET | `/api/v1/subjects` | `SubjectController::index` |
| GET | `/api/v1/subjects/{id}` | `SubjectController::show` |
| POST | `/api/v1/subjects` | `SubjectController::store` |
| PUT | `/api/v1/subjects/{id}` | `SubjectController::update` |
| DELETE | `/api/v1/subjects/{id}` | `SubjectController::destroy` |
| GET | `/api/v1/offerings` | `OfferingController::index` |
| GET | `/api/v1/offerings/{id}` | `OfferingController::show` |
| POST | `/api/v1/offerings` | `OfferingController::store` |
| PUT | `/api/v1/offerings/{id}` | `OfferingController::update` |
| DELETE | `/api/v1/offerings/{id}` | `OfferingController::destroy` |
| POST | `/api/v1/offerings/{id}/claim` | `OfferingController::claim` |
| POST | `/api/v1/offerings/{id}/unclaim` | `OfferingController::unclaim` |
| POST | `/api/v1/offerings/{id}/reassign` | `OfferingController::reassign` |
| GET | `/api/v1/meeting-slots` | `MeetingSlotController::index` |
| GET | `/api/v1/meeting-slots/{id}` | `MeetingSlotController::show` |
| POST | `/api/v1/meeting-slots` | `MeetingSlotController::store` |
| PUT | `/api/v1/meeting-slots/{id}` | `MeetingSlotController::update` |
| DELETE | `/api/v1/meeting-slots/{id}` | `MeetingSlotController::destroy` |

`PUT` routes also accept `PATCH` (partial update).

## TermController

```text
/api/v1/terms
```

## PreElectiveController

```text
/api/v1/pre-electives  (BAN, MGD, MMD, ...)
```

## SectionController

```text
/api/v1/sections
The code is generated (IT1X / ITBAN3X) unless the adviser types one.
```

## SubjectController

```text
/api/v1/subjects — the course catalog (full CRUD: admin and Program Head).
Each subject has a system tracing number (SUBJ-0001), a description and a
type: LECTURE, LABORATORY or LEC_LAB. DELETE only hides it.
?include_hidden=1 (managers) also lists hidden subjects.
```

## OfferingController

```text
/api/v1/offerings — "section X takes subject Y".
The batch adviser creates offerings; teachers claim them.
```

## MeetingSlotController

```text
/api/v1/meeting-slots — weekly day/time/room pattern of an offering.
```

## Example responses (real, from the seed data)

**GET /subjects** — as `student1`

```json
{
  "ok": true,
  "data": [
    {
      "id": 1,
      "subject_no": "SUBJ-0001",
      "code": "IT 101",
      "title": "Introduction to Computing",
      "description": "Placeholder description",
      "subject_type": "LEC_LAB",
      "units": "3.0",
      "lecture_hours": "2.0",
      "lab_hours": "3.0",
      "year_level": 1,
      "semester": "FIRST",
      "pre_elective_id": null,
      "is_active": 1,
      "deleted_at": null,
      "created_at": "2026-12-06 14:07:31",
      "updated_at": "2026-12-06 14:07:31"
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 1,
    "total": 4,
    "total_pages": 4
  }
}
```

**GET /offerings** — as `student1`

```json
{
  "ok": true,
  "data": [
    {
      "id": 1,
      "section_id": 1,
      "subject_id": 1,
      "teacher_id": 4,
      "claimed_at": "2026-12-06 14:07:31",
      "assigned_by": 3,
      "capacity": null,
      "created_at": "2026-12-06 14:07:31",
      "updated_at": "2026-12-06 14:07:31",
      "section_code": "IT1X",
      "term_id": 1,
      "year_level": 1,
      "adviser_id": 3,
      "subject_code": "IT 101",
      "subject_title": "Introduction to Computing",
      "units": "3.0",
      "teacher_name": "Faculty, One",
      "enrolled_count": 2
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

**GET /meeting-slots** — as `student1`

```json
{
  "ok": true,
  "data": [
    {
      "id": 1,
      "offering_id": 1,
      "day_of_week": 1,
      "start_time": "08:00:00",
      "end_time": "10:00:00",
      "room_id": 1,
      "slot_type": "LEC",
      "created_at": "2026-12-06 14:07:31",
      "updated_at": "2026-12-06 14:07:31",
      "room_code": "RM-101",
      "room_name": "Room 101",
      "section_id": 1,
      "teacher_id": 4,
      "term_id": 1,
      "adviser_id": 3
    }
  ],
  "meta": {
    "page": 1,
    "per_page": 1,
    "total": 6,
    "total_pages": 6
  }
}
```
