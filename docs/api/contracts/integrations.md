# API contract — Outside services: public config, integrations, imports (Sheets/CSV), exports

Owner: L (leader) · Status: **implemented** (generated from the code on 2026-12-05)

Conventions (envelope, error codes, auth, time grid): see [`_conventions.md`](_conventions.md).

## Endpoints

| Method | Path | Controller action |
|---|---|---|
| GET | `/api/v1/config` (**public**, no login) | `ConfigController::show` |
| GET | `/api/v1/integrations` | `IntegrationController::index` |
| POST | `/api/v1/integrations/test-email` | `IntegrationController::testEmail` |
| POST | `/api/v1/integrations/calendar-sync` | `IntegrationController::calendarSync` |
| POST | `/api/v1/imports/{type}` | `ImportController::store` |
| GET | `/api/v1/exports/{report}` | `ExportController::show` |
| POST | `/api/v1/exports/{report}` | `ExportController::store` |

`PUT` routes also accept `PATCH` (partial update).

## IntegrationController

```text
Outside services, for the Admin (settings.manage):
  GET  /integrations                 drivers (fake/real), calendar sync health, recent failures
  POST /integrations/test-email      {"to"?}  send a test email now (checks the Brevo key + verified sender)
  POST /integrations/calendar-sync   {"full"?: true}  run the shared-calendar sync now (it also runs once a
                                     minute); full = send every event again (after events were deleted in Google)
```

## ImportController

```text
POST /imports/{type}   type = rooms | schedule   (Admin, settings.manage)
  {"source": "sheets", "range"?: "schedule", "strict"?: false}   from the Google Sheet (GOOGLE_SHEETS_SCHEDULE_ID)
  {"source": "csv", "csv": "<file text>", "strict"?: false}       CSV upload fallback
All-or-nothing; 422 IMPORT_ROW_INVALID names the row. Weekly clashes come back
as warnings (or stop the import with strict = true).
```

## ExportController

```text
Reports as tables (Program Head, Admin — reports.view):
  GET  /exports/{report}?format=csv&…   CSV download (fallback, no Google needed)
  GET  /exports/{report}&…              the same table as JSON (for previews)
  POST /exports/{report}  {…filters}    write it to its own tab of the Google Sheet
report = daily | teaching-load | faculty-activity | room-usage | petition-demand
```

## How the outside services are wired (for the front end)
- **Email:** every notification also goes by email (Brevo) when the admin setting `email_notifications` is on. No page work needed.
- **Shared calendar:** approved bookings and scheduled petition classes appear on ONE shared Google Calendar (never users' own). Offer a link or embed of that calendar if wanted.
- **Holidays:** the admin's Blocked Dates page has a "Sync holidays" button → `POST /blocked-dates/sync {"year"}`; 502 `HOLIDAY_SERVICE_DOWN` = show the message and let them add dates by hand.
- **Imports:** Admin → `POST /imports/rooms|schedule` with `{"source":"sheets"}` (the configured Google Sheet) or `{"source":"csv","csv":"<file text>"}` (file upload read in the browser). Show `warnings` (row numbers) after success; 422 `IMPORT_ROW_INVALID` names the bad row.
- **Exports:** Program Head/Admin → "Download CSV" = `GET /exports/{report}?format=csv&…` (a normal link); "Send to Google Sheet" = `POST /exports/{report}` → show `link`.
- **reCAPTCHA:** the login page reads `GET /config` → when `recaptcha.enabled`, show the widget with `recaptcha.site_key`; the form sends `g-recaptcha-response` to `/auth/google`.
- **Admin → Integrations page:** `GET /integrations` (drivers fake/real, calendar health, recent failures), "Send test email", "Sync calendar now" (`{"full": true}` = resend everything).

## Example responses (real, from the seed data)

**GET /config (public, no login needed)** — as `student1`

```json
{
  "ok": true,
  "data": {
    "app_name": "SPACE",
    "school_domain": "school.edu.ph",
    "auth": "dev",
    "recaptcha": {
      "enabled": false,
      "site_key": null
    },
    "time_grid": {
      "step_minutes": 15,
      "from": "07:00",
      "to": "22:00"
    },
    "timezone": "Asia/Manila"
  },
  "meta": {}
}
```

**GET /integrations** — as `admin`

```json
{
  "ok": true,
  "data": {
    "drivers": {
      "auth": "dev",
      "mail": "fake",
      "calendar": "fake",
      "sheets": "fake",
      "holidays": "fake",
      "recaptcha": "fake"
    },
    "email_notifications": true,
    "mail_from": null,
    "calendar_id_set": false,
    "sheet_id_set": false,
    "recaptcha": {
      "enabled": false
    },
    "calendar": {
      "events": 1,
      "synced": 1,
      "failing": 0,
      "last_synced_at": "2026-12-06 14:07:31",
      "recent_errors": []
    },
    "recent_failures": [
      "2026-12-06 14:06:44 EmailNotificationObserver on notification: Could not reach http://127.0.0.1:9/v3/smtp/email: Failed to connect to 127.0.0.1 port 9 after 0 ms: Couldn't connect to server"
    ]
  },
  "meta": {}
}
```

**GET /exports/teaching-load (JSON preview; add ?format=csv to download)** — as `programhead`

```json
{
  "ok": true,
  "data": {
    "title": "Teaching load",
    "rows": [
      [
        "Teacher",
        "Subjects",
        "Students",
        "Units",
        "Subject list"
      ],
      [
        "One S. Faculty",
        2,
        2,
        6,
        "IT 101 IT1X (2); IT 101 IT1Y (0)"
      ],
      [
        "Two Faculty Jr.",
        1,
        2,
        3,
        "IT 103 IT1X (2)"
      ]
    ]
  },
  "meta": {}
}
```
