-- =====================================================================
-- SPACE — Migration 005: Reservations, releases, overwrites, petitions...
-- Owner: BE-2.  *** DRAFT FOR COORDINATION — BE-2 replaces this file ***
--
-- These exist here so the full database (and the ERD) can be built in
-- one go. BE-1 code (ScheduleBuilder) only reads these columns:
--   slot_releases: meeting_slot_id, release_date, reason
--   overwrites:    meeting_slot_id, overwrite_date, new_room_id,
--                  new_start_time, new_end_time, reason
-- If BE-2 renames any of them, update App\Services\ScheduleBuilder.
-- =====================================================================

-- A teacher "releases" one occurrence of a class slot (no class that day),
-- which frees the room for reservations.
CREATE TABLE slot_releases (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    meeting_slot_id  INT UNSIGNED NOT NULL,
    release_date     DATE NOT NULL,
    reason           VARCHAR(255) NULL,
    released_by      INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slot_releases (meeting_slot_id, release_date),
    CONSTRAINT fk_slot_releases_slot FOREIGN KEY (meeting_slot_id) REFERENCES meeting_slots(id) ON DELETE CASCADE,
    CONSTRAINT fk_slot_releases_user FOREIGN KEY (released_by)     REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One occurrence of a class slot is moved to another room and/or time.
CREATE TABLE overwrites (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    meeting_slot_id  INT UNSIGNED NOT NULL,
    overwrite_date   DATE NOT NULL,
    new_room_id      INT UNSIGNED NULL,
    new_start_time   TIME NULL,
    new_end_time     TIME NULL,
    reason           VARCHAR(255) NULL,
    created_by       INT UNSIGNED NULL,
    approved_by      INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_overwrites (meeting_slot_id, overwrite_date),
    CONSTRAINT fk_overwrites_slot     FOREIGN KEY (meeting_slot_id) REFERENCES meeting_slots(id) ON DELETE CASCADE,
    CONSTRAINT fk_overwrites_room     FOREIGN KEY (new_room_id)     REFERENCES rooms(id) ON DELETE SET NULL,
    CONSTRAINT fk_overwrites_creator  FOREIGN KEY (created_by)      REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_overwrites_approver FOREIGN KEY (approved_by)     REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservations (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id          INT UNSIGNED NOT NULL,
    reserved_by      INT UNSIGNED NOT NULL,
    reservation_date DATE NOT NULL,
    start_time       TIME NOT NULL,
    end_time         TIME NOT NULL,
    purpose          VARCHAR(255) NOT NULL,
    slot_release_id  INT UNSIGNED NULL COMMENT 'Set when booking a released class slot',
    status           ENUM('PENDING','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
    approved_by      INT UNSIGNED NULL,
    approved_at      DATETIME NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_reservations_room_date (room_id, reservation_date),
    CONSTRAINT fk_reservations_room     FOREIGN KEY (room_id)         REFERENCES rooms(id),
    CONSTRAINT fk_reservations_user     FOREIGN KEY (reserved_by)     REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_reservations_release  FOREIGN KEY (slot_release_id) REFERENCES slot_releases(id) ON DELETE SET NULL,
    CONSTRAINT fk_reservations_approver FOREIGN KEY (approved_by)     REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reservation_queue (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id  INT UNSIGNED NOT NULL,
    queue_position  SMALLINT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reservation_queue (reservation_id),
    CONSTRAINT fk_queue_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Short-lived lock while someone is filling in a reservation form.
CREATE TABLE slot_locks (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id     INT UNSIGNED NOT NULL,
    lock_date   DATE NOT NULL,
    start_time  TIME NOT NULL,
    end_time    TIME NOT NULL,
    locked_by   INT UNSIGNED NOT NULL,
    expires_at  DATETIME NOT NULL,
    KEY idx_slot_locks_room (room_id, lock_date),
    CONSTRAINT fk_slot_locks_room FOREIGN KEY (room_id)   REFERENCES rooms(id) ON DELETE CASCADE,
    CONSTRAINT fk_slot_locks_user FOREIGN KEY (locked_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE blocked_dates (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    blocked_date  DATE NOT NULL,
    room_id       INT UNSIGNED NULL COMMENT 'NULL = all rooms',
    reason        VARCHAR(255) NOT NULL,
    created_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_blocked_dates (blocked_date),
    CONSTRAINT fk_blocked_room FOREIGN KEY (room_id)    REFERENCES rooms(id) ON DELETE CASCADE,
    CONSTRAINT fk_blocked_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE petitions (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    term_id       INT UNSIGNED NOT NULL,
    subject_id    INT UNSIGNED NOT NULL,
    requested_by  INT UNSIGNED NOT NULL,
    reason        VARCHAR(500) NOT NULL,
    status        ENUM('OPEN','APPROVED','REJECTED','CANCELLED') NOT NULL DEFAULT 'OPEN',
    offering_id   INT UNSIGNED NULL COMMENT 'Offering created when the petition is approved',
    decided_by    INT UNSIGNED NULL,
    decided_at    DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_petitions_term     FOREIGN KEY (term_id)      REFERENCES terms(id),
    CONSTRAINT fk_petitions_subject  FOREIGN KEY (subject_id)   REFERENCES subjects(id),
    CONSTRAINT fk_petitions_user     FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_petitions_offering FOREIGN KEY (offering_id)  REFERENCES offerings(id) ON DELETE SET NULL,
    CONSTRAINT fk_petitions_decider  FOREIGN KEY (decided_by)   REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE api_keys (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NULL,
    name          VARCHAR(100) NOT NULL,
    key_prefix    CHAR(8)  NOT NULL COMMENT 'First 8 chars, shown in the UI',
    key_hash      CHAR(64) NOT NULL COMMENT 'SHA-256 of the full key',
    scopes        JSON NULL,
    last_used_at  DATETIME NULL,
    expires_at    DATETIME NULL,
    revoked_at    DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_api_keys_hash (key_hash),
    CONSTRAINT fk_api_keys_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
