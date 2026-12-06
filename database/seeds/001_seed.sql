-- =====================================================================
-- SPACE — Seed data (generic placeholders only — no real people/rooms)
-- {{SCHOOL_EMAIL_DOMAIN}} is replaced by migrate.php with the value of
-- SCHOOL_EMAIL_DOMAIN from your .env file.
-- =====================================================================

-- Roles ---------------------------------------------------------------
INSERT INTO roles (id, code, name, description) VALUES
 (1, 'STUDENT',       'Student',       'Joins sections/offerings, views own schedule and attendance'),
 (2, 'MAYOR',         'Mayor',         'Class mayor: can confirm join requests for their section'),
 (3, 'FACULTY',       'Faculty',       'Claims offerings, takes attendance'),
 (4, 'BATCH_ADVISER', 'Batch Adviser', 'Manages sections and assigns subjects to sections'),
 (5, 'PROGRAM_HEAD',  'Program Head',  'Manages terms, subjects and pre-electives; views reports'),
 (6, 'ADMIN',         'Admin',         'Full system access');

-- Settings ------------------------------------------------------------
INSERT INTO settings (setting_key, setting_value, description) VALUES
 ('student_id_pattern', '^[0-9]{4}-[0-9]{4}$', 'Regular expression a Student ID must match (no delimiters)'),
 ('student_id_example', '2026-0001',           'Example shown to students on the profile form'),
 ('default_signup_role', 'STUDENT',            'Role given to a brand-new Google login');

-- Pre-electives (names are placeholders — replace with official names) --
INSERT INTO pre_electives (id, code, name, description) VALUES
 (1, 'BAN', 'BAN Track', 'Placeholder description — replace with the official track name'),
 (2, 'MGD', 'MGD Track', 'Placeholder description — replace with the official track name'),
 (3, 'MMD', 'MMD Track', 'Placeholder description — replace with the official track name');

-- Terms ---------------------------------------------------------------
INSERT INTO terms (id, school_year, semester, label, start_date, end_date, is_active) VALUES
 (1, '2026-2027', 'FIRST',  '1st Sem 2026-2027', '2026-08-10', '2026-12-18', 1),
 (2, '2026-2027', 'SECOND', '2nd Sem 2026-2027', '2027-01-11', '2027-05-28', 0);

-- Users (placeholder names) -------------------------------------------
INSERT INTO users (id, email, last_name, first_name, middle_name, no_middle_name, suffix, profile_completed_at) VALUES
 (1, 'admin@{{SCHOOL_EMAIL_DOMAIN}}',       'Admin',   'System',  NULL,     1, NULL, NOW()),
 (2, 'programhead@{{SCHOOL_EMAIL_DOMAIN}}', 'Head',    'Program', 'Sample', 0, NULL, NOW()),
 (3, 'adviser1@{{SCHOOL_EMAIL_DOMAIN}}',    'Adviser', 'Batch',   'Sample', 0, NULL, NOW()),
 (4, 'faculty1@{{SCHOOL_EMAIL_DOMAIN}}',    'Faculty', 'One',     'Sample', 0, NULL, NOW()),
 (5, 'faculty2@{{SCHOOL_EMAIL_DOMAIN}}',    'Faculty', 'Two',     NULL,     1, 'Jr.', NOW()),
 (6, 'mayor1@{{SCHOOL_EMAIL_DOMAIN}}',      'Mayor',   'Class',   'Sample', 0, NULL, NOW()),
 (7, 'student1@{{SCHOOL_EMAIL_DOMAIN}}',    'Student', 'One',     'Sample', 0, NULL, NOW()),
 (8, 'student2@{{SCHOOL_EMAIL_DOMAIN}}',    'Student', 'Two',     NULL,     1, NULL, NOW()),
 (9, 'student3@{{SCHOOL_EMAIL_DOMAIN}}',    'Student', 'Three',   'Sample', 0, NULL, NOW());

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

-- Rooms (BE-2 table; placeholders until the real room list is gathered) --
INSERT INTO rooms (id, room_no, code, name, building, floor, capacity, room_type, notes) VALUES
 (1, 'RM-0001', 'RM-101',  'Room 101',       'IT Building', 1, 40, 'CLASSROOM',  'Projector'),
 (2, 'RM-0002', 'RM-102',  'Room 102',       'IT Building', 1, 40, 'CLASSROOM',  NULL),
 (3, 'RM-0003', 'LAB-201', 'Computer Lab 1', 'IT Building', 2, 35, 'LABORATORY', 'PCs not working; used as a plain room'),
 (4, 'RM-0004', 'LAB-202', 'Computer Lab 2', 'IT Building', 2, 35, 'LABORATORY', NULL),
 (5, 'RM-0005', 'RM-103',  'Room 103',       'IT Building', 1, 30, 'CLASSROOM',  NULL);

-- Subjects (generic catalog) -------------------------------------------
INSERT INTO subjects (id, subject_no, code, title, description, subject_type, units, lecture_hours, lab_hours, year_level, semester, pre_elective_id) VALUES
 (1, 'SUBJ-0001', 'IT 101', 'Introduction to Computing',  'Placeholder description', 'LEC_LAB', 3.0, 2, 3, 1, 'FIRST', NULL),
 (2, 'SUBJ-0002', 'IT 102', 'Computer Programming 1',     'Placeholder description', 'LEC_LAB', 3.0, 2, 3, 1, 'FIRST', NULL),
 (3, 'SUBJ-0003', 'IT 103', 'Discrete Mathematics',       'Placeholder description', 'LECTURE', 3.0, 3, 0, 1, 'FIRST', NULL),
 (4, 'SUBJ-0004', 'IT 301', 'Sample Track Subject (BAN)', 'Placeholder description', 'LEC_LAB', 3.0, 2, 3, 3, 'FIRST', 1);

-- Sections ------------------------------------------------------------
INSERT INTO sections (id, term_id, year_level, pre_elective_id, letter, code, adviser_id, mayor_id) VALUES
 (1, 1, 1, NULL, 'X', 'IT1X',    3, 6),
 (2, 1, 1, NULL, 'Y', 'IT1Y',    3, NULL),
 (3, 1, 3, 1,    'X', 'ITBAN3X', 3, NULL);

-- Offerings (section x subject). NULL teacher = not yet claimed. ---------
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

-- Join requests and resulting enrollments ------------------------------
INSERT INTO join_requests (id, student_id, request_type, section_id, offering_id, status, decided_by, decided_at) VALUES
 (1, 6, 'REGULAR',   1,    NULL, 'CONFIRMED', 3,    NOW()),
 (2, 7, 'REGULAR',   1,    NULL, 'CONFIRMED', 6,    NOW()),
 (3, 8, 'IRREGULAR', NULL, 4,    'PENDING',   NULL, NULL);

INSERT INTO enrollments (student_id, offering_id, join_request_id, enrolled_by) VALUES
 (6, 1, 1, 3), (6, 2, 1, 3), (6, 3, 1, 3),
 (7, 1, 2, 6), (7, 2, 2, 6), (7, 3, 2, 6);
