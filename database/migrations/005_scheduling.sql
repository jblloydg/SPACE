-- =====================================================================
-- SPACE — Migration 005: Scheduling engine (final; replaces BE-1's draft)
-- Owner: BE-2. Plan: CLAUDE.md §4.6–§4.10, §4.12, §10, §12 and the
-- leader's decisions of Dec 5, 2026.
--
-- Words used everywhere (decision Dec 5 — never "owner"):
--   Reserved · (name)  = who originally holds a slot (a class's teacher,
--                        or whoever booked the room directly)
--   Scheduled · (name) = who holds it now through the QUEUE or an OVERWRITE
--
-- Time grid: every time is on a 15-minute step inside the admin-set day
-- (default 07:00–22:00). Checked in PHP (App\Services\TimeGrid).
-- =====================================================================

-- ---------------------------------------------------------------------
-- slot_releases: a teacher releases ONE week's occurrence of a class
-- ("There's no class in this hour"). The room becomes free for others.
-- Students and the public never see who released; Program Head and
-- admin dashboards do (decision Dec 5).
-- ---------------------------------------------------------------------
CREATE TABLE slot_releases (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    meeting_slot_id  INT UNSIGNED NOT NULL,
    release_date     DATE NOT NULL,
    reason           VARCHAR(255) NULL COMMENT 'Never shown to students',
    released_by      INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slot_releases (meeting_slot_id, release_date),
    KEY idx_slot_releases_date (release_date),
    CONSTRAINT fk_slot_releases_slot FOREIGN KEY (meeting_slot_id) REFERENCES meeting_slots(id) ON DELETE CASCADE,
    CONSTRAINT fk_slot_releases_user FOREIGN KEY (released_by)     REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- slot_changes (was BE-1's draft "overwrites"): a change to ONE date of a
-- class, made by its teacher:
--   MOVED  -> held in another room and/or at another time that day
--   ONLINE -> held online (Google Meet link); the room is free for others
-- ---------------------------------------------------------------------
CREATE TABLE slot_changes (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    meeting_slot_id  INT UNSIGNED NOT NULL,
    change_date      DATE NOT NULL,
    change_type      ENUM('MOVED','ONLINE') NOT NULL,
    new_room_id      INT UNSIGNED NULL COMMENT 'MOVED only',
    new_start_time   TIME NULL COMMENT 'MOVED only; NULL = same time',
    new_end_time     TIME NULL,
    meet_link        VARCHAR(255) NULL COMMENT 'ONLINE only, e.g. https://meet.google.com/abc-defg-hij',
    reason           VARCHAR(255) NULL,
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slot_changes (meeting_slot_id, change_date),
    KEY idx_slot_changes_room_date (new_room_id, change_date),
    CONSTRAINT fk_slot_changes_slot    FOREIGN KEY (meeting_slot_id) REFERENCES meeting_slots(id) ON DELETE CASCADE,
    CONSTRAINT fk_slot_changes_room    FOREIGN KEY (new_room_id)     REFERENCES rooms(id),
    CONSTRAINT fk_slot_changes_creator FOREIGN KEY (created_by)      REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- reservations: one-time room bookings.
--   type    -> its own rules (Strategy: App\Patterns\Strategy\ReservationType\*)
--   status  -> State pattern (App\Patterns\State\Reservation\*):
--              PENDING -> APPROVED | REJECTED ; APPROVED -> COMPLETED ;
--              PENDING/APPROVED -> CANCELLED | OVERWRITTEN
--   source  -> DIRECT ("Reserved · name") or QUEUE / OVERWRITE ("Scheduled · name")
-- active_slot is filled only while APPROVED, so the UNIQUE key stops two
-- approved bookings with the same room/date/start (§4.10, last line of
-- defence). Real overlaps (incl. PENDING ones) are checked inside a
-- transaction that locks the room row (App\Services\ReservationService).
-- ---------------------------------------------------------------------
CREATE TABLE reservations (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id           INT UNSIGNED NOT NULL,
    type              ENUM('MAKEUP','SPECIAL','DEFENSE','REVIEW','ORG') NOT NULL,
    reservation_date  DATE NOT NULL,
    start_time        TIME NOT NULL,
    end_time          TIME NOT NULL,
    requested_by      INT UNSIGNED NOT NULL,
    purpose           VARCHAR(255) NOT NULL,
    offering_id       INT UNSIGNED NULL COMMENT 'Class-related types (make-up, special class)',
    section_id        INT UNSIGNED NULL COMMENT 'Section involved',
    source            ENUM('DIRECT','QUEUE','OVERWRITE') NOT NULL DEFAULT 'DIRECT',
    on_overwrite_id   INT UNSIGNED NULL COMMENT 'A new request made on an overwritten slot (§4.9)',
    status            ENUM('PENDING','APPROVED','REJECTED','COMPLETED','CANCELLED','OVERWRITTEN') NOT NULL DEFAULT 'PENDING',
    decided_by        INT UNSIGNED NULL,
    decided_at        DATETIME NULL,
    decision_note     VARCHAR(255) NULL,
    cancelled_by      INT UNSIGNED NULL,
    cancel_reason     VARCHAR(255) NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    active_slot       VARCHAR(40) AS (
                        IF(status = 'APPROVED',
                           CONCAT(room_id, '|', reservation_date, '|', start_time), NULL)
                      ) STORED,
    UNIQUE KEY uq_reservations_active_slot (active_slot),
    KEY idx_reservations_room_date (room_id, reservation_date),
    KEY idx_reservations_requester (requested_by),
    KEY idx_reservations_status (status),
    CONSTRAINT chk_reservations_time CHECK (end_time > start_time),
    CONSTRAINT fk_reservations_room      FOREIGN KEY (room_id)      REFERENCES rooms(id),
    CONSTRAINT fk_reservations_user      FOREIGN KEY (requested_by) REFERENCES users(id),
    CONSTRAINT fk_reservations_offering  FOREIGN KEY (offering_id)  REFERENCES offerings(id) ON DELETE SET NULL,
    CONSTRAINT fk_reservations_section   FOREIGN KEY (section_id)   REFERENCES sections(id) ON DELETE SET NULL,
    CONSTRAINT fk_reservations_decider   FOREIGN KEY (decided_by)   REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_reservations_canceller FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- overwrites: a teacher takes a slot that someone else holds (§4.9).
-- target   RESERVATION (a booking) or CLASS (one date of a meeting slot)
-- source   MANUAL (overwrite button) or ATTENDANCE (the "room used" of an
--          attendance session belonged to someone else at that time)
-- reserved_by  = who held the slot originally (stays visible)
-- scheduled_by = who took it
-- Undo (Command pattern: App\Patterns\Command\OverwriteCommand) is allowed
-- only to scheduled_by or reserved_by — never the Program Head (Dec 5).
-- previous_overwrite_id links the chain (original -> A -> B ...).
-- ---------------------------------------------------------------------
CREATE TABLE overwrites (
    id                      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    target_type             ENUM('RESERVATION','CLASS') NOT NULL,
    source                  ENUM('MANUAL','ATTENDANCE') NOT NULL DEFAULT 'MANUAL',
    reservation_id          INT UNSIGNED NULL COMMENT 'Target booking (RESERVATION)',
    meeting_slot_id         INT UNSIGNED NULL COMMENT 'Target class (CLASS)',
    overwrite_date          DATE NOT NULL,
    room_id                 INT UNSIGNED NOT NULL,
    start_time              TIME NOT NULL,
    end_time                TIME NOT NULL,
    reserved_by             INT UNSIGNED NULL COMMENT 'Reserved · name (original holder)',
    scheduled_by            INT UNSIGNED NOT NULL COMMENT 'Scheduled · name (who took it)',
    new_reservation_id      INT UNSIGNED NULL COMMENT 'Booking created for scheduled_by (MANUAL)',
    attendance_session_id   INT UNSIGNED NULL COMMENT 'Session whose room used caused it (ATTENDANCE)',
    previous_overwrite_id   INT UNSIGNED NULL COMMENT 'Chain link',
    reason                  VARCHAR(255) NOT NULL,
    status                  ENUM('ACTIVE','UNDONE') NOT NULL DEFAULT 'ACTIVE',
    undone_by               INT UNSIGNED NULL,
    undone_at               DATETIME NULL,
    undo_note               VARCHAR(255) NULL,
    created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_overwrites_slot_date (meeting_slot_id, overwrite_date),
    KEY idx_overwrites_room_date (room_id, overwrite_date),
    KEY idx_overwrites_status (status),
    CONSTRAINT fk_overwrites_reservation FOREIGN KEY (reservation_id)        REFERENCES reservations(id) ON DELETE CASCADE,
    CONSTRAINT fk_overwrites_slot        FOREIGN KEY (meeting_slot_id)       REFERENCES meeting_slots(id) ON DELETE CASCADE,
    CONSTRAINT fk_overwrites_room        FOREIGN KEY (room_id)               REFERENCES rooms(id),
    CONSTRAINT fk_overwrites_reserved    FOREIGN KEY (reserved_by)           REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_overwrites_scheduled   FOREIGN KEY (scheduled_by)          REFERENCES users(id),
    CONSTRAINT fk_overwrites_new_res     FOREIGN KEY (new_reservation_id)    REFERENCES reservations(id) ON DELETE SET NULL,
    CONSTRAINT fk_overwrites_session     FOREIGN KEY (attendance_session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE,
    CONSTRAINT fk_overwrites_previous    FOREIGN KEY (previous_overwrite_id) REFERENCES overwrites(id) ON DELETE SET NULL,
    CONSTRAINT fk_overwrites_undone_by   FOREIGN KEY (undone_by)             REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE reservations
    ADD CONSTRAINT fk_reservations_on_overwrite FOREIGN KEY (on_overwrite_id) REFERENCES overwrites(id) ON DELETE SET NULL;

-- ---------------------------------------------------------------------
-- reservation_queue: waiting for a taken room/time (§4.8). When the slot
-- frees up (cancelled / released / online / overwrite undone), the FIRST
-- waiting user is promoted: a booking is made for them (source QUEUE,
-- "Scheduled · name") and their row becomes SCHEDULED.
-- ---------------------------------------------------------------------
CREATE TABLE reservation_queue (
    id                       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id                  INT UNSIGNED NOT NULL,
    queue_date               DATE NOT NULL,
    start_time               TIME NOT NULL,
    end_time                 TIME NOT NULL,
    user_id                  INT UNSIGNED NOT NULL,
    type                     ENUM('MAKEUP','SPECIAL','DEFENSE','REVIEW','ORG') NOT NULL,
    purpose                  VARCHAR(255) NOT NULL,
    offering_id              INT UNSIGNED NULL,
    section_id               INT UNSIGNED NULL,
    status                   ENUM('WAITING','SCHEDULED','CANCELLED','EXPIRED') NOT NULL DEFAULT 'WAITING',
    scheduled_reservation_id INT UNSIGNED NULL COMMENT 'The booking made when promoted',
    created_at               DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT 'Queue order (ms precision)',
    updated_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_queue_slot (room_id, queue_date, status),
    CONSTRAINT fk_queue_room        FOREIGN KEY (room_id)                  REFERENCES rooms(id),
    CONSTRAINT fk_queue_user        FOREIGN KEY (user_id)                  REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_queue_offering    FOREIGN KEY (offering_id)              REFERENCES offerings(id) ON DELETE SET NULL,
    CONSTRAINT fk_queue_section     FOREIGN KEY (section_id)               REFERENCES sections(id) ON DELETE SET NULL,
    CONSTRAINT fk_queue_reservation FOREIGN KEY (scheduled_reservation_id) REFERENCES reservations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- slot_locks: "[Name] is claiming this room…" (§4.10). One row per key
-- (room + date, or offering). Expires by itself after slot_lock_seconds
-- so an abandoned attempt never blocks a slot.
-- ---------------------------------------------------------------------
CREATE TABLE slot_locks (
    lock_key    VARCHAR(64) NOT NULL PRIMARY KEY COMMENT 'room:3:2026-12-07 or offering:5',
    action      ENUM('RESERVE','OVERWRITE','QUEUE','CLAIM') NOT NULL,
    locked_by   INT UNSIGNED NOT NULL,
    expires_at  DATETIME NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_slot_locks_expiry (expires_at),
    CONSTRAINT fk_slot_locks_user FOREIGN KEY (locked_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- blocked_dates: no classes or bookings (§4.6).
-- HOLIDAY from Nager.Date (source NAGER) or added by the admin (Eid'l
-- Fitr/Adha, local holidays). SUSPENSION = class suspension: bookings that
-- day are cancelled and their holders notified. room_id NULL = all rooms;
-- start_time set = from that time on (e.g. afternoon suspension).
-- ---------------------------------------------------------------------
CREATE TABLE blocked_dates (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    blocked_date  DATE NOT NULL,
    type          ENUM('HOLIDAY','SUSPENSION','ADMIN') NOT NULL DEFAULT 'ADMIN',
    source        ENUM('NAGER','MANUAL') NOT NULL DEFAULT 'MANUAL',
    name          VARCHAR(150) NOT NULL,
    note          VARCHAR(255) NULL,
    room_id       INT UNSIGNED NULL COMMENT 'NULL = all rooms',
    start_time    TIME NULL COMMENT 'NULL = whole day',
    created_by    INT UNSIGNED NULL,
    deleted_at    DATETIME NULL COMMENT 'Set = hidden (soft delete)',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_blocked_dates (blocked_date, source, name),
    KEY idx_blocked_dates (blocked_date),
    CONSTRAINT fk_blocked_room FOREIGN KEY (room_id)    REFERENCES rooms(id),
    CONSTRAINT fk_blocked_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Petitions / summer classes (§4.12): demand only, not enrollment.
-- Status (State pattern): OPEN -> THRESHOLD_REACHED -> OPENED ->
--   FACULTY_ASSIGNED -> SCHEDULED -> CLOSED ; open states -> CANCELLED
-- ---------------------------------------------------------------------
CREATE TABLE petitions (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    term_id            INT UNSIGNED NOT NULL,
    subject_id         INT UNSIGNED NOT NULL,
    kind               ENUM('SUMMER','REGULAR') NOT NULL DEFAULT 'SUMMER',
    status             ENUM('OPEN','THRESHOLD_REACHED','OPENED','FACULTY_ASSIGNED','SCHEDULED','CLOSED','CANCELLED') NOT NULL DEFAULT 'OPEN',
    min_required       SMALLINT UNSIGNED NOT NULL,
    created_by         INT UNSIGNED NOT NULL,
    claimed_by         INT UNSIGNED NULL COMMENT 'Teacher who claimed the opened class',
    claim_confirmed_by INT UNSIGNED NULL COMMENT 'Program Head who confirmed the claim',
    offering_id        INT UNSIGNED NULL COMMENT 'Set when the class is scheduled',
    status_note        VARCHAR(255) NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_petitions_term_status (term_id, status),
    CONSTRAINT fk_petitions_term     FOREIGN KEY (term_id)            REFERENCES terms(id),
    CONSTRAINT fk_petitions_subject  FOREIGN KEY (subject_id)         REFERENCES subjects(id),
    CONSTRAINT fk_petitions_creator  FOREIGN KEY (created_by)         REFERENCES users(id),
    CONSTRAINT fk_petitions_claimer  FOREIGN KEY (claimed_by)         REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_petitions_confirm  FOREIGN KEY (claim_confirmed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_petitions_offering FOREIGN KEY (offering_id)        REFERENCES offerings(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE petition_signatures (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    petition_id  INT UNSIGNED NOT NULL,
    student_id   INT UNSIGNED NOT NULL,
    note         VARCHAR(255) NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_petition_signatures (petition_id, student_id),
    CONSTRAINT fk_signatures_petition FOREIGN KEY (petition_id) REFERENCES petitions(id) ON DELETE CASCADE,
    CONSTRAINT fk_signatures_student  FOREIGN KEY (student_id)  REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Days/times a petitioner can attend (15-minute grid), used by clustering.
CREATE TABLE petition_availability (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    signature_id  INT UNSIGNED NOT NULL,
    day_of_week   TINYINT UNSIGNED NOT NULL COMMENT '1 = Monday ... 7 = Sunday',
    start_time    TIME NOT NULL,
    end_time      TIME NOT NULL,
    KEY idx_availability_signature (signature_id),
    CONSTRAINT chk_availability_day  CHECK (day_of_week BETWEEN 1 AND 7),
    CONSTRAINT chk_availability_time CHECK (end_time > start_time),
    CONSTRAINT fk_availability_signature FOREIGN KEY (signature_id) REFERENCES petition_signatures(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- In-app notifications (bell) and announcements.
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    type        VARCHAR(50)  NOT NULL,
    title       VARCHAR(150) NOT NULL,
    body        VARCHAR(500) NULL,
    link        VARCHAR(255) NULL,
    read_at     DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_notifications_user (user_id, read_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE announcements (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(150) NOT NULL,
    body          TEXT NOT NULL,
    audience      ENUM('ALL','STUDENTS','FACULTY') NOT NULL DEFAULT 'ALL',
    created_by    INT UNSIGNED NULL,
    published_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at    DATETIME NULL,
    deleted_at    DATETIME NULL COMMENT 'Set = hidden (soft delete)',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_announcements_published (published_at),
    CONSTRAINT fk_announcements_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- API keys for the REST API (§12). Only the SHA-256 hash is stored; the
-- full key is shown once. A key acts as user_id (their roles apply),
-- limited further by scopes, e.g. ["rooms:read","reservations:write"] or ["*"].
-- ---------------------------------------------------------------------
CREATE TABLE api_keys (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    name          VARCHAR(100) NOT NULL,
    key_prefix    CHAR(12) NOT NULL COMMENT 'First 12 chars, shown in lists',
    key_hash      CHAR(64) NOT NULL COMMENT 'SHA-256 of the full key',
    scopes        JSON NOT NULL,
    last_used_at  DATETIME NULL,
    expires_at    DATETIME NULL,
    revoked_at    DATETIME NULL,
    created_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_api_keys_hash (key_hash),
    CONSTRAINT fk_api_keys_user    FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_api_keys_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fixed-window counters for the rate limiter (App\Middleware\RateLimitMiddleware).
CREATE TABLE rate_limits (
    bucket        VARCHAR(100) NOT NULL PRIMARY KEY COMMENT 'user:4 / key:7 / ip:127.0.0.1',
    window_start  DATETIME NOT NULL,
    hits          INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
