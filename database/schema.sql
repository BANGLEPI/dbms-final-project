-- =====================================================================
--  Campus Room Booking System - Database Schema
--  Target: MySQL 8.0 / MariaDB 10.4+ (XAMPP), InnoDB, utf8mb4
--  Normal form: 3NF (every non-key attribute depends on the key,
--  the whole key, and nothing but the key).
--
--  Import order:  1) schema.sql   2) seed.sql
-- =====================================================================

DROP DATABASE IF EXISTS campus_room_booking;
CREATE DATABASE campus_room_booking
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE campus_room_booking;

-- ---------------------------------------------------------------------
-- 1. roles : lookup table for user roles ('Requester', 'Administrator')
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    role_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_name   VARCHAR(30)  NOT NULL,
    CONSTRAINT pk_roles PRIMARY KEY (role_id),
    CONSTRAINT uq_roles_name UNIQUE (role_name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. departments : academic departments users belong to
-- ---------------------------------------------------------------------
CREATE TABLE departments (
    department_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    department_name  VARCHAR(100) NOT NULL,
    CONSTRAINT pk_departments PRIMARY KEY (department_id),
    CONSTRAINT uq_departments_name UNIQUE (department_name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. users : every account (requesters and administrators)
--    roles 1--N users, departments 1--N users
-- ---------------------------------------------------------------------
CREATE TABLE users (
    user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id        INT UNSIGNED NOT NULL,
    department_id  INT UNSIGNED NOT NULL,
    campus_id      VARCHAR(20)  NOT NULL,          -- student / staff number
    full_name      VARCHAR(100) NOT NULL,
    email          VARCHAR(150) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,          -- output of PHP password_hash()
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_users PRIMARY KEY (user_id),
    CONSTRAINT uq_users_campus_id UNIQUE (campus_id),
    CONSTRAINT uq_users_email UNIQUE (email),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id)
        REFERENCES roles (role_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_users_department FOREIGN KEY (department_id)
        REFERENCES departments (department_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. buildings
-- ---------------------------------------------------------------------
CREATE TABLE buildings (
    building_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    building_name  VARCHAR(100) NOT NULL,
    location       VARCHAR(150) NOT NULL,
    CONSTRAINT pk_buildings PRIMARY KEY (building_id),
    CONSTRAINT uq_buildings_name UNIQUE (building_name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. rooms : bookable rooms; buildings 1--N rooms
--    is_active = 0 means the room is deactivated (soft delete) and can
--    no longer be booked, but its booking history is kept.
--    inactive_reason says why (e.g. "The AC is broken"). Requesters see it
--    in the room search. The CHECK makes the two columns agree: an inactive
--    room must have a reason, an active room must not.
-- ---------------------------------------------------------------------
CREATE TABLE rooms (
    room_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    building_id  INT UNSIGNED NOT NULL,
    room_code    VARCHAR(20)  NOT NULL,
    room_name    VARCHAR(100) NOT NULL,
    room_type    ENUM('Study Room', 'Classroom') NOT NULL,
    floor        TINYINT      NOT NULL,
    capacity     SMALLINT UNSIGNED NOT NULL,
    is_active    BOOLEAN      NOT NULL DEFAULT 1,
    inactive_reason VARCHAR(200) NULL,
    CONSTRAINT pk_rooms PRIMARY KEY (room_id),
    CONSTRAINT uq_rooms_code UNIQUE (room_code),
    CONSTRAINT chk_rooms_capacity CHECK (capacity > 0),
    CONSTRAINT chk_rooms_inactive_reason CHECK (
           (is_active = 1 AND inactive_reason IS NULL)
        OR (is_active = 0 AND inactive_reason IS NOT NULL)),
    CONSTRAINT fk_rooms_building FOREIGN KEY (building_id)
        REFERENCES buildings (building_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. facilities : equipment types (Projector, Whiteboard, ...)
-- ---------------------------------------------------------------------
CREATE TABLE facilities (
    facility_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    facility_name  VARCHAR(100) NOT NULL,
    CONSTRAINT pk_facilities PRIMARY KEY (facility_id),
    CONSTRAINT uq_facilities_name UNIQUE (facility_name)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. room_facilities : associative (junction) table that resolves the
--    many-to-many relationship rooms N--M facilities.
--    Composite PK (room_id, facility_id) prevents duplicate assignments.
-- ---------------------------------------------------------------------
CREATE TABLE room_facilities (
    room_id      INT UNSIGNED NOT NULL,
    facility_id  INT UNSIGNED NOT NULL,
    quantity     SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    CONSTRAINT pk_room_facilities PRIMARY KEY (room_id, facility_id),
    CONSTRAINT chk_room_facilities_qty CHECK (quantity > 0),
    CONSTRAINT fk_rf_room FOREIGN KEY (room_id)
        REFERENCES rooms (room_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_rf_facility FOREIGN KEY (facility_id)
        REFERENCES facilities (facility_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. bookings : one row per booking
--    users 1--N bookings (requester, user_id)
--    users 1--N bookings (who cancelled it, cancelled_by, optional)
--    rooms 1--N bookings
--
--    A booking is confirmed immediately ('Booked') when the room is free;
--    there is no approval step. Status life cycle:
--      Booked -> Cancelled  (by the requester, or by an administrator)
--      Booked -> Completed  (automatically, once the end time has passed)
--
--    Rules enforced by the database itself:
--      * end_time must be after start_time
--      * attendees must be positive
--      * bookings fall inside opening hours 08:00 - 17:00
--      * a Cancelled booking must record who cancelled it, when and why;
--        any other booking must have all three left empty
--    Rules enforced in the application (they need other rows/tables or
--    the current date, which CHECK constraints cannot use):
--      * no overlapping Booked bookings for the same room
--        (booking transaction with SELECT ... FOR UPDATE)
--      * attendees <= rooms.capacity
--      * booking_date >= today
--      * a requester may cancel only at least 24 hours before the start
-- ---------------------------------------------------------------------
CREATE TABLE bookings (
    booking_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id       INT UNSIGNED NOT NULL,
    room_id       INT UNSIGNED NOT NULL,
    booking_date  DATE         NOT NULL,
    start_time    TIME         NOT NULL,
    end_time      TIME         NOT NULL,
    purpose       VARCHAR(255) NOT NULL,
    attendees     SMALLINT UNSIGNED NOT NULL,
    status        ENUM('Booked', 'Cancelled', 'Completed')
                  NOT NULL DEFAULT 'Booked',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_by  INT UNSIGNED NULL,
    cancelled_at  DATETIME     NULL,
    cancel_reason VARCHAR(255) NULL,
    CONSTRAINT pk_bookings PRIMARY KEY (booking_id),
    CONSTRAINT chk_bookings_time_order CHECK (end_time > start_time),
    CONSTRAINT chk_bookings_attendees  CHECK (attendees > 0),
    CONSTRAINT chk_bookings_hours      CHECK (start_time >= '08:00:00' AND end_time <= '17:00:00'),
    CONSTRAINT chk_bookings_cancel     CHECK (
        (status =  'Cancelled' AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL AND cancel_reason IS NOT NULL)
     OR (status <> 'Cancelled' AND cancelled_by IS NULL     AND cancelled_at IS NULL     AND cancel_reason IS NULL)
    ),
    CONSTRAINT fk_bookings_user FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_bookings_room FOREIGN KEY (room_id)
        REFERENCES rooms (room_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_bookings_cancelled_by FOREIGN KEY (cancelled_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Composite index used by the overlap check, the availability search and
-- the room schedule: WHERE room_id = ? AND booking_date = ? AND status = ?
-- (it also serves as the index required by fk_bookings_room).
CREATE INDEX idx_bookings_room_date_status ON bookings (room_id, booking_date, status);

-- Helps the admin bookings list, the reports and the dashboard counters.
CREATE INDEX idx_bookings_status_date ON bookings (status, booking_date);
