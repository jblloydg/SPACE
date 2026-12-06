-- =====================================================================
-- SPACE — Migration 004: Attendance and audit trail
-- Owner: BE-1
-- =====================================================================

-- ---------------------------------------------------------------------
-- attendance_sessions: one class meeting where attendance is taken.
-- Only the offering's assigned teacher may create one (checked in PHP).
-- ---------------------------------------------------------------------
CREATE TABLE attendance_sessions (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offering_id      INT UNSIGNED NOT NULL,
    meeting_slot_id  INT UNSIGNED NULL,
    session_date     DATE NOT NULL,
    start_time       TIME NOT NULL,
    end_time         TIME NULL,
    topic            VARCHAR(255) NULL,
    status           ENUM('OPEN','CLOSED') NOT NULL DEFAULT 'OPEN',
    created_by       INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendance_sessions (offering_id, session_date, start_time),
    CONSTRAINT fk_att_sessions_offering FOREIGN KEY (offering_id)     REFERENCES offerings(id),
    CONSTRAINT fk_att_sessions_slot     FOREIGN KEY (meeting_slot_id) REFERENCES meeting_slots(id) ON DELETE SET NULL,
    CONSTRAINT fk_att_sessions_creator  FOREIGN KEY (created_by)      REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- attendance_records: one row per student per session.
-- ---------------------------------------------------------------------
CREATE TABLE attendance_records (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id  INT UNSIGNED NOT NULL,
    student_id  INT UNSIGNED NOT NULL,
    status      ENUM('PRESENT','ABSENT','LATE','EXCUSED') NOT NULL DEFAULT 'PRESENT',
    remarks     VARCHAR(255) NULL,
    marked_by   INT UNSIGNED NULL,
    marked_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendance_records (session_id, student_id),
    KEY idx_attendance_records_student (student_id),
    CONSTRAINT fk_att_records_session FOREIGN KEY (session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE,
    CONSTRAINT fk_att_records_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_att_records_marker  FOREIGN KEY (marked_by)  REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- audit_logs: append-only history of important actions
-- (joins, confirms, removals, claims, releases, overwrites, approvals).
-- details holds a JSON snapshot (before/after values, reasons).
-- ---------------------------------------------------------------------
CREATE TABLE audit_logs (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id     INT UNSIGNED NULL,
    action       VARCHAR(50)  NOT NULL COMMENT 'e.g. join.confirm, offering.claim',
    entity_type  VARCHAR(50)  NOT NULL COMMENT 'e.g. join_request, offering',
    entity_id    INT UNSIGNED NULL,
    details      JSON NULL,
    ip_address   VARCHAR(45)  NULL,
    user_agent   VARCHAR(255) NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_entity (entity_type, entity_id),
    KEY idx_audit_actor (actor_id),
    KEY idx_audit_action (action),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
