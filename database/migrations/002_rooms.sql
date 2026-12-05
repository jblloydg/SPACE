-- =====================================================================
-- SPACE — Migration 002: Rooms (final; replaces BE-1's coordination draft)
-- Owner: BE-2. Admin manages rooms through /api/v1/rooms (full CRUD).
--
-- room_no   system-generated tracing number "RM-0001" (from the id, set by
--           App\Models\Room::create and by migrate.php for seeds/imports)
-- deleted_at "Delete" only HIDES a room (decision Dec 5): history such as
--           schedules, bookings and attendance keeps pointing at it.
-- BE-1 code relies on: rooms.id, code, name, floor, capacity.
-- =====================================================================

CREATE TABLE rooms (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_no     VARCHAR(12)  NULL COMMENT 'System tracing number, e.g. RM-0001 (never changes)',
    code        VARCHAR(20)  NOT NULL COMMENT 'Short label shown on schedules, e.g. RM-201',
    name        VARCHAR(100) NOT NULL,
    building    VARCHAR(100) NULL,
    floor       TINYINT      NULL COMMENT '0 = ground floor, 1 = 1st floor, ...',
    capacity    SMALLINT UNSIGNED NULL,
    room_type   ENUM('CLASSROOM','LABORATORY') NOT NULL DEFAULT 'CLASSROOM',
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    notes       VARCHAR(255) NULL COMMENT 'Amenities, e.g. projector, aircon',
    deleted_at  DATETIME NULL COMMENT 'Set = hidden (soft delete)',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rooms_code (code),
    UNIQUE KEY uq_rooms_room_no (room_no)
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
