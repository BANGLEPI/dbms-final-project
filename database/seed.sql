-- =====================================================================
--  Campus Room Booking System - Sample Data
--  Import AFTER schema.sql.
--
--  Booking dates are relative to CURDATE(), so the demo data always
--  covers "the past 2 weeks" and "the next 2 weeks" from the day you
--  import it.
--
--  Logins
--    Administrator : admin@campus.test  / admin123
--    Requesters    : <any requester email below> / password123
--                    e.g. andi.pratama@campus.test
-- =====================================================================

USE campus_room_booking;

-- ---------------------------------------------------------------------
-- Roles
-- ---------------------------------------------------------------------
INSERT INTO roles (role_id, role_name) VALUES
    (1, 'Requester'),
    (2, 'Administrator');

-- ---------------------------------------------------------------------
-- Departments
-- ---------------------------------------------------------------------
INSERT INTO departments (department_id, department_name) VALUES
    (1, 'Computer Science'),
    (2, 'Information Systems'),
    (3, 'Industrial Engineering'),
    (4, 'Mechanical Engineering'),
    (5, 'Business');

-- ---------------------------------------------------------------------
-- Users  (hash 1 = 'admin123', hash 2 = 'password123', bcrypt)
-- ---------------------------------------------------------------------
INSERT INTO users (user_id, role_id, department_id, campus_id, full_name, email, password_hash, created_at) VALUES
    (1,  2, 2, 'STF0001',    'Sarah Wijaya',        'admin@campus.test',             '$2y$10$PD2idyQ0Xo0zYIT7ZMmBDu0YEZtpMeLeAqf82q4KRSjRi7twkGLoS', NOW() - INTERVAL 120 DAY),
    (2,  1, 1, '2023010001', 'Andi Pratama',        'andi.pratama@campus.test',      '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 90 DAY),
    (3,  1, 1, '2023010002', 'Maria Gonzales',      'maria.gonzales@campus.test',    '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 88 DAY),
    (4,  1, 2, '2023020001', 'Budi Santoso',        'budi.santoso@campus.test',      '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 85 DAY),
    (5,  1, 2, '2023020002', 'Chen Wei Ling',       'chen.weiling@campus.test',      '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 80 DAY),
    (6,  1, 3, '2023030001', 'Dewi Lestari',        'dewi.lestari@campus.test',      '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 75 DAY),
    (7,  1, 3, '2023030002', 'James Okafor',        'james.okafor@campus.test',      '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 70 DAY),
    (8,  1, 4, '2023040001', 'Rizky Hidayat',       'rizky.hidayat@campus.test',     '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 65 DAY),
    (9,  1, 4, '2023040002', 'Emily Tan',           'emily.tan@campus.test',         '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 60 DAY),
    (10, 1, 5, '2023050001', 'Putri Ramadhani',     'putri.ramadhani@campus.test',   '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 55 DAY),
    (11, 1, 5, '2023050002', 'Michael Hartono',     'michael.hartono@campus.test',   '$2y$10$eA2eP.fcQFildQaTrWgw3OnAmyViTY8DU6YGmNWNP4BMp8I7TFZ5C', NOW() - INTERVAL 50 DAY);

-- ---------------------------------------------------------------------
-- Buildings
-- ---------------------------------------------------------------------
INSERT INTO buildings (building_id, building_name, location) VALUES
    (1, 'Engineering Building', 'North Campus, Block A'),
    (2, 'Learning Commons',     'Central Campus, next to the Main Library');

-- ---------------------------------------------------------------------
-- Rooms  (6 classrooms cap 30-60, 4 study rooms cap 4-8)
-- ENG-301 is deactivated (under renovation) to demo is_active = 0 and
-- the inactive_reason that requesters see in the room search.
-- ---------------------------------------------------------------------
INSERT INTO rooms (room_id, building_id, room_code, room_name, room_type, floor, capacity, is_active, inactive_reason) VALUES
    (1,  1, 'ENG-101', 'Lecture Hall 101',        'Classroom',  1, 60, 1, NULL),
    (2,  1, 'ENG-102', 'Classroom 102',           'Classroom',  1, 40, 1, NULL),
    (3,  1, 'ENG-201', 'Computer Lab 201',        'Classroom',  2, 30, 1, NULL),
    (4,  1, 'ENG-202', 'Seminar Room 202',        'Classroom',  2, 35, 1, NULL),
    (5,  1, 'ENG-301', 'Classroom 301',           'Classroom',  3, 50, 0, 'Under renovation: new ceiling and lighting until January.'),
    (6,  2, 'LC-S01',  'Study Room A',            'Study Room', 1, 4,  1, NULL),
    (7,  2, 'LC-S02',  'Study Room B',            'Study Room', 1, 6,  1, NULL),
    (8,  2, 'LC-S03',  'Study Room C',            'Study Room', 2, 8,  1, NULL),
    (9,  2, 'LC-S04',  'Study Room D',            'Study Room', 2, 4,  1, NULL),
    (10, 2, 'LC-C01',  'Collaboration Classroom', 'Classroom',  3, 30, 1, NULL);

-- ---------------------------------------------------------------------
-- Facilities
-- ---------------------------------------------------------------------
INSERT INTO facilities (facility_id, facility_name) VALUES
    (1, 'Projector'),
    (2, 'Whiteboard'),
    (3, 'Air Conditioner'),
    (4, 'Smart TV'),
    (5, 'Video Conference Kit'),
    (6, 'Desktop Computer');

-- ---------------------------------------------------------------------
-- Room facilities (M:N with quantity)
-- ---------------------------------------------------------------------
INSERT INTO room_facilities (room_id, facility_id, quantity) VALUES
    (1, 1, 2), (1, 2, 2), (1, 3, 4), (1, 5, 1),
    (2, 1, 1), (2, 2, 1), (2, 3, 2),
    (3, 1, 1), (3, 2, 1), (3, 3, 2), (3, 6, 30),
    (4, 1, 1), (4, 2, 1), (4, 3, 2), (4, 5, 1),
    (5, 1, 1), (5, 2, 2), (5, 3, 3),
    (6, 2, 1), (6, 3, 1),
    (7, 2, 1), (7, 3, 1), (7, 4, 1),
    (8, 2, 1), (8, 3, 1), (8, 4, 1), (8, 5, 1),
    (9, 2, 1), (9, 3, 1),
    (10, 1, 1), (10, 2, 3), (10, 3, 2), (10, 4, 2);

-- ---------------------------------------------------------------------
-- Bookings (34 rows: Booked, Cancelled and Completed)
--
-- Bookings are confirmed immediately (status 'Booked'); there is no
-- approval step. No two Booked/Completed rows of the same room overlap.
--
-- DEMO: ENG-102, two days from today
--   #20  12:00-13:00  #18  13:00-15:00  #19  15:00-16:00
--   Three back-to-back bookings. Booking ENG-102 for 14:00-16:00 that
--   day is refused because it overlaps #18 (and #19).
-- DEMO: cancelling (log in as Andi Pratama)
--   #18  more than 24 hours away -> Andi can cancel it (with a reason)
--   #34  tomorrow 08:00          -> less than 24 hours away (during the day),
--                                   so Andi can NOT cancel it; the admin can
--   #28  cancelled by Andi himself, #4 / #10 / #29 cancelled by the admin
-- #13 and #14 are 'Booked' but already in the past: they switch to
-- 'Completed' the first time a dashboard is opened (business rule 6).
-- ---------------------------------------------------------------------
INSERT INTO bookings
    (booking_id, user_id, room_id, booking_date, start_time, end_time, purpose, attendees, status,
     created_at, cancelled_by, cancelled_at, cancel_reason)
VALUES
-- ---------- past two weeks ----------
    (1,  2, 6,  CURDATE() - INTERVAL 13 DAY, '09:00', '11:00', 'Algorithms study group', 4, 'Completed',
         TIMESTAMP(CURDATE() - INTERVAL 16 DAY, '10:12:00'), NULL, NULL, NULL),
    (2,  4, 1,  CURDATE() - INTERVAL 12 DAY, '08:00', '10:00', 'Database Systems guest lecture', 55, 'Completed',
         TIMESTAMP(CURDATE() - INTERVAL 18 DAY, '14:05:00'), NULL, NULL, NULL),
    (3,  6, 3,  CURDATE() - INTERVAL 12 DAY, '13:00', '16:00', 'Simulation lab practice (Arena)', 25, 'Completed',
         TIMESTAMP(CURDATE() - INTERVAL 15 DAY, '11:40:00'), NULL, NULL, NULL),
    (4,  10, 7, CURDATE() - INTERVAL 11 DAY, '10:00', '12:00', 'Marketing case discussion', 5, 'Cancelled',
         TIMESTAMP(CURDATE() - INTERVAL 13 DAY, '16:20:00'), 1, TIMESTAMP(CURDATE() - INTERVAL 12 DAY, '08:45:00'), 'Room is reserved for the accreditation visit that morning.'),
    (5,  8, 4,  CURDATE() - INTERVAL 10 DAY, '14:00', '16:00', 'Thermodynamics tutorial', 30, 'Completed',
         TIMESTAMP(CURDATE() - INTERVAL 14 DAY, '09:30:00'), NULL, NULL, NULL),
    (6,  3, 8,  CURDATE() - INTERVAL 9 DAY,  '15:00', '17:00', 'Capstone project meeting', 7, 'Cancelled',
         TIMESTAMP(CURDATE() - INTERVAL 12 DAY, '19:02:00'), 3, TIMESTAMP(CURDATE() - INTERVAL 11 DAY, '09:20:00'), 'Our supervisor moved the meeting online.'),
    (7,  5, 2,  CURDATE() - INTERVAL 8 DAY,  '09:00', '11:00', 'IS student association briefing', 38, 'Completed',
         TIMESTAMP(CURDATE() - INTERVAL 11 DAY, '15:45:00'), NULL, NULL, NULL),
    (8,  11, 10, CURDATE() - INTERVAL 7 DAY, '13:00', '15:00', 'Entrepreneurship workshop', 28, 'Completed',
         TIMESTAMP(CURDATE() - INTERVAL 10 DAY, '12:30:00'), NULL, NULL, NULL),
    (9,  7, 9,  CURDATE() - INTERVAL 6 DAY,  '10:00', '11:00', 'Thesis consultation preparation', 3, 'Completed',
         TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '20:10:00'), NULL, NULL, NULL),
    (10, 9, 1,  CURDATE() - INTERVAL 5 DAY,  '10:00', '12:00', 'Mechanical design review', 45, 'Cancelled',
         TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '10:00:00'), 1, TIMESTAMP(CURDATE() - INTERVAL 7 DAY, '11:30:00'), 'The hall is needed for a faculty seminar. Please book ENG-102 instead.'),
    (11, 2, 3,  CURDATE() - INTERVAL 4 DAY,  '08:00', '10:00', 'Web programming lab session', 28, 'Completed',
         TIMESTAMP(CURDATE() - INTERVAL 7 DAY, '13:25:00'), NULL, NULL, NULL),
    (12, 4, 6,  CURDATE() - INTERVAL 3 DAY,  '15:00', '17:00', 'Group assignment: ERD design', 4, 'Cancelled',
         TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '21:15:00'), 4, TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '22:00:00'), 'We finished the ERD earlier than planned.'),
    (13, 6, 2,  CURDATE() - INTERVAL 2 DAY,  '13:00', '15:00', 'Operations research tutorial', 35, 'Booked',
         TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '09:50:00'), NULL, NULL, NULL),
    (14, 10, 8, CURDATE() - INTERVAL 1 DAY,  '09:00', '11:00', 'Business plan pitching practice', 6, 'Booked',
         TIMESTAMP(CURDATE() - INTERVAL 4 DAY, '17:35:00'), NULL, NULL, NULL),
-- ---------- today ----------
    (15, 3, 1,  CURDATE(),                   '15:00', '17:00', 'Programming contest training', 40, 'Booked',
         NOW() - INTERVAL 3 DAY, NULL, NULL, NULL),
    (16, 5, 7,  CURDATE(),                   '14:00', '16:00', 'Systems analysis group work', 5, 'Booked',
         NOW() - INTERVAL 1 DAY, NULL, NULL, NULL),
    (17, 8, 4,  CURDATE(),                   '15:00', '17:00', 'Fluid mechanics problem session', 26, 'Booked',
         NOW() - INTERVAL 4 DAY, NULL, NULL, NULL),
-- ---------- next two weeks ----------
    (18, 2, 2,  CURDATE() + INTERVAL 2 DAY,  '13:00', '15:00', 'Data Structures midterm review', 35, 'Booked',
         NOW() - INTERVAL 4 DAY, NULL, NULL, NULL),
    (19, 7, 2,  CURDATE() + INTERVAL 2 DAY,  '15:00', '16:00', 'Quality control seminar', 30, 'Booked',
         NOW() - INTERVAL 3 DAY, NULL, NULL, NULL),
    (20, 11, 2, CURDATE() + INTERVAL 2 DAY,  '12:00', '13:00', 'Finance club general meeting', 25, 'Booked',
         NOW() - INTERVAL 2 DAY, NULL, NULL, NULL),
    (21, 9, 3,  CURDATE() + INTERVAL 2 DAY,  '14:00', '16:00', 'CAD software workshop', 20, 'Booked',
         NOW() - INTERVAL 2 DAY, NULL, NULL, NULL),
    (22, 4, 7,  CURDATE() + INTERVAL 3 DAY,  '10:00', '12:00', 'Database project sprint', 6, 'Booked',
         NOW() - INTERVAL 5 DAY, NULL, NULL, NULL),
    (23, 6, 7,  CURDATE() + INTERVAL 3 DAY,  '12:00', '13:00', 'Ergonomics study group', 4, 'Booked',
         NOW() - INTERVAL 2 DAY, NULL, NULL, NULL),
    (24, 10, 10, CURDATE() + INTERVAL 4 DAY, '09:00', '12:00', 'Business analytics bootcamp', 30, 'Booked',
         NOW() - INTERVAL 6 DAY, NULL, NULL, NULL),
    (25, 3, 6,  CURDATE() + INTERVAL 5 DAY,  '14:00', '16:00', 'Machine learning reading group', 4, 'Booked',
         NOW() - INTERVAL 1 DAY, NULL, NULL, NULL),
    (26, 8, 3,  CURDATE() + INTERVAL 5 DAY,  '08:00', '10:00', 'MATLAB lab session', 28, 'Booked',
         NOW() - INTERVAL 1 DAY, NULL, NULL, NULL),
    (27, 5, 1,  CURDATE() + INTERVAL 6 DAY,  '13:00', '16:00', 'IS career talk with industry alumni', 58, 'Booked',
         NOW() - INTERVAL 7 DAY, NULL, NULL, NULL),
    (28, 2, 9,  CURDATE() + INTERVAL 7 DAY,  '10:00', '12:00', 'Peer tutoring: discrete mathematics', 3, 'Cancelled',
         NOW() - INTERVAL 4 DAY, 2, NOW() - INTERVAL 2 DAY, 'Tutoring session moved to the library.'),
    (29, 7, 4,  CURDATE() + INTERVAL 8 DAY,  '09:00', '11:00', 'Lean manufacturing case study', 32, 'Cancelled',
         NOW() - INTERVAL 3 DAY, 1, NOW() - INTERVAL 2 DAY, 'Department events must be booked by the department coordinator.'),
    (30, 11, 8, CURDATE() + INTERVAL 9 DAY,  '15:00', '17:00', 'Accounting study group', 8, 'Booked',
         NOW() - INTERVAL 1 DAY, NULL, NULL, NULL),
    (31, 9, 10, CURDATE() + INTERVAL 10 DAY, '13:00', '15:00', 'Robotics club meeting', 25, 'Booked',
         NOW() - INTERVAL 5 DAY, NULL, NULL, NULL),
    (32, 4, 2,  CURDATE() + INTERVAL 12 DAY, '08:00', '10:00', 'Software testing workshop', 36, 'Booked',
         NOW() - INTERVAL 1 DAY, NULL, NULL, NULL),
    (33, 6, 1,  CURDATE() + INTERVAL 13 DAY, '10:00', '12:00', 'Industrial engineering seminar', 50, 'Booked',
         NOW() - INTERVAL 6 DAY, NULL, NULL, NULL),
    (34, 2, 6,  CURDATE() + INTERVAL 1 DAY,  '08:00', '10:00', 'Operating systems study group', 4, 'Booked',
         NOW() - INTERVAL 1 DAY, NULL, NULL, NULL);
