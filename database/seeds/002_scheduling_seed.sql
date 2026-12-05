-- =====================================================================
-- SPACE — Seed data for the scheduling engine (generic placeholders only)
-- Loaded after 001_seed.sql by: php database/migrate.php --fresh --seed
-- =====================================================================

-- Settings (admin can change them through PUT /api/v1/settings) ---------
INSERT INTO settings (setting_key, setting_value, description) VALUES
 ('schedule_day_start',       '07:00', 'Earliest time on the 15-minute grid (From)'),
 ('schedule_day_end',         '22:00', 'Latest time on the 15-minute grid (To)'),
 ('booking_min_lead_minutes', '30',    'A booking must be made at least this many minutes ahead'),
 ('booking_max_minutes',      '300',   'Longest single booking, in minutes'),
 ('booking_approval_types',   'SPECIAL,DEFENSE,ORG', 'Reservation types that wait for the Program Head'),
 ('slot_lock_seconds',        '90',    'How long "[Name] is claiming this room…" holds a slot'),
 ('petition_min_default',     '15',    'Petitioners needed before a petition reaches its threshold'),
 ('qr_late_after_minutes',    '15',    'QR scans later than this after the start are marked LATE'),
 ('api_rate_limit_per_minute','120',   'Requests per minute per user / API key / IP');

-- Blocked dates (holidays as Nager.Date would sync them) -----------------
INSERT INTO blocked_dates (blocked_date, type, source, name, created_by) VALUES
 ('2026-12-08', 'HOLIDAY', 'NAGER',  'Feast of the Immaculate Conception', NULL),
 ('2026-12-24', 'HOLIDAY', 'NAGER',  'Christmas Eve', NULL),
 ('2026-12-25', 'HOLIDAY', 'NAGER',  'Christmas Day', NULL),
 ('2026-12-30', 'HOLIDAY', 'NAGER',  'Rizal Day', NULL),
 ('2026-12-31', 'HOLIDAY', 'NAGER',  'Last Day of the Year', NULL);

-- Reservations ------------------------------------------------------------
-- 1: Faculty One, make-up class for IT 101 / IT1X (instant type -> APPROVED)
-- 2: Faculty Two, defense (needs the Program Head -> PENDING)
-- 3: Class mayor, review session for IT1X (mayor bookings always wait)
INSERT INTO reservations (id, room_id, type, reservation_date, start_time, end_time, requested_by, purpose, offering_id, section_id, status, decided_by, decided_at) VALUES
 (1, 2, 'MAKEUP',  '2026-12-09', '13:00', '15:00', 4, 'Make-up class for IT 101', 1, 1, 'APPROVED', NULL, NULL),
 (2, 4, 'DEFENSE', '2026-12-10', '13:00', '15:00', 5, 'Capstone title defense',   NULL, NULL, 'PENDING', NULL, NULL),
 (3, 5, 'REVIEW',  '2026-12-11', '15:00', '17:00', 6, 'Midterm review session',   NULL, 1, 'PENDING', NULL, NULL);

-- Announcement ------------------------------------------------------------
INSERT INTO announcements (title, body, audience, created_by) VALUES
 ('Welcome to SPACE', 'Schedules, rooms and attendance for the IT Program are now in one place.', 'ALL', 1);

-- Petition (2 of 3 signatures so far) --------------------------------------
INSERT INTO petitions (id, term_id, subject_id, kind, status, min_required, created_by) VALUES
 (1, 2, 3, 'REGULAR', 'OPEN', 3, 7);
INSERT INTO petition_signatures (id, petition_id, student_id, note) VALUES
 (1, 1, 7, 'Failed last term'),
 (2, 1, 8, NULL);
INSERT INTO petition_availability (signature_id, day_of_week, start_time, end_time) VALUES
 (1, 2, '13:00', '17:00'), (1, 4, '13:00', '17:00'),
 (2, 2, '14:00', '18:00'), (2, 5, '08:00', '12:00');
