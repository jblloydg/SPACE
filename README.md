# SPACE
**Scheduling Platform for Academic Classes and Events**

A web-based class schedule tracking, attendance, room reservation and petition class management system for the IT Program of DOrSU.

> Status: **v1.0.0 in planning.** Project scaffold comes next (Brief 00).

## Stack
PHP 8 (OOP, MVC, Composer) · MySQL 8 · HTML5 / CSS3 / JavaScript (ES6) · Bootstrap 5 · Chart.js · XAMPP

**APIs:** Google OAuth 2.0 · Google Calendar · Google Sheets · Brevo · Nager.Date · Google reCAPTCHA

## Start here
- **`CLAUDE.md`**: the master project guide (requirements, features, rules, stack, database, API, workflow). Claude Code reads it automatically.
- **`docs/planning/SPACE-Role-Assignments.md`**: who builds what.
- **`docs/planning/SPACE-Member-Prompts.md`**: copy your own block into your AI assistant.
- **`docs/planning/SPACE-Master-Prompt-Short.md`**: paste this first if your AI doesn't read `CLAUDE.md`.
- **`docs/planning/COMMUNICATION.md`**: how we communicate (group chat templates, handovers, GitHub issues, working with AI).
- **`CLAUDE.md` §20**: anti-bottleneck rules (contracts first, mocks, fake adapters, dev-only login, who owns what). **§21**: current status and next steps.

## Setup (once the scaffold is pushed)
1. Clone into `C:\xampp\htdocs\` (so the folder is `C:\xampp\htdocs\SPACE`).
2. Copy `.env.example` to `.env`. Keep all drivers on `fake`/`dev`: you can work without any Google or Brevo keys. **Never commit `.env`.**
3. Run `composer install`.
4. Create the MySQL database `space` in phpMyAdmin and run the migrations.

## Repositories
| Repo | Who works here |
|---|---|
| `SPACE-FE` | Front-end pair |
| `SPACE-BE` | Back-end pair |
| `SPACE` | Integration hub (leader writes; everyone pulls `upstream/dev`) |

Team repos hand finished work over through their `main`; the leader integrates it here. Full rules: `CLAUDE.md` §22.

## Branches
| Branch | Purpose |
|---|---|
| `main` | Current approved release |
| `release` | Release candidate |
| `stable` | Last known-good build (rollback) |
| `dev` | Integration of finished features |
| `feature/<fe\|be\|lead>-<name>` | Your work (in your team repo); Pull Request into your team's `dev` |

`release` and `stable` exist only in `SPACE`. Only the project leader writes to `SPACE`.

## Team rules
- Work in your **team repo** on your own `feature/` branch. Merge `upstream/dev` often, push when done, open a Pull Request; your partner reviews.
- Never commit `.env`, keys, passwords or real personal data. Use placeholder data.
- AI use is allowed and is declared in the documentation. You must understand and be able to explain your code.
