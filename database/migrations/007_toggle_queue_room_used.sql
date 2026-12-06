-- =====================================================================
-- 007 — class toggles + queue for class owners + "room used" as MOVED
-- (leader's decisions of Dec 5, 2026, second round)
--
-- 1. reservation_queue.meeting_slot_id
--    A teacher who turns a released class back ON while someone else holds
--    the room is put in the queue for that date ("class owner" entry,
--    type CLASS). When the room frees up, promotion turns the class back on
--    (the release is removed) instead of making a booking.
--
-- 2. slot_changes.attendance_session_id + new_room_other
--    When attendance is taken in a different room than the schedule says,
--    the class is recorded as MOVED to the room used for that date. The
--    change is linked to the session, so changing the room used or deleting
--    the session takes it back. "Others…" (a place outside the room list)
--    is stored in new_room_other.
-- =====================================================================

ALTER TABLE reservation_queue
    MODIFY type ENUM('MAKEUP','SPECIAL','DEFENSE','REVIEW','ORG','CLASS') NOT NULL
        COMMENT 'CLASS = a class owner waiting to turn their class back on',
    ADD COLUMN meeting_slot_id INT UNSIGNED NULL AFTER section_id,
    ADD KEY idx_queue_meeting_slot (meeting_slot_id, queue_date, status),
    ADD CONSTRAINT fk_queue_meeting_slot FOREIGN KEY (meeting_slot_id) REFERENCES meeting_slots(id) ON DELETE CASCADE;

ALTER TABLE slot_changes
    ADD COLUMN new_room_other VARCHAR(100) NULL COMMENT 'MOVED to a place outside the room list ("Others…")' AFTER new_room_id,
    ADD COLUMN attendance_session_id INT UNSIGNED NULL COMMENT 'Set when the change came from the attendance "room used"' AFTER reason,
    ADD CONSTRAINT fk_slot_changes_session FOREIGN KEY (attendance_session_id) REFERENCES attendance_sessions(id) ON DELETE CASCADE;
