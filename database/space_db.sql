DROP DATABASE IF EXISTS `space_db`;
CREATE DATABASE `space_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `space_db`;

SET NAMES utf8mb4;
SET time_zone = '+08:00';

CREATE TABLE migrations (
    filename VARCHAR(255) PRIMARY KEY,
    ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE users (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    google_sub            VARCHAR(255) NULL,
    email                 VARCHAR(255) NOT NULL,
    last_name             VARCHAR(100) NULL,
    first_name            VARCHAR(100) NULL,
    middle_name           VARCHAR(100) NULL,
    no_middle_name        TINYINT(1)   NOT NULL DEFAULT 0,
    suffix                VARCHAR(10)  NULL,
    avatar_url            VARCHAR(500) NULL,
    status                ENUM('ACTIVE','DISABLED') NOT NULL DEFAULT 'ACTIVE',
    profile_completed_at  DATETIME NULL,
    last_login_at         DATETIME NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_google_sub (google_sub),
    CONSTRAINT chk_users_middle CHECK (no_middle_name = 0 OR middle_name IS NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE roles (
    id           TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code         VARCHAR(30)  NOT NULL,
    name         VARCHAR(60)  NOT NULL,
    description  VARCHAR(255) NULL,
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_roles (
    user_id      INT UNSIGNED     NOT NULL,
    role_id      TINYINT UNSIGNED NOT NULL,
    assigned_by  INT UNSIGNED     NULL,
    assigned_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, role_id),
    KEY idx_user_roles_role (role_id),
    CONSTRAINT fk_user_roles_user     FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_roles_role     FOREIGN KEY (role_id)     REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_roles_assigner FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE remember_tokens (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    selector      CHAR(24)     NOT NULL,
    token_hash    CHAR(64)     NOT NULL,
    user_agent    VARCHAR(255) NULL,
    ip_address    VARCHAR(45)  NULL,
    expires_at    DATETIME     NOT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at  DATETIME     NULL,
    UNIQUE KEY uq_remember_selector (selector),
    KEY idx_remember_user (user_id),
    KEY idx_remember_expires (expires_at),
    CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
    setting_key    VARCHAR(64)  NOT NULL PRIMARY KEY,
    setting_value  TEXT         NULL,
    description    VARCHAR(255) NULL,
    updated_by     INT UNSIGNED NULL,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rooms (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code        VARCHAR(20)  NOT NULL,
    name        VARCHAR(100) NOT NULL,
    building    VARCHAR(100) NULL,
    floor       TINYINT      NULL,
    capacity    SMALLINT UNSIGNED NULL,
    room_type   ENUM('LECTURE','LAB','OTHER') NOT NULL DEFAULT 'LECTURE',
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    notes       VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rooms_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE room_photos (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id     INT UNSIGNED NOT NULL,
    file_path   VARCHAR(255) NOT NULL,
    caption     VARCHAR(150) NULL,
    sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_room_photos_room (room_id),
    CONSTRAINT fk_room_photos_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE terms (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_year    CHAR(9)  NOT NULL,
    semester       ENUM('FIRST','SECOND','SUMMER') NOT NULL,
    label          VARCHAR(60) NULL,
    start_date     DATE NOT NULL,
    end_date       DATE NOT NULL,
    is_active      TINYINT(1) NOT NULL DEFAULT 0,
    active_marker  TINYINT GENERATED ALWAYS AS (IF(is_active = 1, 1, NULL)) STORED,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_terms_year_sem (school_year, semester),
    UNIQUE KEY uq_terms_one_active (active_marker),
    CONSTRAINT chk_terms_dates CHECK (end_date > start_date),
    CONSTRAINT chk_terms_year  CHECK (school_year REGEXP '^[0-9]{4}-[0-9]{4}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pre_electives (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code         VARCHAR(10)  NOT NULL,
    name         VARCHAR(100) NOT NULL,
    description  VARCHAR(255) NULL,
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pre_electives_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_profiles (
    user_id          INT UNSIGNED NOT NULL PRIMARY KEY,
    student_id       VARCHAR(30)  NOT NULL,
    year_level       TINYINT UNSIGNED NOT NULL,
    pre_elective_id  INT UNSIGNED NULL,
    student_type     ENUM('REGULAR','IRREGULAR') NOT NULL DEFAULT 'REGULAR',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_profiles_sid (student_id),
    KEY idx_student_profiles_pe (pre_elective_id),
    CONSTRAINT fk_student_profiles_user FOREIGN KEY (user_id)         REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_student_profiles_pe   FOREIGN KEY (pre_elective_id) REFERENCES pre_electives(id) ON DELETE SET NULL,
    CONSTRAINT chk_student_year CHECK (year_level BETWEEN 1 AND 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sections (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    term_id          INT UNSIGNED NOT NULL,
    year_level       TINYINT UNSIGNED NOT NULL,
    pre_elective_id  INT UNSIGNED NULL,
    letter           CHAR(1)      NOT NULL,
    code             VARCHAR(20)  NOT NULL,
    adviser_id       INT UNSIGNED NULL,
    mayor_id         INT UNSIGNED NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sections_term_code (term_id, code),
    KEY idx_sections_adviser (adviser_id),
    KEY idx_sections_mayor (mayor_id),
    CONSTRAINT fk_sections_term    FOREIGN KEY (term_id)         REFERENCES terms(id),
    CONSTRAINT fk_sections_pe      FOREIGN KEY (pre_elective_id) REFERENCES pre_electives(id),
    CONSTRAINT fk_sections_adviser FOREIGN KEY (adviser_id)      REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_sections_mayor   FOREIGN KEY (mayor_id)        REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_sections_year   CHECK (year_level BETWEEN 1 AND 4),
    CONSTRAINT chk_sections_letter CHECK (letter REGEXP '^[A-Z]$'),
    CONSTRAINT chk_sections_pe CHECK (
        (year_level <= 2 AND pre_elective_id IS NULL) OR
        (year_level >= 3 AND pre_elective_id IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subjects (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code             VARCHAR(20)  NOT NULL,
    title            VARCHAR(150) NOT NULL,
    units            DECIMAL(3,1) NOT NULL DEFAULT 3.0,
    lecture_hours    DECIMAL(3,1) NOT NULL DEFAULT 0,
    lab_hours        DECIMAL(3,1) NOT NULL DEFAULT 0,
    year_level       TINYINT UNSIGNED NULL,
    semester         ENUM('FIRST','SECOND','SUMMER') NULL,
    pre_elective_id  INT UNSIGNED NULL,
    is_active        TINYINT(1) NOT NULL DEFAULT 1,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_subjects_code (code),
    CONSTRAINT fk_subjects_pe FOREIGN KEY (pre_elective_id) REFERENCES pre_electives(id) ON DELETE SET NULL,
    CONSTRAINT chk_subjects_units CHECK (units >= 0 AND units <= 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE offerings (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    section_id   INT UNSIGNED NOT NULL,
    subject_id   INT UNSIGNED NOT NULL,
    teacher_id   INT UNSIGNED NULL,
    claimed_at   DATETIME NULL,
    assigned_by  INT UNSIGNED NULL,
    capacity     SMALLINT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_offerings_section_subject (section_id, subject_id),
    KEY idx_offerings_teacher (teacher_id),
    CONSTRAINT fk_offerings_section  FOREIGN KEY (section_id)  REFERENCES sections(id),
    CONSTRAINT fk_offerings_subject  FOREIGN KEY (subject_id)  REFERENCES subjects(id),
    CONSTRAINT fk_offerings_teacher  FOREIGN KEY (teacher_id)  REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_offerings_assigner FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meeting_slots (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offering_id  INT UNSIGNED NOT NULL,
    day_of_week  TINYINT UNSIGNED NOT NULL,
    start_time   TIME NOT NULL,
    end_time     TIME NOT NULL,
    room_id      INT UNSIGNED NULL,
    slot_type    ENUM('LEC','LAB') NOT NULL DEFAULT 'LEC',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_meeting_slots_offering (offering_id),
    KEY idx_meeting_slots_room_day (room_id, day_of_week),
    CONSTRAINT fk_meeting_slots_offering FOREIGN KEY (offering_id) REFERENCES offerings(id) ON DELETE CASCADE,
    CONSTRAINT fk_meeting_slots_room     FOREIGN KEY (room_id)     REFERENCES rooms(id) ON DELETE SET NULL,
    CONSTRAINT chk_meeting_slots_day  CHECK (day_of_week BETWEEN 1 AND 7),
    CONSTRAINT chk_meeting_slots_time CHECK (end_time > start_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE join_requests (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id     INT UNSIGNED NOT NULL,
    request_type   ENUM('REGULAR','IRREGULAR') NOT NULL,
    section_id     INT UNSIGNED NULL,
    offering_id    INT UNSIGNED NULL,
    status         ENUM('PENDING','CONFIRMED','REJECTED','CANCELLED') NOT NULL DEFAULT 'PENDING',
    message        VARCHAR(255) NULL,
    decided_by     INT UNSIGNED NULL,
    decided_at     DATETIME NULL,
    decision_note  VARCHAR(255) NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_join_requests_student (student_id, status),
    KEY idx_join_requests_section (section_id, status),
    KEY idx_join_requests_offering (offering_id, status),
    CONSTRAINT fk_join_requests_student  FOREIGN KEY (student_id)  REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_join_requests_section  FOREIGN KEY (section_id)  REFERENCES sections(id),
    CONSTRAINT fk_join_requests_offering FOREIGN KEY (offering_id) REFERENCES offerings(id),
    CONSTRAINT fk_join_requests_decider  FOREIGN KEY (decided_by)  REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_join_requests_target CHECK (
        (request_type = 'REGULAR'   AND section_id  IS NOT NULL AND offering_id IS NULL) OR
        (request_type = 'IRREGULAR' AND offering_id IS NOT NULL AND section_id  IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE enrollments (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id       INT UNSIGNED NOT NULL,
    offering_id      INT UNSIGNED NOT NULL,
    join_request_id  INT UNSIGNED NULL,
    status           ENUM('ACTIVE','REMOVED') NOT NULL DEFAULT 'ACTIVE',
    enrolled_by      INT UNSIGNED NULL,
    enrolled_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    removed_by       INT UNSIGNED NULL,
    removed_at       DATETIME NULL,
    removal_reason   VARCHAR(255) NULL,
    UNIQUE KEY uq_enrollments_student_offering (student_id, offering_id),
    KEY idx_enrollments_offering (offering_id, status),
    CONSTRAINT fk_enrollments_student  FOREIGN KEY (student_id)      REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_enrollments_offering FOREIGN KEY (offering_id)     REFERENCES offerings(id),
    CONSTRAINT fk_enrollments_request  FOREIGN KEY (join_request_id) REFERENCES join_requests(id) ON DELETE SET NULL,
    CONSTRAINT fk_enrollments_enroller FOREIGN KEY (enrolled_by)     REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_enrollments_remover  FOREIGN KEY (removed_by)      REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE audit_logs (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id     INT UNSIGNED NULL,
    action       VARCHAR(50)  NOT NULL,
    entity_type  VARCHAR(50)  NOT NULL,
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
    slot_release_id  INT UNSIGNED NULL,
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
    room_id       INT UNSIGNED NULL,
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
    offering_id   INT UNSIGNED NULL,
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
    key_prefix    CHAR(8)  NOT NULL,
    key_hash      CHAR(64) NOT NULL,
    scopes        JSON NULL,
    last_used_at  DATETIME NULL,
    expires_at    DATETIME NULL,
    revoked_at    DATETIME NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_api_keys_hash (key_hash),
    CONSTRAINT fk_api_keys_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO migrations (filename) VALUES
 ('001_identity.sql'),
 ('002_rooms_be2_draft.sql'),
 ('003_academic.sql'),
 ('004_attendance_audit.sql'),
 ('005_facilities_be2_draft.sql');

INSERT INTO roles (id, code, name, description) VALUES
 (1, 'STUDENT',       'Student',       'Joins sections/offerings, views own schedule and attendance'),
 (2, 'MAYOR',         'Mayor',         'Class mayor: can confirm join requests for their section'),
 (3, 'FACULTY',       'Faculty',       'Claims offerings, takes attendance'),
 (4, 'BATCH_ADVISER', 'Batch Adviser', 'Manages sections and assigns subjects to sections'),
 (5, 'PROGRAM_HEAD',  'Program Head',  'Manages terms, subjects and pre-electives; views reports'),
 (6, 'ADMIN',         'Admin',         'Full system access');

INSERT INTO settings (setting_key, setting_value, description) VALUES
 ('student_id_pattern', '^[0-9]{4}-[0-9]{4}$', 'Regular expression a Student ID must match (no delimiters)'),
 ('student_id_example', '2026-0001',           'Example shown to students on the profile form'),
 ('default_signup_role', 'STUDENT',            'Role given to a brand-new Google login');

INSERT INTO pre_electives (id, code, name, description) VALUES
 (1, 'BAN', 'BAN Track', 'Placeholder description — replace with the official track name'),
 (2, 'MGD', 'MGD Track', 'Placeholder description — replace with the official track name'),
 (3, 'MMD', 'MMD Track', 'Placeholder description — replace with the official track name');

INSERT INTO terms (id, school_year, semester, label, start_date, end_date, is_active) VALUES
 (1, '2026-2027', 'FIRST',  '1st Sem 2026-2027', '2026-08-10', '2026-12-18', 1),
 (2, '2026-2027', 'SECOND', '2nd Sem 2026-2027', '2027-01-11', '2027-05-28', 0);

INSERT INTO users (id, email, last_name, first_name, middle_name, no_middle_name, suffix, profile_completed_at) VALUES
 (1, 'admin@school.edu.ph',       'Admin',   'System',  NULL,     1, NULL, NOW()),
 (2, 'programhead@school.edu.ph', 'Head',    'Program', 'Sample', 0, NULL, NOW()),
 (3, 'adviser1@school.edu.ph',    'Adviser', 'Batch',   'Sample', 0, NULL, NOW()),
 (4, 'faculty1@school.edu.ph',    'Faculty', 'One',     'Sample', 0, NULL, NOW()),
 (5, 'faculty2@school.edu.ph',    'Faculty', 'Two',     NULL,     1, 'Jr.', NOW()),
 (6, 'mayor1@school.edu.ph',      'Mayor',   'Class',   'Sample', 0, NULL, NOW()),
 (7, 'student1@school.edu.ph',    'Student', 'One',     'Sample', 0, NULL, NOW()),
 (8, 'student2@school.edu.ph',    'Student', 'Two',     NULL,     1, NULL, NOW()),
 (9, 'student3@school.edu.ph',    'Student', 'Three',   'Sample', 0, NULL, NOW());

INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES
 (1, 6, NULL),
 (2, 5, 1), (2, 3, 1),
 (3, 4, 1), (3, 3, 1),
 (4, 3, 1),
 (5, 3, 1),
 (6, 1, 1), (6, 2, 1),
 (7, 1, 1),
 (8, 1, 1),
 (9, 1, 1);

INSERT INTO student_profiles (user_id, student_id, year_level, pre_elective_id, student_type) VALUES
 (6, '2026-0001', 1, NULL, 'REGULAR'),
 (7, '2026-0002', 1, NULL, 'REGULAR'),
 (8, '2025-0003', 2, NULL, 'IRREGULAR'),
 (9, '2024-0004', 3, 1,    'REGULAR');

INSERT INTO rooms (id, code, name, building, floor, capacity, room_type) VALUES
 (1, 'RM-101',  'Room 101',       'IT Building', 1, 40, 'LECTURE'),
 (2, 'RM-102',  'Room 102',       'IT Building', 1, 40, 'LECTURE'),
 (3, 'LAB-201', 'Computer Lab 1', 'IT Building', 2, 35, 'LAB'),
 (4, 'LAB-202', 'Computer Lab 2', 'IT Building', 2, 35, 'LAB');

INSERT INTO subjects (id, code, title, units, lecture_hours, lab_hours, year_level, semester, pre_elective_id) VALUES
 (1, 'IT 101', 'Introduction to Computing',   3.0, 2, 3, 1, 'FIRST', NULL),
 (2, 'IT 102', 'Computer Programming 1',      3.0, 2, 3, 1, 'FIRST', NULL),
 (3, 'IT 103', 'Discrete Mathematics',        3.0, 3, 0, 1, 'FIRST', NULL),
 (4, 'IT 301', 'Sample Track Subject (BAN)',  3.0, 2, 3, 3, 'FIRST', 1);

INSERT INTO sections (id, term_id, year_level, pre_elective_id, letter, code, adviser_id, mayor_id) VALUES
 (1, 1, 1, NULL, 'A', 'IT1A',    3, 6),
 (2, 1, 1, NULL, 'B', 'IT1B',    3, NULL),
 (3, 1, 3, 1,    'A', 'ITBAN3A', 3, NULL);

INSERT INTO offerings (id, section_id, subject_id, teacher_id, claimed_at, assigned_by) VALUES
 (1, 1, 1, 4,    NOW(), 3),
 (2, 1, 2, NULL, NULL,  3),
 (3, 1, 3, 5,    NOW(), 3),
 (4, 2, 1, 4,    NOW(), 3),
 (5, 3, 4, NULL, NULL,  3);

INSERT INTO meeting_slots (id, offering_id, day_of_week, start_time, end_time, room_id, slot_type) VALUES
 (1, 1, 1, '08:00', '10:00', 1, 'LEC'),
 (2, 1, 3, '08:00', '09:00', 1, 'LEC'),
 (3, 2, 2, '13:00', '16:00', 3, 'LAB'),
 (4, 3, 4, '10:00', '12:00', 2, 'LEC'),
 (5, 4, 1, '10:00', '12:00', 1, 'LEC'),
 (6, 5, 5, '13:00', '16:00', 4, 'LAB');

INSERT INTO join_requests (id, student_id, request_type, section_id, offering_id, status, decided_by, decided_at) VALUES
 (1, 6, 'REGULAR',   1,    NULL, 'CONFIRMED', 3,    NOW()),
 (2, 7, 'REGULAR',   1,    NULL, 'CONFIRMED', 6,    NOW()),
 (3, 8, 'IRREGULAR', NULL, 4,    'PENDING',   NULL, NULL);

INSERT INTO enrollments (student_id, offering_id, join_request_id, enrolled_by) VALUES
 (6, 1, 1, 3), (6, 2, 1, 3), (6, 3, 1, 3),
 (7, 1, 2, 6), (7, 2, 2, 6), (7, 3, 2, 6);
