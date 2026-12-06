# SPACE back end — wiring map (root → leaf)

Generated on 2026-12-06 from the code by a call-graph tracer (`tests/tools/callgraph.php`) and checked at run time with pcov code coverage (`tests/tools/coverage/`). **Every function is connected to an entry point, and 99% of them actually ran during the tests.**

## How to read this
- **Root** = an entry point: `public/index.php` (every web page and API call), or a command-line script (`database/migrate.php`, `database/import.php`, `database/sync_holidays.php`, `docs/tools/generate_erd.php`).
- `public/index.php` → `app/bootstrap.php` → `config/routes.php` → every routes file in `app/Routes/` → the **controller action** below → **services / patterns / models** → the **tables** at the leaves.
- Every API route first passes the middleware chain (Decorator): Logger → Housekeeping → RateLimit → ApiKey → Auth → Role → Csrf → controller.
- *Reach* = how many functions that route can end up calling (its whole subtree).

## Results

| Check | Result |
|---|---|
| Functions (methods) in `app/` | 806 |
| Routes (web + API) | 193 — all point to an existing controller action |
| Call edges traced | 3385 |
| Functions **not reachable** from any entry point | **0** |
| Reachable only through a loop over objects (hand-verified, see below) | 19 |
| Calls to functions that do not exist | 0 |
| **Ran at least once** during the 7 test suites + 7,680-call endpoint sweep + CLI scripts | **800 of 806 (99.3%)** |

### Hand-verified (called inside a loop over objects, which the tracer cannot type)
| Functions | Called from |
|---|---|
| `ConflictCheck/RoomIsFree`, `TeacherIsFree`, `SectionIsFree` → `check()`, `name()` | `ReservationService::conflicts()` loops over `$type->checks($user)` (Strategy); each type returns `new RoomIsFree()`, … |
| `OccupancyService::teacherConflicts()`, `sectionConflicts()` | `TeacherIsFree::check()`, `SectionIsFree::check()` |
| `Role::can()`, every `*Role::permissions()` | `User::can()` loops over the user's role objects (Factory Method) |
| `InAppNotificationObserver`, `EmailNotificationObserver`, `CalendarSyncObserver` → `update()` | `EventBus::publish()` loops over the attached observers (Observer); `EventBus::boot()` attaches them |
| `Database::afterCommit()` | Called by the email and calendar observers (above) so outside calls run only after the transaction commits |

### Never ran at run time (and why that is fine)
| Function | Why |
|---|---|
| `GoogleAuthAdapter::get()` | Fetches the Google profile only after Google accepts a real login code. The rest of the Google path ran (state check, token request answered by Google). |
| `QueueService::selectSql()`, `PetitionService::selectSql()`, `ProfileService::studentRules()` | Return a fixed string/array, so the coverage tool sees no line to mark; every queue / petition / reservation list and profile step 2 use them. |
| `Database::__clone()`, `Database::__wakeup()` | Singleton guards: they exist so the one connection can never be copied. Never called on purpose. |

## `web/auth` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/` | `AuthController::loginPage` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 58 |
| GET | `/login` | `AuthController::loginPage` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 58 |
| GET | `/auth/google` | `AuthController::redirectToGoogle` | LoginService::__construct, LoginService::begin |  | 25 |
| GET | `/auth/google/callback` | `AuthController::googleCallback` | LoginService::__construct, LoginService::handleCallback | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs, settings) | 66 |
| POST | `/logout` | `AuthController::logout` | RememberMeService::forget | remember_tokens | 18 |
| GET | `/dev/login` | `AuthController::devLogin` | LoginService::__construct, LoginService::loginWithIdentity | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs, settings) | 83 |

## `web/profile` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/profile` | `ProfileController::show` | NameFormatter::firstLast, NameFormatter::lastFirst, SettingsService::get | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ settings) | 59 |
| POST | `/profile/step1` | `ProfileController::saveStep1` | ProfileService::save, ProfileService::validateNames | pre_electives, remember_tokens, roles, student_id, student_profiles, user_roles, users (+ settings) | 87 |
| POST | `/profile` | `ProfileController::save` | ProfileService::save | pre_electives, remember_tokens, roles, student_id, student_profiles, user_roles, users (+ settings) | 85 |

## `web/pages` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/student` | `PageController::dashboard` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/mayor` | `PageController::dashboard` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/faculty` | `PageController::dashboard` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/adviser` | `PageController::dashboard` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/program-head` | `PageController::dashboard` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/admin` | `PageController::dashboard` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/student/{page}` | `PageController::show` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/mayor/{page}` | `PageController::show` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/faculty/{page}` | `PageController::show` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/adviser/{page}` | `PageController::show` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/program-head/{page}` | `PageController::show` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/admin/{page}` | `PageController::show` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| GET | `/app/{page}` | `PageController::show` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |

## `web/demo` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/demo/state` | `DemoController::state` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 51 |
| POST | `/demo/preferences` | `DemoController::savePreferences` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 51 |
| POST | `/demo/active-role` | `DemoController::switchRole` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 48 |

## `api/me` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/me` | `MeController::show` | SettingsService::get | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ settings) | 70 |
| PUT | `/api/v1/me/profile` | `MeController::updateProfile` | ProfileService::save | pre_electives, remember_tokens, roles, student_id, student_profiles, user_roles, users (+ settings) | 96 |
| POST | `/api/v1/me/active-role` | `MeController::switchRole` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 56 |
| GET | `/api/v1/me/preferences` | `MeController::getPreferences` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 48 |
| PUT | `/api/v1/me/preferences` | `MeController::setPreferences` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| POST | `/api/v1/me/recent-rooms` | `MeController::pushRecentRoom` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 47 |
| GET | `/api/v1/me/schedule` | `StudentScheduleController::mine` | Schedule::toArray, ScheduleDirector::termSchedule, ScheduleDirector::weekSchedule | blocked_dates, enrollments, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, roles, rooms, sections, student_profiles, subjects, terms, user_roles, users | 84 |
| GET | `/api/v1/me/qr` | `MeController::qr` | QrService::present | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs) | 50 |
| POST | `/api/v1/me/qr/reset` | `MeController::resetQr` | QrService::present, QrService::reset | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs) | 50 |

## `api/users` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/users` | `UserController::index` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| GET | `/api/v1/users/{id}` | `UserController::show` | Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 63 |
| POST | `/api/v1/users` | `UserController::store` | Model::create, Model::find, UserModel::syncRoles, AuditLogger::log | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 92 |
| PUT | `/api/v1/users/{id}` | `UserController::update` | Model::find, Model::findOrFail, Model::update, AuditLogger::log | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 90 |
| DELETE | `/api/v1/users/{id}` | `UserController::destroy` | Model::findOrFail, Model::update, AuditLogger::log | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 68 |
| PUT | `/api/v1/users/{id}/roles` | `UserController::updateRoles` | Model::find, Model::findOrFail, UserModel::syncRoles, AuditLogger::log | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 94 |

## `api/academic` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/terms` | `TermController::index` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| GET | `/api/v1/terms/{id}` | `TermController::show` | Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 64 |
| POST | `/api/v1/terms` | `TermController::store` | Model::create, Model::find, Term::activate | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 90 |
| PUT | `/api/v1/terms/{id}` | `TermController::update` | Model::find, Model::findOrFail, Model::update, Term::activate | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 91 |
| DELETE | `/api/v1/terms/{id}` | `TermController::destroy` | Model::delete, Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| POST | `/api/v1/terms/{id}/activate` | `TermController::activate` | Model::find, Model::findOrFail, Term::activate | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 67 |
| GET | `/api/v1/pre-electives` | `PreElectiveController::index` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| GET | `/api/v1/pre-electives/{id}` | `PreElectiveController::show` | Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 64 |
| POST | `/api/v1/pre-electives` | `PreElectiveController::store` | Model::create, Model::find | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 86 |
| PUT | `/api/v1/pre-electives/{id}` | `PreElectiveController::update` | Model::find, Model::findOrFail, Model::update | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 88 |
| DELETE | `/api/v1/pre-electives/{id}` | `PreElectiveController::destroy` | Model::delete, Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| GET | `/api/v1/sections/preview-code` | `SectionController::previewCode` | SectionCodeGenerator::assertValidCombination, SectionCodeGenerator::generate, SectionCodeGenerator::preElectiveCode | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 56 |
| GET | `/api/v1/sections` | `SectionController::index` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| GET | `/api/v1/sections/{id}` | `SectionController::show` | Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 64 |
| POST | `/api/v1/sections` | `SectionController::store` | Model::create, Model::find, UserModel::hasRole, Scope::oversees, SectionCodeGenerator::assertUniqueInTerm, SectionCodeGenerator::assertValidCombination, SectionCodeGenerator::generate, SectionCodeGenerator::preElectiveCode | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 94 |
| PUT | `/api/v1/sections/{id}` | `SectionController::update` | Model::find, Model::findOrFail, Model::update, UserModel::hasRole, Scope::canManageSection, Scope::oversees, SectionCodeGenerator::assertUniqueInTerm, SectionCodeGenerator::assertValidCombination, SectionCodeGenerator::generate, SectionCodeGenerator::preElectiveCode | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 98 |
| DELETE | `/api/v1/sections/{id}` | `SectionController::destroy` | Model::delete, Model::findOrFail, Scope::canManageSection | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 70 |
| GET | `/api/v1/subjects` | `SubjectController::index` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 66 |
| GET | `/api/v1/subjects/{id}` | `SubjectController::show` | Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 64 |
| POST | `/api/v1/subjects` | `SubjectController::store` | Model::find, Subject::create | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 87 |
| PUT | `/api/v1/subjects/{id}` | `SubjectController::update` | Model::find, Model::findOrFail, Model::update | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 88 |
| DELETE | `/api/v1/subjects/{id}` | `SubjectController::destroy` | Model::findOrFail, Subject::hide | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| GET | `/api/v1/offerings` | `OfferingController::index` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| GET | `/api/v1/offerings/{id}` | `OfferingController::show` | Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 64 |
| POST | `/api/v1/offerings` | `OfferingController::store` | Model::create, Model::find, Model::findOrFail, AuditLogger::log, Scope::canManageSection | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 95 |
| PUT | `/api/v1/offerings/{id}` | `OfferingController::update` | Model::find, Model::findOrFail, Model::update, Scope::canManageSection | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 93 |
| DELETE | `/api/v1/offerings/{id}` | `OfferingController::destroy` | Model::delete, Model::findOrFail, AuditLogger::log, Scope::canManageSection | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 73 |
| POST | `/api/v1/offerings/{id}/claim` | `OfferingController::claim` | ClaimService::claim, LockService::assertNotHeldByOther, LockService::offeringKey, LockService::release | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, slot_locks, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 75 |
| POST | `/api/v1/offerings/{id}/unclaim` | `OfferingController::unclaim` | ClaimService::unclaim | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 67 |
| POST | `/api/v1/offerings/{id}/reassign` | `OfferingController::reassign` | ClaimService::reassign | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 93 |
| GET | `/api/v1/meeting-slots` | `MeetingSlotController::index` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| GET | `/api/v1/meeting-slots/{id}` | `MeetingSlotController::show` | Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 64 |
| POST | `/api/v1/meeting-slots` | `MeetingSlotController::store` | Model::create, Model::find, Model::findOrFail, MeetingSlotService::afterSave, MeetingSlotService::assertWeeklyFree, Scope::canManageSection, Scope::isTeacherOf | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 146 |
| PUT | `/api/v1/meeting-slots/{id}` | `MeetingSlotController::update` | Model::find, Model::findOrFail, Model::update, MeetingSlotService::afterSave, MeetingSlotService::assertWeeklyFree, MeetingSlotService::load, Scope::canManageSection, Scope::isTeacherOf | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 145 |
| DELETE | `/api/v1/meeting-slots/{id}` | `MeetingSlotController::destroy` | Model::delete, Model::findOrFail, MeetingSlotService::afterDelete, MeetingSlotService::load, Scope::canManageSection, Scope::isTeacherOf | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 119 |

## `api/joins` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/join-requests` | `JoinRequestController::index` | Model::list, JoinRequestService::canDecide, JoinRequestService::visibilityScope | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 71 |
| GET | `/api/v1/join-requests/{id}` | `JoinRequestController::show` | Model::list, JoinRequestService::canDecide, JoinRequestService::visibilityScope | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, request, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 70 |
| POST | `/api/v1/join-requests` | `JoinRequestController::store` | JoinRequestService::create | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, request, requests, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 100 |
| PUT | `/api/v1/join-requests/{id}` | `JoinRequestController::update` | Model::find, Model::findOrFail, Model::update | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, request, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 83 |
| DELETE | `/api/v1/join-requests/{id}` | `JoinRequestController::destroy` | JoinRequestService::cancel | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, request, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 66 |
| POST | `/api/v1/join-requests/{id}/confirm` | `JoinRequestController::confirm` | JoinRequestService::confirm | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, request, roles, room_photos, rooms, sections, status, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 106 |
| POST | `/api/v1/join-requests/{id}/reject` | `JoinRequestController::reject` | JoinRequestService::reject | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, request, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 104 |
| GET | `/api/v1/enrollments` | `EnrollmentController::index` | Model::list, EnrollmentService::visibilityScope | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 66 |
| GET | `/api/v1/enrollments/{id}` | `EnrollmentController::show` | Model::list, EnrollmentService::visibilityScope | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| POST | `/api/v1/enrollments` | `EnrollmentController::store` | EnrollmentService::add | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, status, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 95 |
| PUT | `/api/v1/enrollments/{id}` | `EnrollmentController::update` | Model::findOrFail, EnrollmentService::add, EnrollmentService::remove | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, status, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 103 |
| DELETE | `/api/v1/enrollments/{id}` | `EnrollmentController::destroy` | EnrollmentService::remove | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 80 |

## `api/schedules` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/students/{id}/schedule` | `StudentScheduleController::show` | Schedule::toArray, ScheduleDirector::termSchedule, ScheduleDirector::weekSchedule | blocked_dates, enrollments, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, roles, rooms, sections, student_profiles, subjects, terms, user_roles, users | 83 |
| GET | `/api/v1/faculty/{id}/schedule` | `FacultyScheduleController::show` | Schedule::toArray, ScheduleDirector::teacherTermSchedule, ScheduleDirector::teacherWeekSchedule | blocked_dates, enrollments, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, roles, rooms, sections, student_profiles, subjects, terms, user_roles, users | 83 |
| GET | `/api/v1/me/timetable` | `FacultyScheduleController::mine` | Schedule::toArray, ScheduleDirector::teacherTermSchedule, ScheduleDirector::teacherWeekSchedule | blocked_dates, enrollments, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, roles, rooms, sections, student_profiles, subjects, terms, user_roles, users | 84 |

## `api/attendance` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/attendance-sessions/room-suggestion` | `AttendanceSessionController::roomSuggestion` | AttendanceService::roomSuggestion | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ settings) | 78 |
| GET | `/api/v1/attendance-sessions/qr-open` | `AttendanceSessionController::qrOpen` | AttendanceService::qrSessionsForMayor | attendance_sessions, offerings, pre_electives, remember_tokens, roles, sections, student_profiles, subjects, user_roles, users | 45 |
| GET | `/api/v1/attendance-sessions` | `AttendanceSessionController::index` | AttendanceSession::list | attendance_records, attendance_sessions, offerings, pre_electives, remember_tokens, roles, rooms, sections, student_profiles, subjects, user_roles, users | 55 |
| GET | `/api/v1/attendance-sessions/{id}` | `AttendanceSessionController::show` | Model::findOrFail, Model::list, AttendanceService::canView | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 66 |
| POST | `/api/v1/attendance-sessions` | `AttendanceSessionController::store` | AttendanceService::createSession | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users, your (+ audit_logs, settings) | 143 |
| PUT | `/api/v1/attendance-sessions/{id}` | `AttendanceSessionController::update` | AttendanceService::updateSession | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users, your (+ audit_logs, settings) | 143 |
| DELETE | `/api/v1/attendance-sessions/{id}` | `AttendanceSessionController::destroy` | AttendanceService::deleteSession | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservations, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 82 |
| PUT | `/api/v1/attendance-sessions/{id}/qr-mode` | `AttendanceSessionController::qrMode` | AttendanceService::setQrMode | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 88 |
| POST | `/api/v1/attendance-sessions/{id}/scan` | `AttendanceSessionController::scan` | AttendanceService::scan | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, status, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 92 |
| POST | `/api/v1/attendance-sessions/{id}/records` | `AttendanceSessionController::mark` | AttendanceService::mark | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, status, student_profiles, subjects, terms, user_roles, users | 72 |
| GET | `/api/v1/attendance-records` | `AttendanceRecordController::index` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| GET | `/api/v1/attendance-records/{id}` | `AttendanceRecordController::show` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 64 |
| POST | `/api/v1/attendance-records` | `AttendanceRecordController::store` | AttendanceService::mark | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, status, student_profiles, subjects, terms, user_roles, users (+ settings) | 92 |
| PUT | `/api/v1/attendance-records/{id}` | `AttendanceRecordController::update` | AttendanceService::updateRecord | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 88 |
| DELETE | `/api/v1/attendance-records/{id}` | `AttendanceRecordController::destroy` | AttendanceService::deleteRecord | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 66 |

## `api/rooms` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/rooms/vacant` | `RoomController::vacant` | RoomService::vacant | attendance_sessions, blocked_dates, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ settings) | 68 |
| GET | `/api/v1/rooms` | `RoomController::index` | Model::list | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 66 |
| GET | `/api/v1/rooms/{id}` | `RoomController::show` | Model::findOrFail, Room::photos | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 65 |
| POST | `/api/v1/rooms` | `RoomController::store` | Model::find, Room::create, AuditLogger::log | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 89 |
| PUT | `/api/v1/rooms/{id}` | `RoomController::update` | Model::find, Model::findOrFail, Model::update, AuditLogger::log | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 90 |
| DELETE | `/api/v1/rooms/{id}` | `RoomController::destroy` | Model::findOrFail, Room::hide, AuditLogger::log | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 67 |
| GET | `/api/v1/rooms/{id}/schedule` | `RoomController::schedule` | Model::findOrFail, RoomService::schedule | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ settings) | 92 |
| POST | `/api/v1/rooms/{id}/photos` | `RoomController::addPhoto` | Model::findOrFail | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, user_roles, users | 67 |
| DELETE | `/api/v1/rooms/{id}/photos/{photoId}` | `RoomController::deletePhoto` | — | pre_electives, remember_tokens, roles, room_photos, student_profiles, user_roles, users | 50 |

## `api/reservations` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/reservations/types` | `ReservationController::types` | ReservationType::needsApproval, ReservationTypes::all, ReservationTypes::for, SettingsService::approvalRequired, TimeGrid::dayEnd, TimeGrid::dayStart, TimeGrid::steps | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ settings) | 66 |
| POST | `/api/v1/reservations/check` | `ReservationController::check` | ReservationService::check | blocked_dates, offerings, pre_electives, remember_tokens, roles, rooms, sections, student_profiles, user_roles, users (+ settings) | 115 |
| GET | `/api/v1/reservations` | `ReservationController::index` | ReservationService::list | offerings, overwrites, pre_electives, remember_tokens, reservations, roles, rooms, sections, student_profiles, subjects, user_roles, users | 76 |
| GET | `/api/v1/reservations/{id}` | `ReservationController::show` | ReservationService::show | offerings, overwrites, pre_electives, remember_tokens, reservations, roles, rooms, sections, student_profiles, subjects, user_roles, users | 79 |
| POST | `/api/v1/reservations` | `ReservationController::store` | ReservationService::create | blocked_dates, offerings, overwrites, pre_electives, remember_tokens, reservations, roles, rooms, sections, slot_locks, student_profiles, subjects, user_roles, users (+ audit_logs, settings) | 158 |
| PUT | `/api/v1/reservations/{id}` | `ReservationController::update` | ReservationService::update | offerings, overwrites, pre_electives, remember_tokens, reservations, roles, rooms, sections, student_profiles, subjects, user_roles, users (+ settings) | 108 |
| DELETE | `/api/v1/reservations/{id}` | `ReservationController::destroy` | ReservationService::cancel | an, attendance_sessions, blocked_dates, enrollments, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 127 |
| POST | `/api/v1/reservations/{id}/approve` | `ReservationController::approve` | ReservationService::approve | blocked_dates, offerings, overwrites, pre_electives, remember_tokens, reservations, roles, rooms, sections, student_profiles, subjects, user_roles, users, your (+ audit_logs, settings) | 129 |
| POST | `/api/v1/reservations/{id}/reject` | `ReservationController::reject` | ReservationService::reject | attendance_sessions, blocked_dates, enrollments, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 142 |
| POST | `/api/v1/reservations/{id}/cancel` | `ReservationController::cancel` | ReservationService::cancel | an, attendance_sessions, blocked_dates, enrollments, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 143 |
| POST | `/api/v1/reservations/{id}/queue` | `ReservationController::queue` | QueueService::join, ReservationService::show | attendance_sessions, blocked_dates, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 135 |
| POST | `/api/v1/reservations/{id}/overwrite` | `ReservationController::overwrite` | OverwriteService::overwriteReservation | overwrites, pre_electives, remember_tokens, reservations, roles, rooms, slot_locks, student_profiles, user_roles, users, your (+ audit_logs, settings) | 98 |
| GET | `/api/v1/queue` | `QueueController::index` | QueueService::mine | pre_electives, remember_tokens, reservation_queue, roles, rooms, student_profiles, user_roles, users | 50 |
| POST | `/api/v1/queue` | `QueueController::store` | QueueService::join | attendance_sessions, blocked_dates, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 118 |
| GET | `/api/v1/queue/{id}` | `QueueController::show` | QueueService::show | pre_electives, remember_tokens, reservation_queue, roles, rooms, student_profiles, user_roles, users | 54 |
| DELETE | `/api/v1/queue/{id}` | `QueueController::destroy` | QueueService::leave | pre_electives, remember_tokens, reservation_queue, roles, rooms, student_profiles, user_roles, users (+ audit_logs) | 58 |
| GET | `/api/v1/overwrites` | `OverwriteController::index` | OverwriteService::listFor | overwrites, pre_electives, remember_tokens, roles, rooms, student_profiles, user_roles, users | 55 |
| GET | `/api/v1/overwrites/{id}` | `OverwriteController::show` | OverwriteService::show | overwrites, pre_electives, remember_tokens, roles, rooms, student_profiles, user_roles, users | 58 |
| POST | `/api/v1/overwrites/{id}/undo` | `OverwriteController::undo` | OverwriteService::undo | overwrites, pre_electives, remember_tokens, reservations, roles, rooms, student_profiles, user_roles, users (+ audit_logs, settings) | 87 |
| GET | `/api/v1/slot-locks/status` | `SlotLockController::status` | LockService::offeringKey, LockService::roomKey, LockService::status | pre_electives, remember_tokens, roles, slot_locks, student_profiles, user_roles, users | 56 |
| POST | `/api/v1/slot-locks` | `SlotLockController::take` | LockService::offeringKey, LockService::roomKey, LockService::take | action, pre_electives, remember_tokens, roles, slot_locks, student_profiles, user_roles, users (+ settings) | 80 |
| DELETE | `/api/v1/slot-locks` | `SlotLockController::release` | LockService::offeringKey, LockService::release, LockService::roomKey | pre_electives, remember_tokens, roles, slot_locks, student_profiles, user_roles, users | 52 |

## `api/slots` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| POST | `/api/v1/meeting-slots/{id}/release` | `SlotController::release` | SlotService::release | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 133 |
| DELETE | `/api/v1/meeting-slots/{id}/release` | `SlotController::unrelease` | SlotService::unrelease | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 94 |
| POST | `/api/v1/meeting-slots/{id}/changes` | `SlotController::change` | SlotService::change | attendance_records, attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, room_photos, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 132 |
| POST | `/api/v1/meeting-slots/{id}/overwrite` | `OverwriteController::overwriteClass` | OverwriteService::overwriteClass | blocked_dates, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_locks, slot_releases, student_profiles, subjects, terms, user_roles, users, your (+ audit_logs, settings) | 103 |
| GET | `/api/v1/slot-changes` | `SlotController::changes` | SlotService::changes | meeting_slots, offerings, pre_electives, remember_tokens, roles, rooms, sections, slot_changes, student_profiles, subjects, user_roles, users | 48 |
| DELETE | `/api/v1/slot-changes/{id}` | `SlotController::undoChange` | SlotService::undoChange | attendance_records, attendance_sessions, enrollments, join_requests, meeting_slots, offerings, pre_electives, remember_tokens, reservations, roles, room_photos, rooms, sections, slot_changes, student_profiles, subjects, terms, user_roles, users (+ audit_logs) | 75 |
| GET | `/api/v1/slot-releases` | `SlotController::releases` | SlotService::releases | meeting_slots, offerings, pre_electives, remember_tokens, roles, rooms, sections, slot_releases, student_profiles, subjects, user_roles, users | 54 |

## `api/blocked_dates` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| POST | `/api/v1/blocked-dates/sync` | `BlockedDateController::sync` | BlockedDateService::syncHolidays | blocked_dates, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs, settings) | 82 |
| GET | `/api/v1/blocked-dates` | `BlockedDateController::index` | — | blocked_dates, pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 46 |
| GET | `/api/v1/blocked-dates/{id}` | `BlockedDateController::show` | — | blocked_dates, pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 45 |
| POST | `/api/v1/blocked-dates` | `BlockedDateController::store` | BlockedDateService::create | blocked_dates, enrollments, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 92 |
| PUT | `/api/v1/blocked-dates/{id}` | `BlockedDateController::update` | — | blocked_dates, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ settings) | 72 |
| DELETE | `/api/v1/blocked-dates/{id}` | `BlockedDateController::destroy` | BlockedDateService::hide | blocked_dates, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs) | 53 |

## `api/petitions` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/petitions/demand` | `PetitionController::demandBySubject` | PetitionService::demandBySubject | petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users | 54 |
| GET | `/api/v1/petitions` | `PetitionController::index` | PetitionService::list | petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users | 52 |
| POST | `/api/v1/petitions` | `PetitionController::store` | PetitionService::create | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 115 |
| GET | `/api/v1/petitions/{id}` | `PetitionController::show` | PetitionService::show | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users (+ settings) | 62 |
| GET | `/api/v1/petitions/{id}/demand` | `PetitionController::demand` | PetitionService::demand | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, user_roles, users (+ settings) | 63 |
| POST | `/api/v1/petitions/{id}/sign` | `PetitionController::sign` | PetitionService::sign | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 115 |
| DELETE | `/api/v1/petitions/{id}/sign` | `PetitionController::unsign` | PetitionService::unsign | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 85 |
| POST | `/api/v1/petitions/{id}/open` | `PetitionController::open` | PetitionService::open | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 101 |
| POST | `/api/v1/petitions/{id}/claim` | `PetitionController::claim` | PetitionService::claim | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 89 |
| POST | `/api/v1/petitions/{id}/confirm-claim` | `PetitionController::confirmClaim` | PetitionService::confirmClaim | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 105 |
| POST | `/api/v1/petitions/{id}/schedule` | `PetitionController::schedule` | PetitionService::schedule | attendance_sessions, blocked_dates, enrollments, meeting_slots, offerings, overwrites, petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, request, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 150 |
| POST | `/api/v1/petitions/{id}/close` | `PetitionController::close` | PetitionService::close | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 93 |
| POST | `/api/v1/petitions/{id}/cancel` | `PetitionController::cancel` | PetitionService::cancel | petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, roles, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 107 |
| GET | `/api/v1/announcements` | `AnnouncementController::index` | — | announcements, pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 50 |
| GET | `/api/v1/announcements/{id}` | `AnnouncementController::show` | — | announcements, pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 45 |
| POST | `/api/v1/announcements` | `AnnouncementController::store` | AuditLogger::log, NotificationService::notifyMany | announcements, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs, settings) | 80 |
| PUT | `/api/v1/announcements/{id}` | `AnnouncementController::update` | — | announcements, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ settings) | 72 |
| DELETE | `/api/v1/announcements/{id}` | `AnnouncementController::destroy` | — | announcements, pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 49 |
| GET | `/api/v1/approvals` | `ApprovalController::index` | ReservationService::list | offerings, overwrites, petition_signatures, petitions, pre_electives, remember_tokens, reservations, roles, rooms, sections, student_profiles, subjects, user_roles, users | 75 |

## `api/reports` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/reports/summary` | `ReportController::summary` | ReportService::summary | attendance_sessions, blocked_dates, enrollments, join_requests, meeting_slots, offerings, overwrites, petitions, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users | 67 |
| GET | `/api/v1/reports/daily` | `ReportController::daily` | ReportService::daily | attendance_sessions, blocked_dates, enrollments, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users | 68 |
| GET | `/api/v1/reports/faculty-activity` | `ReportController::facultyActivity` | ReportService::facultyActivity | blocked_dates, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users | 61 |
| GET | `/api/v1/reports/teaching-load` | `ReportController::teachingLoad` | ReportService::teachingLoad | attendance_sessions, enrollments, offerings, pre_electives, remember_tokens, roles, sections, student_profiles, subjects, terms, user_roles, users | 56 |
| GET | `/api/v1/reports/room-usage` | `ReportController::roomUsage` | ReportService::roomUsage | attendance_sessions, blocked_dates, meeting_slots, offerings, overwrites, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users | 66 |
| GET | `/api/v1/faculty/{id}/load` | `ReportController::facultyLoad` | ReportService::teachingLoad | attendance_sessions, enrollments, offerings, pre_electives, remember_tokens, roles, sections, student_profiles, subjects, terms, user_roles, users | 54 |

## `api/notifications` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/notifications` | `NotificationController::index` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ notifications) | 46 |
| POST | `/api/v1/notifications/read-all` | `NotificationController::readAll` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ notifications) | 44 |
| POST | `/api/v1/notifications/{id}/read` | `NotificationController::read` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ notifications) | 46 |
| DELETE | `/api/v1/notifications/{id}` | `NotificationController::destroy` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ notifications) | 44 |

## `api/api_keys` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/api-keys/scopes` | `ApiKeyController::scopes` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 49 |
| GET | `/api/v1/api-keys` | `ApiKeyController::index` | ApiKeyService::list | api_keys, pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 51 |
| POST | `/api/v1/api-keys` | `ApiKeyController::store` | ApiKeyService::create | api_keys, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs, settings) | 78 |
| GET | `/api/v1/api-keys/{id}` | `ApiKeyController::show` | ApiKeyService::find | api_keys, pre_electives, remember_tokens, roles, student_profiles, user_roles, users | 52 |
| POST | `/api/v1/api-keys/{id}/revoke` | `ApiKeyController::revoke` | ApiKeyService::revoke | api_keys, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs) | 55 |
| DELETE | `/api/v1/api-keys/{id}` | `ApiKeyController::destroy` | ApiKeyService::revoke | api_keys, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs) | 56 |

## `api/admin` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/settings` | `SettingsController::index` | SettingsService::all | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ settings) | 45 |
| PUT | `/api/v1/settings` | `SettingsController::update` | SettingsService::all, SettingsService::set | pre_electives, remember_tokens, roles, setting_value, student_profiles, user_roles, users (+ audit_logs, settings) | 58 |
| GET | `/api/v1/audit-logs` | `AuditLogController::index` | — | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs) | 51 |

## `api/integrations` routes

| Method | Path | Controller action | Calls (services / patterns / models) | Tables reached (leaves) | Reach |
|---|---|---|---|---|---|
| GET | `/api/v1/integrations` | `IntegrationController::index` | IntegrationService::status | calendar_events, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ settings) | 63 |
| POST | `/api/v1/integrations/test-email` | `IntegrationController::testEmail` | IntegrationService::testEmail | pre_electives, remember_tokens, roles, student_profiles, user_roles, users (+ audit_logs, settings) | 85 |
| POST | `/api/v1/integrations/calendar-sync` | `IntegrationController::calendarSync` | IntegrationService::syncCalendar | calendar_events, meeting_slots, offerings, payload_hash, petitions, pre_electives, remember_tokens, reservations, roles, rooms, sections, student_profiles, subjects, terms, user_roles, users (+ settings) | 107 |
| POST | `/api/v1/imports/{type}` | `ImportController::store` | AuditLogger::log, ImportService::import, ImportService::rowsFromCsv, ImportService::rowsFromSheet | meeting_slots, name, offerings, pre_electives, remember_tokens, roles, room_photos, rooms, sections, student_profiles, subjects, terms, title, user_roles, users (+ audit_logs, settings) | 99 |
| GET | `/api/v1/exports/{report}` | `ExportController::show` | ExportService::table, ExportService::toCsv | attendance_sessions, blocked_dates, enrollments, meeting_slots, offerings, overwrites, petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ settings) | 87 |
| POST | `/api/v1/exports/{report}` | `ExportController::store` | AuditLogger::log, ExportService::toSheets | attendance_sessions, blocked_dates, enrollments, meeting_slots, offerings, overwrites, petition_availability, petition_signatures, petitions, pre_electives, remember_tokens, reservation_queue, reservations, roles, rooms, sections, slot_changes, slot_releases, student_profiles, subjects, terms, user_roles, users (+ audit_logs, settings) | 102 |

## Command-line roots

- **`database/migrate.php`** → Database::fetchAll, Env::get, Env::load → tables: migrations, rooms, subjects (reach 7)
- **`database/import.php`** → Env::get, Env::load, ImportService::import, ImportService::rowsFromCsv, ImportService::rowsFromSheet → tables: meeting_slots, name, offerings, pre_electives, room_photos, rooms, sections, subjects, terms, title, users (reach 39)
- **`database/sync_holidays.php`** → BlockedDateService::syncHolidays, Database::fetchValue, Database::getInstance, Env::get, Env::load, UserFactory::fromId → tables: audit_logs, blocked_dates, pre_electives, remember_tokens, roles, student_profiles, user_roles, users (reach 54)
- **`docs/tools/generate_erd.php`** → Database::fetchAll, Database::getInstance, Env::get, Env::load → tables: border (reach 9)

Tables in parentheses (`audit_logs`, `notifications`, `settings`, `rate_limits`) are reached by almost every action through the audit log, notifications, settings and the middleware.
