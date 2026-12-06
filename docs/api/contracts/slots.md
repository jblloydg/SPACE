# API contract — Class on/off toggle (release), moved / online class, overwrite a class date

Owner: BE-2 · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| POST | `/api/v1/meeting-slots/{id}/release` | `SlotController::release` |
| DELETE | `/api/v1/meeting-slots/{id}/release` | `SlotController::unrelease` |
| POST | `/api/v1/meeting-slots/{id}/changes` | `SlotController::change` |
| POST | `/api/v1/meeting-slots/{id}/overwrite` | `OverwriteController::overwriteClass` |
| GET | `/api/v1/slot-changes` | `SlotController::changes` |
| DELETE | `/api/v1/slot-changes/{id}` | `SlotController::undoChange` |
| GET | `/api/v1/slot-releases` | `SlotController::releases` |

`PUT` routes also accept `PATCH` (partial update).

## SlotController

```text
One-date changes to a class, by its teacher.
  POST   /meeting-slots/{id}/release   {"date","scope"?:"DATE|WEEKLY","reason"?}  class OFF — "There's no class in this hour"
                                       (anonymous, no notification). WEEKLY = that date and every later one this term.
  DELETE /meeting-slots/{id}/release   ?date=&scope=DATE|WEEKLY   class back ON; if the room was booked meanwhile,
                                       the teacher joins the queue (status QUEUED) and the class returns when it frees up
  POST   /meeting-slots/{id}/changes   {"date","change_type":"MOVED","room_id"?,"start_time"?,"end_time"?,"reason"?}
                                       {"date","change_type":"ONLINE","meet_link"?:"https://meet.google.com/…","reason"?}
  GET    /slot-changes                 ?meeting_slot_id&date&change_type&mine=1
  DELETE /slot-changes/{id}            undo a move / online change
  GET    /slot-releases                ?date_from&date_to  Program Head/admin see who released; teachers see their own
```

## OverwriteController

```text
/api/v1/overwrites — "Overwritten · Scheduled · (name)" (CLAUDE.md §4.9, decisions Dec 5).
  GET  /overwrites            the ones I am part of (Reserved or Scheduled); admin: all  ?status&date&room_id&source
  GET  /overwrites/{id}       with the full chain (original -> A -> B …)
  POST /overwrites/{id}/undo  {"note"?} only Scheduled or Reserved — never the Program Head
  POST /meeting-slots/{id}/overwrite  {"date","reason","type"?,"purpose"?}  take one date of someone's class
```

## Example responses (real, from the seed data)

**GET /slot-releases** — as `programhead`

```json
{
  "ok": true,
  "data": [],
  "meta": {}
}
```
