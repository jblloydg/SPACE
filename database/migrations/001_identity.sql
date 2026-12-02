-- =====================================================================
-- SPACE — Migration 001: Identity, roles, remember-me tokens, settings
-- Owner: BE-1 (Database & Core)
-- Engine: InnoDB (foreign keys + transactions), charset utf8mb4
-- =====================================================================

-- ---------------------------------------------------------------------
-- users: one row per person. Login is via Google, so there is no
-- password column. Names are stored in parts so we can format them
-- as "Last, First M." or "First M. Last" (see App\Services\NameFormatter).
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    google_sub            VARCHAR(255) NULL COMMENT 'Google account ID ("sub" claim). NULL until first Google login.',
    email                 VARCHAR(255) NOT NULL,
    last_name             VARCHAR(100) NULL,
    first_name            VARCHAR(100) NULL,
    middle_name           VARCHAR(100) NULL,
    no_middle_name        TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = user confirmed they have no middle name',
    suffix                VARCHAR(10)  NULL COMMENT 'Jr., Sr., III, ...',
    avatar_url            VARCHAR(500) NULL,
    status                ENUM('ACTIVE','DISABLED') NOT NULL DEFAULT 'ACTIVE',
    profile_completed_at  DATETIME NULL,
    last_login_at         DATETIME NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_google_sub (google_sub),
    -- If the "no middle name" box is ticked, middle_name must be empty.
    CONSTRAINT chk_users_middle CHECK (no_middle_name = 0 OR middle_name IS NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- roles: fixed list (Student, Mayor, Faculty, Batch Adviser,
-- Program Head, Admin). "code" is what the PHP code checks.
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    id           TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code         VARCHAR(30)  NOT NULL,
    name         VARCHAR(60)  NOT NULL,
    description  VARCHAR(255) NULL,
    UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- user_roles: many-to-many junction table. A user can hold several
-- roles (e.g. a faculty member who is also a batch adviser).
-- Composite primary key stops the same role being assigned twice.
-- ---------------------------------------------------------------------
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

-- ---------------------------------------------------------------------
-- remember_tokens: "Remember me" uses the selector/validator pattern.
--   cookie value  = selector:validator   (validator is random, secret)
--   database row  = selector + SHA-256(validator)
-- If the database leaks, the attacker only sees hashes, not usable tokens.
-- ---------------------------------------------------------------------
CREATE TABLE remember_tokens (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    selector      CHAR(24)     NOT NULL COMMENT 'Public lookup key (12 random bytes as hex)',
    token_hash    CHAR(64)     NOT NULL COMMENT 'SHA-256 of the secret validator',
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

-- ---------------------------------------------------------------------
-- settings: admin-configurable key/value pairs
-- (e.g. student_id_pattern = '^[0-9]{4}-[0-9]{4}$').
-- ---------------------------------------------------------------------
CREATE TABLE settings (
    setting_key    VARCHAR(64)  NOT NULL PRIMARY KEY,
    setting_value  TEXT         NULL,
    description    VARCHAR(255) NULL,
    updated_by     INT UNSIGNED NULL,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
