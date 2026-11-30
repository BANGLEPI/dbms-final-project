# Campus Room Booking System

DBMS final project: a small PHP 8 + MySQL web app where students and staff book
study rooms and classrooms **instantly**, with no approval step and **no double bookings**.
Administrators manage rooms and can cancel any booking.

* Stack: plain PHP 8 (PDO), MySQL 8 / MariaDB 10.4+ (InnoDB, utf8mb4), Bootstrap 5 (CDN), Chart.js (CDN)
* Runs on XAMPP. No framework and no Composer.

> XAMPP for macOS ships **MariaDB 10.4**, not MySQL 8. All SQL in this project
> (CHECK constraints, `SELECT ... FOR UPDATE`, ENUMs) works on both.

---

## 1. Install and run on XAMPP

1. Start **Apache** and **MySQL** in the XAMPP control panel (`manager-osx` on macOS).
2. Put the `roombooking` folder inside `htdocs`. In this copy it is at
   `/Applications/XAMPP/xamppfiles/htdocs/FINAL DBMS/roombooking`.
3. Open **phpMyAdmin** at <http://localhost/phpmyadmin>.
4. Import the schema:
   * Click the **Import** tab at the top. Do not select a database first.
   * Under *File to import*, click **Choose File** and pick `roombooking/database/schema.sql`.
   * Leave the other options at their defaults (format **SQL**, character set **utf-8**) and click **Import** (or **Go**).
   * This creates the database `campus_room_booking` with its 8 tables.
     It runs `DROP DATABASE IF EXISTS` first, so you can re-import it at any time to reset everything.
5. Import the sample data:
   * Click **campus_room_booking** in the left sidebar, open the **Import** tab again,
     choose `roombooking/database/seed.sql` and click **Import**.
6. Open the app:
   **<http://localhost/FINAL%20DBMS/roombooking/>**
   (the general pattern is `http://localhost/<folder inside htdocs>/roombooking/`).

The database settings are in `config/db.php`. The defaults are host `127.0.0.1`, port `3306`,
user `root` and an empty password, which are XAMPP's defaults. The time zone is set to `Asia/Jakarta`.
Change `APP_TIMEZONE` if your campus is somewhere else.

### Demo accounts

Administrators and requesters sign in on **separate login pages**. Each page only accepts
accounts of its own role; any other account gets the same "Incorrect email or password" message.
The two areas use separate session cookies (`RB_ADMIN` for `admin/`, `RB_USER` for everything else),
so you can be logged in as the administrator and as a requester at the same time in two tabs of the
same browser, which is handy for watching a booking or a cancellation appear on both sides. Logging out of one area
does not log you out of the other.

| Role | Login page | Email | Password |
|---|---|---|---|
| Administrator | <http://localhost/FINAL%20DBMS/roombooking/admin/login.php> | `admin@campus.test` | `admin123` |
| Requester | <http://localhost/FINAL%20DBMS/roombooking/login.php> | `andi.pratama@campus.test` | `password123` |
| Requester | same as above | any other `@campus.test` user in `seed.sql`, e.g. `james.okafor@campus.test` | `password123` |

The seed dates are relative to the day you import them (`CURDATE() ± n`), so the demo
always shows the past two weeks and the next two weeks.

### Demo script

1. **Instant booking.** Log in as Andi (`login.php`), open **Find a Room**, search any free slot and
   click **Book**. The booking is saved as *Booked* straight away.
2. **No double booking (rules 1 + 2).** ENG-102, two days from today, has three back-to-back
   bookings: #20 12:00–13:00, #18 13:00–15:00 and #19 15:00–16:00. Search ENG-102 for 14:00–16:00
   that day and it is not listed. Booking it directly is refused with *"ENG-102 is already booked
   for 13:00–15:00 on that day…"*. Back-to-back slots, such as 16:00–17:00, are allowed.
3. **Requester cancel (rule 5).** In **My Bookings**, Andi's #18 (more than 24 hours away) has a
   **Cancel** button. It opens a dialog where a reason is required. Andi's #34 (tomorrow 08:00) is
   less than 24 hours away during the day, so it shows *"can't cancel"* instead.
4. **Admin cancel.** Log in as the admin (`admin/login.php`, can be another tab at the same time)
   and open **Bookings**. Every upcoming booking has **Cancel**, even inside 24 hours (marked
   *< 24 h*); a reason is required, and the requester sees it in My Bookings.
5. **Auto-complete (rule 6).** Bookings #13 and #14 are seeded as *Booked* but lie in the past. The
   first time you open a dashboard they switch to *Completed* and an info banner says so.

Re-import `schema.sql` and `seed.sql` to reset the demo.

---

## 2. Folder structure

```
roombooking/
├── config/db.php              PDO connection (ERRMODE_EXCEPTION, utf8mb4, real prepared statements)
├── includes/
│   ├── auth.php               session start, current_user(), require_login(), require_role()
│   ├── booking.php            business rules: availability, instant booking (transaction), cancel
│   ├── functions.php          h() escaping, CSRF token, flash messages, status badges, slot validation
│   ├── header.php / footer.php  layout and role-based navbar
├── database/
│   ├── schema.sql             CREATE DATABASE + 8 tables, keys, CHECKs, indexes
│   ├── seed.sql               realistic sample data (11 users, 10 rooms, 34 bookings)
│   └── queries.sql            key SQL with comments for the report
├── docs/                      ER diagrams + status diagram (Mermaid, HTML, PNG)
├── tests/run_tests.php        command-line tests for the business rules
├── login.php  register.php  logout.php  index.php   (login.php = user login)
├── requester/                 dashboard, find_room, book, my_bookings
├── admin/                     login (administrator login), dashboard, bookings, schedule, rooms, room_form, buildings,
│                              facilities, users, reports
└── assets/                    style.css, reports.js (Chart.js)
```

---

## 3. Database design (3NF)

| Table | Purpose | Keys |
|---|---|---|
| `roles` | Requester / Administrator | PK `role_id`, UK `role_name` |
| `departments` | academic departments | PK `department_id`, UK `department_name` |
| `users` | all accounts | PK `user_id`, FK `role_id`, FK `department_id`, UK `campus_id`, UK `email` |
| `buildings` | campus buildings | PK `building_id`, UK `building_name` |
| `rooms` | bookable rooms | PK `room_id`, FK `building_id`, UK `room_code`, CHECK `capacity > 0`, CHECK `chk_rooms_inactive_reason` |
| `facilities` | equipment types | PK `facility_id`, UK `facility_name` |
| `room_facilities` | rooms N:M facilities | PK `(room_id, facility_id)`, both FK, CHECK `quantity > 0` |
| `bookings` | bookings (Booked / Cancelled / Completed) | PK `booking_id`, FK `user_id`, FK `room_id`, FK `cancelled_by` (NULL), CHECKs |

* Every foreign key uses `ON DELETE RESTRICT`. For example, a building that still has rooms cannot be deleted.
* `bookings` has a composite index `(room_id, booking_date, status)`, which is the exact filter of the overlap check.
* Rooms are never deleted. They are **deactivated** (`is_active = 0`) with a reason (`inactive_reason`, e.g. "The AC is broken")
  so their booking history stays intact. The CHECK `chk_rooms_inactive_reason` requires a reason exactly when a room is inactive.

Diagrams are in `docs/`. Open **`docs/diagrams.html`** in the browser for report screenshots
(<http://localhost/FINAL%20DBMS/roombooking/docs/diagrams.html>). High-resolution PNGs are in
`docs/images/`.

---

## 4. Business rules and where they are enforced

| # | Rule | Where |
|---|---|---|
| 1 | No two **Booked** bookings of a room may overlap (`s1 < e2 AND e1 > s2`); back-to-back is allowed; a cancelled booking frees its slot | `find_booked_overlap()` in `includes/booking.php`, queries Q1/Q3 |
| 2 | A free room is booked **instantly** (no approval). The check and the INSERT run in one transaction: lock the room row `FOR UPDATE`, check capacity and overlap, then INSERT + COMMIT, or ROLLBACK with an error | `create_booking()`, query Q2 |
| 3 | Attendees ≤ room capacity | `create_booking()` (PHP); `attendees > 0` is a CHECK |
| 4 | Administrators can cancel any booking before it starts, with a reason the requester sees | `cancel_booking_by_admin()`, query Q6 |
| 5 | Requesters cancel their own booking **with a reason**, and only **at least 24 hours before** it starts | `cancel_booking_by_requester()`, a single guarded UPDATE (Q5) |
| 6 | Past Booked bookings become Completed | `complete_past_bookings()` on dashboard load (Q7) |
| 7 | Today or later, 08:00–17:00 | `validate_slot()` in PHP, plus a CHECK on the hours |
| 8 | An administrator can close a room only **with a reason**. In one transaction the room is locked, set inactive, and all its upcoming Booked bookings are cancelled ("Room closed: <reason>"). Requesters see closed rooms in the search, greyed out with the reason. Reopening clears the reason; cancelled bookings stay cancelled | `deactivate_room()` / `activate_room()` in `includes/booking.php` |

A cancelled booking stores who cancelled it, when and why (`cancelled_by`, `cancelled_at`,
`cancel_reason`). The CHECK `chk_bookings_cancel` makes these three columns required for
Cancelled rows and empty for all others.

Security: `password_hash`/`password_verify`, a session ID regenerated on login, a role check on
every page (the role is re-read from the database on every request), PDO prepared statements
everywhere, `htmlspecialchars` on all output, and a CSRF token on every POST form.

---

## 5. Tests

```bash
/Applications/XAMPP/xamppfiles/bin/php tests/run_tests.php
```

The tests run 52 checks: instant booking, the overlap and back-to-back rules, the capacity rule, the date and
opening-hours rules, requester cancellation (reason and 24-hour limit), admin cancellation, auto-complete,
the seeded ENG-102 overlap, the CHECK constraints and `ON DELETE RESTRICT`, and closing a room
(reason required, upcoming bookings cancelled, closed room shown with its reason and refused, reopening).
A two-connection test also shows that `SELECT … FOR UPDATE` makes a second booking of the same room
wait. Test bookings are created 20 days ahead and deleted afterwards. The rule 6 test does mark
seed bookings #13/#14 as Completed, so re-import `seed.sql` before taking screenshots.

---

## 6. Rebuilding the diagrams

The Mermaid sources are in `docs/src/*.mmd`. After editing them, run:

```bash
python3 docs/src/build_docs.py
cd docs && for d in erd conceptual_erd booking_status_flow; do npx -y @mermaid-js/mermaid-cli@11.17.1 -i src/$d.mmd -o images/$d.png -c src/mermaid-config.json -b white -s 3; done
```
