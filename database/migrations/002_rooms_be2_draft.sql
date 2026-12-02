-- =====================================================================
-- SPACE — Migration 002: Rooms
-- Owner: BE-2 (Rooms & Reservations).  *** DRAFT FOR COORDINATION ***
--
-- BE-1 needs rooms to exist before meeting_slots (migration 003) can
-- reference them. BE-2 may add columns freely; BE-1 code only relies on:
--     rooms.id, rooms.code, rooms.name, rooms.floor, rooms.capacity
-- =====================================================================

CREATE TABLE rooms (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code        VARCHAR(20)  NOT NULL COMMENT 'Short code shown on schedules, e.g. RM-201',
    name        VARCHAR(100) NOT NULL,
    building    VARCHAR(100) NULL,
    floor       TINYINT      NULL COMMENT '0 = ground floor, 1 = 1st floor, ...',
    capacity    SMALLINT UNSIGNED NULL,
    room_type   ENUM('LECTURE','LAB','OTHER') NOT NULL DEFAULT 'LECTURE',
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    notes       VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rooms_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One room can have many photos (from the data-gathering task).
CREATE TABLE room_photos (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id     INT UNSIGNED NOT NULL,
    file_path   VARCHAR(255) NOT NULL COMMENT 'Relative path under public/uploads/rooms/',
    caption     VARCHAR(150) NULL,
    sort_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_room_photos_room (room_id),
    CONSTRAINT fk_room_photos_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
