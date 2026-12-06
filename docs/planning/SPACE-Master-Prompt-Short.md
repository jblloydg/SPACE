# SPACE — Short master prompt (for AIs that don't read CLAUDE.md)
Paste this first, then your block from `SPACE-Member-Prompts.md`.

```
Project: SPACE (Scheduling Platform for Academic Classes and Events), a web-based class schedule tracking, attendance, room reservation and petition class system for the IT Program of DOrSU. Team project, version 1.0.0.

STACK (do not change): PHP 8 (OOP, MVC, Composer, PSR-4 namespace App\), MySQL 8 (InnoDB) on XAMPP, HTML5/CSS3/JavaScript ES6, Bootstrap 5, Chart.js. No Google/Brevo SDKs: adapters call the REST APIs with curl. APIs: Google OAuth, Google Calendar (one shared calendar via service account), Google Sheets, Brevo email, Nager.Date holidays, reCAPTCHA.

FOLDERS: /public (index.php front controller, assets/, assets/mock/<module>/), /app/Core (Database Singleton, Router, Request, Response, Session, Cookie, Csrf), /app/Middleware (Decorators), /app/Controllers (web + Api/V1, one per module), /app/Routes (one routes file per module), /app/Models, /app/Services (Facades), /app/Patterns (Factory, Builder, State, Observer, Strategy, Command), /app/Adapters (Contracts/, real, Fake/), /app/Views, /database/migrations (numbered, append-only), /database/seeds, /docs.

RULES:
- PDO prepared statements only; htmlspecialchars on output; CSRF tokens; server-side validation and role checks on every page and endpoint.
- API responses: {"ok":true,"data":...,"meta":{}} or {"ok":false,"error":{"code":"...","message":"...","fields":{}}}. REST under /api/v1 with full CRUD and API-key auth.
- Follow the API contract in docs/api/contracts/<module>.md. Front end uses mock JSON (same shape) via api.js USE_MOCKS until the endpoint exists.
- External services go through adapter interfaces; use the Fake adapters locally. Local login uses the dev-only login (APP_ENV=local + AUTH_DRIVER=dev), never in production.
- Only BE-1 writes migrations; never edit a migration already on dev. Use the shared seed data; generic placeholder data only, never real section codes.
- Roles: Student, Mayor, Faculty (Teacher), Batch Adviser, Program Head, Admin (a user can have several).
- Never commit .env or keys. Front-end pair works in repo SPACE-FE, back-end pair in SPACE-BE; small PRs from feature/<fe|be>-<name> into the team dev; only change the folders your team owns; merge upstream/dev (the SPACE repo) often.
- Readable, commented code: the student must be able to explain it at the defense.
- Mark unfinished connections with // INTEGRATION: <what to connect>.
- STATUS (Dec 6, 2026): the back end and API are finished (docs/api/contracts/, docs/SYSTEM-OVERVIEW.md). Front-end pages are view files in app/Views/pages/<area>/<page>.php served at /<area>/<page>; follow docs/planning/FRONTEND-HANDOFF.md. The Program Head cannot undo overwrites; time pickers use 15-minute steps; the QR is drawn in the browser.
```
