-- =====================================================================
-- SPACE — Migration 006: subject details, "room used" on attendance,
-- account QR attendance (leader's decisions, Dec 5, 2026)
-- Owner: BE-1 tables, changes requested in the Dec 5 planning session.
-- =====================================================================

-- ---------------------------------------------------------------------
-- subjects: full admin CRUD with a system tracing number and a type.
--   subject_no    "SUBJ-0001", generated from the id (App\Models\Subject)
--   subject_type  LECTURE / LABORATORY / LEC_LAB (both)
--   deleted_at    "Delete" only hides the subject (history stays valid)
-- ---------------------------------------------------------------------
ALTER TABLE subjects
    ADD COLUMN subject_no   VARCHAR(12) NULL COMMENT 'System tracing number, e.g. SUBJ-0001' AFTER id,
    ADD COLUMN description  TEXT NULL AFTER title,
    ADD COLUMN subject_type ENUM('LECTURE','LABORATORY','LEC_LAB') NOT NULL DEFAULT 'LECTURE' AFTER description,
    ADD COLUMN deleted_at   DATETIME NULL COMMENT 'Set = hidden (soft delete)' AFTER is_active,
    ADD UNIQUE KEY uq_subjects_subject_no (subject_no);

-- ---------------------------------------------------------------------
-- attendance_sessions: the room actually used is REQUIRED (decision Dec 5).
--   room_id     a real room (pre-filled from the schedule, can be changed)
--   room_other  typed text when the teacher picks "Others…" — kept for
--               tracing; reports count it only as "Others"
--   Exactly one of the two is set (checked below and in PHP).
-- QR mode: the teacher opens QR scanning; TEACHER_MAYOR also lets the
-- section's mayor scan (scanner only, never the attendance list).
-- ---------------------------------------------------------------------
ALTER TABLE attendance_sessions
    ADD COLUMN room_id      INT UNSIGNED NULL COMMENT 'Room actually used' AFTER meeting_slot_id,
    ADD COLUMN room_other   VARCHAR(100) NULL COMMENT '"Others…" typed name' AFTER room_id,
    ADD COLUMN qr_mode      ENUM('OFF','TEACHER','TEACHER_MAYOR') NOT NULL DEFAULT 'OFF' AFTER status,
    ADD COLUMN qr_opened_at DATETIME NULL AFTER qr_mode,
    ADD KEY idx_att_sessions_room_date (room_id, session_date),
    ADD CONSTRAINT fk_att_sessions_room FOREIGN KEY (room_id) REFERENCES rooms(id),
    ADD CONSTRAINT chk_att_sessions_room CHECK ((room_id IS NULL) <> (room_other IS NULL));

-- How each record was marked (manual roll call or QR scan).
ALTER TABLE attendance_records
    ADD COLUMN method ENUM('MANUAL','QR') NOT NULL DEFAULT 'MANUAL' AFTER status;

-- ---------------------------------------------------------------------
-- users: one account-level QR token per person (CLAUDE.md §4.11, now in
-- v1.0.0). The QR shows this random token — never the user id or student
-- number (§12). It is stored as-is so the student can show the same QR any
-- time; it only works for attendance scanning, and "reset" makes a new one.
-- ---------------------------------------------------------------------
ALTER TABLE users
    ADD COLUMN qr_token            VARCHAR(64) NULL COMMENT 'Random account QR token (attendance only)',
    ADD COLUMN qr_token_rotated_at DATETIME NULL,
    ADD UNIQUE KEY uq_users_qr_token (qr_token);
