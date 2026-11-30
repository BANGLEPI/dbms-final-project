-- =====================================================================
--  Campus Room Booking System - Key SQL queries (for the report)
--
--  These are the queries the PHP application runs (see
--  includes/booking.php and the admin/requester pages).  In PHP every
--  value is passed as a PDO prepared-statement parameter ("?" or
--  ":name"); here the parameters are shown as @variables so each query
--  can be run directly in phpMyAdmin's SQL tab for demonstration.
--
--  Run on the seeded database:  USE campus_room_booking;
--
--  NOTE: Q2, Q5, Q6 and Q7 CHANGE data (insert a booking, cancel #18,
--  cancel #34, complete past bookings).  Run single queries for
--  screenshots, or re-import schema.sql + seed.sql after running the
--  whole file.
-- =====================================================================

USE campus_room_booking;


-- =====================================================================
-- Q1. OVERLAP CHECK (business rule 1)
-- ---------------------------------------------------------------------
-- Two time intervals [s1, e1) and [s2, e2) on the same day overlap
-- exactly when   s1 < e2  AND  e1 > s2.
--
--   existing.start_time < new.end_time  AND  existing.end_time > new.start_time
--
-- The comparisons are STRICT, so back-to-back bookings do not overlap:
--   existing 10:00-11:00, new 11:00-12:00  ->  10:00 < 12:00 is TRUE,
--   but 11:00 > 11:00 is FALSE  ->  no overlap, booking allowed.
--
-- Only 'Booked' rows block a slot: a Cancelled booking frees its slot
-- again, and Completed bookings are in the past.  The filter
-- (room_id, booking_date, status) is served by the composite index
-- idx_bookings_room_date_status.
-- =====================================================================
SET @room_id = 2, @booking_date = CURDATE() + INTERVAL 2 DAY,
    @new_start = '14:00:00', @new_end = '16:00:00';

SELECT booking_id, user_id, start_time, end_time
  FROM bookings
 WHERE room_id      = @room_id
   AND booking_date = @booking_date
   AND status       = 'Booked'
   AND start_time   < @new_end        -- existing starts before the new one ends
   AND end_time     > @new_start      -- existing ends after the new one starts
 ORDER BY start_time
 LIMIT 1;
-- Seed data result: booking #18 (13:00-15:00) -> ENG-102 14:00-16:00 cannot be booked.

-- Back-to-back example: 16:00-17:00 right after #19 (15:00-16:00) -> empty result.
SELECT booking_id, start_time, end_time
  FROM bookings
 WHERE room_id = 2 AND booking_date = CURDATE() + INTERVAL 2 DAY AND status = 'Booked'
   AND start_time < '17:00:00'
   AND end_time   > '16:00:00';


-- =====================================================================
-- Q2. BOOKING TRANSACTION (business rule 2) - instant booking
-- ---------------------------------------------------------------------
-- There is no approval step: if the room is free, the booking is saved
-- as 'Booked' immediately.
--
-- Problem: two users click "Book" for the same free slot at the same
-- moment.  Both run the overlap check, both see "free", both INSERT
-- -> double booking (a race condition).
--
-- Solution: run the check and the INSERT in ONE transaction and lock the
-- ROOM row first with SELECT ... FOR UPDATE.  Every booking of that room
-- must take the same lock, so bookings of the same room run one after
-- another; bookings of different rooms are not blocked.  The overlap
-- check itself is also a locking read (FOR UPDATE), which always reads
-- the newest committed rows (not an old snapshot).  The second user waits
-- at step 1, then sees the first booking at step 3 and is refused.
--
-- In PHP (includes/booking.php -> create_booking()):
--   * room inactive, too small, or the overlap query returns a row
--       -> ROLLBACK + message, e.g. "ENG-102 is already booked for
--          13:00-15:00 on that day. Please choose another time or room."
--   * otherwise INSERT ... 'Booked' and COMMIT
-- Before the transaction PHP has checked rule 7 (today or later,
-- 08:00-17:00) and that a purpose was given.
-- =====================================================================
SET @user_id = 2, @room_id = 6, @booking_date = CURDATE() + INTERVAL 6 DAY,
    @new_start = '10:00:00', @new_end = '12:00:00', @attendees = 4;

START TRANSACTION;

    -- 1. Lock the room row: concurrent bookings of this room now wait here.
    SELECT room_id, room_code, capacity, is_active
      FROM rooms
     WHERE room_id = @room_id
       FOR UPDATE;
    --    (rule 3: PHP refuses when @attendees > capacity -> ROLLBACK)

    -- 2. Overlap check against Booked rows of the same room and date
    --    (Q1, as a locking read).  A returned row means: ROLLBACK.
    SELECT booking_id, start_time, end_time
      FROM bookings
     WHERE room_id      = @room_id
       AND booking_date = @booking_date
       AND status       = 'Booked'
       AND start_time   < @new_end
       AND end_time     > @new_start
     LIMIT 1
       FOR UPDATE;

    -- 3. The room is free: book it immediately.
    INSERT INTO bookings (user_id, room_id, booking_date, start_time, end_time, purpose, attendees, status)
    VALUES (@user_id, @room_id, @booking_date, @new_start, @new_end, 'Study group for the DBMS final exam', @attendees, 'Booked');

COMMIT;      -- (the application issues ROLLBACK instead when a check fails)


-- =====================================================================
-- Q3. AVAILABILITY SEARCH ("Find a Room")
-- ---------------------------------------------------------------------
-- Active rooms that are big enough and have NO Booked booking that
-- overlaps the requested slot (NOT EXISTS + overlap condition from Q1).
-- LEFT JOINs to room_facilities/facilities list each room's equipment;
-- GROUP_CONCAT folds the M:N rows into one line per room.
-- The app also has an optional room-type filter:
--     AND (:type = '' OR r.room_type = :type)      ('' = any type)
-- =====================================================================
SET @booking_date = CURDATE() + INTERVAL 2 DAY, @new_start = '13:00:00', @new_end = '15:00:00',
    @attendees = 20;

SELECT r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity,
       b.building_name,
       GROUP_CONCAT(
           CASE WHEN rf.quantity > 1 THEN CONCAT(f.facility_name, ' ×', rf.quantity)
                ELSE f.facility_name END
           ORDER BY f.facility_name SEPARATOR ', ') AS facilities
  FROM rooms r
  JOIN buildings b             ON b.building_id = r.building_id
  LEFT JOIN room_facilities rf ON rf.room_id = r.room_id
  LEFT JOIN facilities f       ON f.facility_id = rf.facility_id
 WHERE r.is_active = 1
   AND r.capacity >= @attendees
   -- AND r.room_type = 'Classroom'          -- optional room-type filter
   AND NOT EXISTS (
         SELECT 1
           FROM bookings bk
          WHERE bk.room_id      = r.room_id
            AND bk.booking_date = @booking_date
            AND bk.status       = 'Booked'
            AND bk.start_time   < @new_end
            AND bk.end_time     > @new_start
       )
 GROUP BY r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity, b.building_name
 ORDER BY r.capacity, r.room_code;
-- Seed data: ENG-102 is NOT listed (#18 13:00-15:00), ENG-201 is NOT listed
-- (#21 14:00-16:00), ENG-301 is not listed (inactive), study rooms are not
-- listed (capacity < 20).


-- =====================================================================
-- Q4. CAPACITY CHECK (business rule 3)
-- ---------------------------------------------------------------------
-- A CHECK constraint cannot compare with another table, so PHP reads the
-- (locked) room row in Q2 and refuses the booking when attendees > capacity.
-- =====================================================================
SET @room_id = 6, @attendees = 5;
SELECT room_code, capacity, is_active,
       (@attendees <= capacity) AS attendees_fit
  FROM rooms
 WHERE room_id = @room_id;          -- LC-S01: capacity 4 -> attendees_fit = 0


-- =====================================================================
-- Q5. REQUESTER CANCELS OWN BOOKING (business rule 5)
-- ---------------------------------------------------------------------
-- Every condition is in the WHERE clause, so the UPDATE either changes
-- exactly one row (allowed) or zero rows (not allowed):
--   * the booking belongs to the logged-in requester
--   * it is still 'Booked'
--   * it starts at least 24 hours from now
--     (TIMESTAMP() joins the DATE and TIME columns into one DATETIME)
-- A reason is required (PHP checks it is 5-255 characters); who, when
-- and why are stored, as the CHECK chk_bookings_cancel demands.
-- =====================================================================
SET @booking_id = 18, @user_id = 2, @reason = 'Midterm review moved online.';
UPDATE bookings
   SET status        = 'Cancelled',
       cancelled_by  = @user_id,
       cancelled_at  = NOW(),
       cancel_reason = @reason
 WHERE booking_id = @booking_id
   AND user_id    = @user_id
   AND status     = 'Booked'
   AND TIMESTAMP(booking_date, start_time) >= NOW() + INTERVAL 24 HOUR;
-- #34 (Andi, tomorrow 08:00) is less than 24 hours away during the day,
-- so the same UPDATE for #34 changes 0 rows.


-- =====================================================================
-- Q6. ADMINISTRATOR CANCELS A BOOKING
-- ---------------------------------------------------------------------
-- Same as Q5 but for any requester's booking and without the 24-hour
-- limit: allowed as long as the booking has not started.  The reason is
-- shown to the requester in My Bookings.
-- =====================================================================
SET @booking_id = 34, @admin_id = 1, @reason = 'Room needed for an urgent faculty meeting.';
UPDATE bookings
   SET status        = 'Cancelled',
       cancelled_by  = @admin_id,
       cancelled_at  = NOW(),
       cancel_reason = @reason
 WHERE booking_id = @booking_id
   AND status     = 'Booked'
   AND TIMESTAMP(booking_date, start_time) > NOW();


-- =====================================================================
-- Q7. AUTO-COMPLETE PAST BOOKINGS (business rule 6)
-- ---------------------------------------------------------------------
-- Runs every time a dashboard loads.  Booked bookings whose end time has
-- passed are marked 'Completed'.
-- =====================================================================
UPDATE bookings
   SET status = 'Completed'
 WHERE status = 'Booked'
   AND TIMESTAMP(booking_date, end_time) <= NOW();


-- =====================================================================
-- Q8. ADMIN BOOKINGS LIST WITH WHO CANCELLED (two joins to users)
-- ---------------------------------------------------------------------
-- users is joined twice: once as the requester (u) and once, with a LEFT
-- JOIN, as the person who cancelled (cu) - NULL for bookings that were
-- not cancelled.  The role tells whether the requester or an admin did it.
-- Tabs on the page: Upcoming = 'Booked', Cancelled, Completed, All.
-- =====================================================================
SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, r.room_code,
       u.full_name AS requester, b.status,
       cu.full_name AS cancelled_by_name, cr.role_name AS cancelled_by_role, b.cancel_reason
  FROM bookings b
  JOIN rooms r       ON r.room_id = b.room_id
  JOIN users u       ON u.user_id = b.user_id
  LEFT JOIN users cu ON cu.user_id = b.cancelled_by
  LEFT JOIN roles cr ON cr.role_id = cu.role_id
 WHERE b.status = 'Cancelled'
 ORDER BY b.booking_date DESC, b.start_time DESC;


-- =====================================================================
-- Q9. BOOKINGS STARTING WITHIN 24 HOURS
-- ---------------------------------------------------------------------
-- These can no longer be cancelled by the requester, only by an admin
-- (the admin Bookings page marks them "< 24 h").
-- =====================================================================
SELECT b.booking_id, b.booking_date, b.start_time, r.room_code, u.full_name
  FROM bookings b
  JOIN rooms r ON r.room_id = b.room_id
  JOIN users u ON u.user_id = b.user_id
 WHERE b.status = 'Booked'
   AND TIMESTAMP(b.booking_date, b.start_time) >  NOW()
   AND TIMESTAMP(b.booking_date, b.start_time) <  NOW() + INTERVAL 24 HOUR
 ORDER BY b.booking_date, b.start_time;


-- =====================================================================
-- Q10. ROOM SCHEDULE (booked rooms, sorted by date and time)
-- ---------------------------------------------------------------------
-- "Show" filter on the page:
--   Upcoming bookings (default) : AND b.booking_date >= CURDATE()   earliest day first
--   Today only                  : AND b.booking_date =  CURDATE()
--   Specific date               : AND b.booking_date =  @date
--   Past bookings               : AND b.booking_date <  CURDATE()   ORDER BY b.booking_date DESC
--   All bookings                : no date condition
-- The room is an optional extra filter (example below).
-- =====================================================================
SELECT b.booking_date, b.start_time, b.end_time, r.room_code, u.full_name, b.purpose, b.status
  FROM bookings b
  JOIN rooms r ON r.room_id = b.room_id
  JOIN users u ON u.user_id = b.user_id
 WHERE b.status IN ('Booked', 'Completed')
   AND b.booking_date >= CURDATE()
 ORDER BY b.booking_date, b.start_time, r.room_code;

-- With both optional filters (one room, one day):
SET @room_id = 2, @schedule_date = CURDATE() + INTERVAL 2 DAY;
SELECT b.booking_date, b.start_time, b.end_time, r.room_code, u.full_name, d.department_name, b.purpose, b.status
  FROM bookings b
  JOIN rooms r       ON r.room_id = b.room_id
  JOIN users u       ON u.user_id = b.user_id
  JOIN departments d ON d.department_id = u.department_id
 WHERE b.status IN ('Booked', 'Completed')
   AND b.room_id = @room_id
   AND b.booking_date = @schedule_date
 ORDER BY b.booking_date, b.start_time;


-- =====================================================================
-- Q11. ADMIN DASHBOARD COUNTERS (scalar subqueries in one SELECT)
-- =====================================================================
SELECT
    (SELECT COUNT(*) FROM bookings WHERE status = 'Booked')                                             AS upcoming_bookings,
    (SELECT COUNT(*) FROM bookings WHERE booking_date = CURDATE() AND status IN ('Booked','Completed'))  AS todays_bookings,
    (SELECT COUNT(*) FROM rooms    WHERE is_active = 1)                                                 AS active_rooms,
    (SELECT COUNT(*) FROM users)                                                                        AS total_users;


-- =====================================================================
-- REPORTS (GROUP BY + JOIN)
-- In MySQL a comparison returns 1/0, so SUM(status = 'Cancelled') counts
-- the rows with that status.  "Confirmed" = Booked or Completed.
-- =====================================================================

-- R1. Bookings per room
--     LEFT JOIN keeps rooms that have no bookings (they show 0).
--     confirmed_hours = total booked time of confirmed bookings.
SELECT r.room_code, r.room_name, bl.building_name, r.capacity,
       COUNT(b.booking_id)                                       AS total_bookings,
       COALESCE(SUM(b.status IN ('Booked', 'Completed')), 0)     AS confirmed,
       COALESCE(SUM(b.status = 'Cancelled'), 0)                  AS cancelled,
       ROUND(COALESCE(SUM(CASE WHEN b.status IN ('Booked', 'Completed')
                               THEN TIME_TO_SEC(TIMEDIFF(b.end_time, b.start_time)) END), 0) / 3600, 1) AS confirmed_hours
  FROM rooms r
  JOIN buildings bl    ON bl.building_id = r.building_id
  LEFT JOIN bookings b ON b.room_id = r.room_id
 GROUP BY r.room_id, r.room_code, r.room_name, bl.building_name, r.capacity
 ORDER BY total_bookings DESC, r.room_code;

-- R2. Bookings per department (departments -> users -> bookings)
SELECT d.department_name,
       COUNT(DISTINCT u.user_id)                                 AS users,
       COUNT(b.booking_id)                                       AS total_bookings,
       COALESCE(SUM(b.status IN ('Booked', 'Completed')), 0)     AS confirmed,
       COALESCE(SUM(b.status = 'Cancelled'), 0)                  AS cancelled,
       ROUND(AVG(b.attendees), 1)                                AS avg_attendees
  FROM departments d
  LEFT JOIN users u    ON u.department_id = d.department_id
  LEFT JOIN bookings b ON b.user_id = u.user_id
 GROUP BY d.department_id, d.department_name
 ORDER BY total_bookings DESC, d.department_name;

-- R3. Bookings per weekday  (WEEKDAY(): 0 = Monday ... 6 = Sunday)
--     The PHP page adds weekdays with 0 bookings so all 7 days are shown.
SELECT WEEKDAY(b.booking_date)                       AS weekday_no,
       DAYNAME(b.booking_date)                       AS weekday_name,
       COUNT(*)                                      AS total_bookings,
       SUM(b.status IN ('Booked', 'Completed'))      AS confirmed,
       SUM(b.status = 'Cancelled')                   AS cancelled
  FROM bookings b
 GROUP BY WEEKDAY(b.booking_date), DAYNAME(b.booking_date)
 ORDER BY weekday_no;

-- R4. Who cancels? Cancellations by requesters vs. administrators
SELECT cr.role_name AS cancelled_by_role, COUNT(*) AS cancellations
  FROM bookings b
  JOIN users cu ON cu.user_id = b.cancelled_by
  JOIN roles cr ON cr.role_id = cu.role_id
 WHERE b.status = 'Cancelled'
 GROUP BY cr.role_name;


-- =====================================================================
-- OTHER QUERIES USED BY THE APP
-- =====================================================================

-- Login: find the account by email AND the role of the login page
-- (login.php = 'Requester', admin/login.php = 'Administrator').
-- password_verify() is done in PHP.
SELECT u.user_id, u.password_hash, r.role_name
  FROM users u JOIN roles r ON r.role_id = u.role_id
 WHERE u.email = 'admin@campus.test'
   AND r.role_name = 'Administrator';

-- Register: new accounts always get the 'Requester' role (INSERT ... SELECT).
--   INSERT INTO users (role_id, department_id, campus_id, full_name, email, password_hash)
--   SELECT role_id, ?, ?, ?, ?, ? FROM roles WHERE role_name = 'Requester';

-- Change a user's role (User Management).
--   UPDATE users SET role_id = ? WHERE user_id = ?;

-- Close a room with a reason (soft delete - booking history is kept).
-- ONE transaction, so the room is closed and its bookings cancelled together:
--   START TRANSACTION;
--   SELECT room_code, is_active FROM rooms WHERE room_id = ? FOR UPDATE;   -- same lock a new booking takes
--   UPDATE rooms SET is_active = 0, inactive_reason = ? WHERE room_id = ?;
--   UPDATE bookings
--      SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(),
--          cancel_reason = CONCAT('Room closed: ', ?)
--    WHERE room_id = ? AND status = 'Booked'
--      AND TIMESTAMP(booking_date, start_time) > NOW();                    -- only bookings that haven't started
--   COMMIT;
-- Reopen it (cancelled bookings stay cancelled):
--   UPDATE rooms SET is_active = 1, inactive_reason = NULL WHERE room_id = ? AND is_active = 0;
-- Closed rooms shown in the room search with their reason:
--   SELECT room_code, room_name, capacity, inactive_reason FROM rooms
--    WHERE is_active = 0 AND capacity >= ? AND (? = '' OR room_type = ?);

-- Save a room's facilities (inside a transaction together with the room row):
--   DELETE FROM room_facilities WHERE room_id = ?;
--   INSERT INTO room_facilities (room_id, facility_id, quantity) VALUES (?, ?, ?);  -- per facility

-- Delete a building / facility: ON DELETE RESTRICT makes MySQL refuse
-- (error 1451) while rooms / room_facilities rows still reference it.
--   DELETE FROM buildings WHERE building_id = ?;
