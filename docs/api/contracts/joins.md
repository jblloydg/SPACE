# API contract — Join requests and enrollments

Owner: BE-1 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/join-requests` | `JoinRequestController::index` |
| GET | `/api/v1/join-requests/{id}` | `JoinRequestController::show` |
| POST | `/api/v1/join-requests` | `JoinRequestController::store` |
| PUT | `/api/v1/join-requests/{id}` | `JoinRequestController::update` |
| DELETE | `/api/v1/join-requests/{id}` | `JoinRequestController::destroy` |
| POST | `/api/v1/join-requests/{id}/confirm` | `JoinRequestController::confirm` |
| POST | `/api/v1/join-requests/{id}/reject` | `JoinRequestController::reject` |
| GET | `/api/v1/enrollments` | `EnrollmentController::index` |
| GET | `/api/v1/enrollments/{id}` | `EnrollmentController::show` |
| POST | `/api/v1/enrollments` | `EnrollmentController::store` |
| PUT | `/api/v1/enrollments/{id}` | `EnrollmentController::update` |
| DELETE | `/api/v1/enrollments/{id}` | `EnrollmentController::destroy` |

`PUT` routes also accept `PATCH` (partial update).

## JoinRequestController

```text
/api/v1/join-requests
  POST {"request_type":"REGULAR","section_id":1}     join a whole section
  POST {"request_type":"IRREGULAR","offering_id":4}  join one offering
  POST /{id}/confirm  {"note": "..."}   adviser, assigned teacher or mayor
  POST /{id}/reject   {"note": "..."}
  DELETE /{id}                          student cancels own pending request
```

## EnrollmentController

```text
/api/v1/enrollments — class lists.
Normally created by confirming a join request; POST is the adviser's direct add.
DELETE = remove (soft): batch adviser or assigned teacher only, never the mayor.
```

## Example responses (real, from the seed data)

**GET /join-requests** — as `admin`

```json
{
  "ok": true,
  "data": [
    {
      "id": 3,
      "student_id": 8,
      "request_type": "IRREGULAR",
      "section_id": null,
      "offering_id": 4,
      "status": "PENDING",
      "message": null,
      "decided_by": null,
      "decided_at": null,
      "decision_note": null,
      "created_at": "2026-12-06 14:07:31",
      "updated_at": "2026-12-06 14:07:31",
      "last_name": "Student",
      "first_name": "Two",
      "email": "student2@school.edu.ph",
      "student_number": "2025-0003",
      "target_section_id": 2,
      "section_code": "IT1Y",
      "term_id": 1,
      "adviser_id": 3,
      "mayor_id": null,
      "teacher_id": 4,
      "subject_code": "IT 101",
      "subject_title": "Introduction to Computing",
      "can_decide": true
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
