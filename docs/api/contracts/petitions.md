# API contract — Petitions, announcements, approvals inbox

Owner: BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/petitions/demand` | `PetitionController::demandBySubject` |
| GET | `/api/v1/petitions` | `PetitionController::index` |
| POST | `/api/v1/petitions` | `PetitionController::store` |
| GET | `/api/v1/petitions/{id}` | `PetitionController::show` |
| GET | `/api/v1/petitions/{id}/demand` | `PetitionController::demand` |
| POST | `/api/v1/petitions/{id}/sign` | `PetitionController::sign` |
| DELETE | `/api/v1/petitions/{id}/sign` | `PetitionController::unsign` |
| POST | `/api/v1/petitions/{id}/open` | `PetitionController::open` |
| POST | `/api/v1/petitions/{id}/claim` | `PetitionController::claim` |
| POST | `/api/v1/petitions/{id}/confirm-claim` | `PetitionController::confirmClaim` |
| POST | `/api/v1/petitions/{id}/schedule` | `PetitionController::schedule` |
| POST | `/api/v1/petitions/{id}/close` | `PetitionController::close` |
| POST | `/api/v1/petitions/{id}/cancel` | `PetitionController::cancel` |
| GET | `/api/v1/announcements` | `AnnouncementController::index` |
| GET | `/api/v1/announcements/{id}` | `AnnouncementController::show` |
| POST | `/api/v1/announcements` | `AnnouncementController::store` |
| PUT | `/api/v1/announcements/{id}` | `AnnouncementController::update` |
| DELETE | `/api/v1/announcements/{id}` | `AnnouncementController::destroy` |
| GET | `/api/v1/approvals` | `ApprovalController::index` |

`PUT` routes also accept `PATCH` (partial update).

## PetitionController

```text
/api/v1/petitions — petition / summer classes (CLAUDE.md §4.12). Demand only, not enrollment.
  GET    /petitions                      ?term_id&status&subject_id&kind&mine=1
  GET    /petitions/demand               ?term_id   petitioners per subject (chart)
  POST   /petitions                      student {"subject_id","kind":"SUMMER|REGULAR","term_id"?,
                                                  "availability":[{"day_of_week":2,"start_time":"13:00","end_time":"17:00"}],"note"?}
  GET    /petitions/{id}                 (+ demand / best slots for the Program Head)
  GET    /petitions/{id}/demand          ?minutes=90  best slots ("fits 22 of 27") + heat map
  POST   /petitions/{id}/sign            student {"availability":[…],"note"?}
  DELETE /petitions/{id}/sign            withdraw my signature
  POST   /petitions/{id}/open            Program Head
  POST   /petitions/{id}/claim           teacher (first claim wins)
  POST   /petitions/{id}/confirm-claim   Program Head {"accept":true|false}
  POST   /petitions/{id}/schedule        Program Head {"room_id","day_of_week","start_time","end_time","section_id"?}
  POST   /petitions/{id}/close           Program Head
  POST   /petitions/{id}/cancel          Program Head (or the creator if alone) {"note"?}
```

## AnnouncementController

```text
/api/v1/announcements — shown on dashboards; Program Head and admin post them.
  GET    /announcements        current ones for my audience (?all=1 for managers: incl. expired/hidden)
  POST   /announcements        {"title","body","audience":"ALL|STUDENTS|FACULTY","expires_at"?,"notify"?:true}
  GET    /announcements/{id}
  PUT    /announcements/{id}
  DELETE /announcements/{id}   hides it
```

## ApprovalController

```text
GET /api/v1/approvals — one inbox of things waiting for MY decision
(computed, not a separate table):
  Program Head / admin: room requests that need approval, petitions that reached
                        their threshold (open them), petition claims to confirm
  anyone:               new requests on slots I hold through an overwrite (Scheduled)
```

## Example responses (real, from the seed data)

**GET /petitions** — as `student1`

```json
{
  "ok": true,
  "data": [
    {
      "id": 1,
      "term": {
        "id": 2,
        "label": "2nd Sem 2026-2027"
      },
      "subject": {
        "id": 3,
        "code": "IT 103",
        "title": "Discrete Mathematics"
      },
      "kind": "REGULAR",
      "status": "OPEN",
      "status_note": null,
      "signature_count": 2,
      "min_required": 3,
      "progress": 67,
      "i_signed": true,
      "claimed_by": null,
      "claim_confirmed": false,
      "offering_id": null,
      "created_at": "2026-12-05 20:19:04"
    }
  ],
  "meta": {}
}
```

**GET /approvals** — as `programhead`

```json
{
  "ok": true,
  "data": {
    "reservations": [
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
        "created_at": "2026-12-05 20:19:04"
      },
      {
        "id": 2,
        "type": "DEFENSE",
        "type_label": "Defense / presentation",
        "room": {
          "id": 4,
          "room_no": "RM-0004",
          "code": "LAB-202",
          "name": "Computer Lab 2"
        },
        "date": "2026-12-10",
        "start_time": "13:00",
        "end_time": "15:00",
        "purpose": "Capstone title defense",
        "offering_id": null,
        "subject_code": null,
        "section_id": null,
        "section_code": null,
        "requested_by": 5,
        "holder": {
          "id": 5,
          "name": "Two Faculty Jr."
        },
        "source": "DIRECT",
        "holder_label": "Reserved · Two Faculty Jr.",
        "on_overwrite_id": null,
        "status": "PENDING",
        "decided_by": null,
        "decided_at": null,
        "decision_note": null,
        "cancel_reason": null,
        "created_at": "2026-12-05 20:19:04"
      }
    ],
    "overwrite_requests": [],
    "petitions_to_open": [],
    "petition_claims": []
  },
  "meta": {
    "total": 2
  }
}
```
