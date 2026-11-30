<?php
/**
 * Business-rule tests for the Campus Room Booking System.
 *
 * Run from a terminal (after importing schema.sql + seed.sql):
 *     /Applications/XAMPP/xamppfiles/bin/php tests/run_tests.php
 *
 * The tests use the same functions as the web pages (includes/booking.php).
 * They create their own bookings 20 days from today (tagged "[TEST]") and
 * delete them at the end, so the demo seed data is left unchanged.
 */

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

require __DIR__ . '/../config/db.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/booking.php';

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? "  \033[32mPASS\033[0m " : "  \033[31mFAIL\033[0m ") . $label . ($detail !== '' ? "\n         -> $detail" : '') . "\n";
}
function section(string $title): void
{
    echo "\n\033[1m$title\033[0m\n";
}
function status_of(PDO $pdo, int $id): string
{
    $s = $pdo->prepare('SELECT status FROM bookings WHERE booking_id = ?');
    $s->execute([$id]);
    return (string) $s->fetchColumn();
}
function booking_row(PDO $pdo, int $id): array
{
    $s = $pdo->prepare('SELECT * FROM bookings WHERE booking_id = ?');
    $s->execute([$id]);
    return $s->fetch();
}
function cleanup(PDO $pdo): void
{
    $pdo->exec("DELETE FROM bookings WHERE purpose LIKE '[TEST]%'");
    $pdo->exec('UPDATE rooms SET is_active = 1, inactive_reason = NULL WHERE room_id = ' . LCS04);   // the room the close-room tests use
}

const ADMIN = 1;
const ANDI  = 2;   // requester
const MARIA = 3;   // another requester
const ENG202 = 4;  // Seminar Room 202, capacity 35
const LCS01  = 6;  // Study Room A, capacity 4
const LCS04  = 9;  // Study Room D, capacity 4 (no upcoming seed bookings: used for the close-room tests)

$day = date('Y-m-d', strtotime('+20 days'));
cleanup($pdo);

echo "Campus Room Booking - business rule tests (test date: $day)\n";

/* ------------------------------------------------------------------ */
section('Rule 1 + 2: a free room is booked immediately, an overlapping one is refused');

$a = create_booking($pdo, ANDI, ENG202, $day, '13:00', '15:00', '[TEST] A 13-15', 20);
check('Book A 13:00-15:00 (slot free) -> Booked immediately, no approval',
    $a['ok'] && status_of($pdo, $a['booking_id']) === 'Booked');

foreach ([
    ['B 14:00-16:00 (overlaps the end of A)',   '14:00', '16:00'],
    ['C 12:00-13:30 (overlaps the start of A)', '12:00', '13:30'],
    ['13:30-14:30 (fully inside A)',            '13:30', '14:30'],
    ['12:00-16:00 (covers A completely)',       '12:00', '16:00'],
    ['13:00-15:00 (exactly the same slot)',     '13:00', '15:00'],
] as [$label, $s, $e]) {
    $r = create_booking($pdo, MARIA, ENG202, $day, $s, $e, "[TEST] $label", 20);
    check("Book $label -> refused, nothing saved", !$r['ok'], $r['error'] ?? '');
}
$n = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE purpose LIKE '[TEST]%' AND room_id = " . ENG202)->fetchColumn();
check('Only booking A exists for ENG-202 on the test day', $n === 1, "$n row(s)");

/* ------------------------------------------------------------------ */
section('Back-to-back bookings (must be allowed)');

$after = create_booking($pdo, MARIA, ENG202, $day, '15:00', '16:00', '[TEST] D 15-16 right after A', 15);
check('Book D 15:00-16:00 directly after A 13:00-15:00 -> Booked (15:00 = 15:00 is NOT an overlap)', $after['ok'], $after['error'] ?? '');
$before = create_booking($pdo, ANDI, ENG202, $day, '12:00', '13:00', '[TEST] E 12-13 right before A', 15);
check('Book E 12:00-13:00 directly before A -> Booked', $before['ok'], $before['error'] ?? '');

/* ------------------------------------------------------------------ */
section('Rule 3: attendees must not exceed room capacity (LC-S01, capacity 4)');

$r = create_booking($pdo, ANDI, LCS01, $day, '09:00', '10:00', '[TEST] 5 people', 5);
check('5 attendees in a 4-person room -> refused', !$r['ok'], $r['error'] ?? '');
$r = create_booking($pdo, ANDI, LCS01, $day, '09:00', '10:00', '[TEST] 4 people', 4);
check('4 attendees in a 4-person room -> Booked', $r['ok'] && status_of($pdo, $r['booking_id']) === 'Booked');
$r = create_booking($pdo, ANDI, LCS01, $day, '10:00', '11:00', '[TEST] 0 people', 0);
check('0 attendees -> refused', !$r['ok'], $r['error'] ?? '');

/* ------------------------------------------------------------------ */
section('Rule 7: only today/future, between 08:00 and 17:00');

$yesterday = date('Y-m-d', strtotime('-1 day'));
foreach ([
    ["date in the past ($yesterday)", $yesterday, '10:00', '11:00'],
    ['start 07:30 (before opening)', $day, '07:30', '09:00'],
    ['end 17:30 (after closing)', $day, '16:00', '17:30'],
    ['end before start (11:00-10:00)', $day, '11:00', '10:00'],
    ['zero length (10:00-10:00)', $day, '10:00', '10:00'],
] as [$label, $d, $s, $e]) {
    $r = create_booking($pdo, ANDI, LCS01, $d, $s, $e, '[TEST] rule 7', 2);
    check("Refuse $label", !$r['ok'], $r['error'] ?? '');
}
$r = create_booking($pdo, ANDI, LCS01, $day, '08:00', '09:00', '[TEST] opening hour', 2);
$r2 = create_booking($pdo, ANDI, LCS01, $day, '16:00', '17:00', '[TEST] closing hour', 2);
check('Accept 08:00-09:00 and 16:00-17:00 (edges of opening hours)', $r['ok'] && $r2['ok']);

/* ------------------------------------------------------------------ */
section('Rule 5: requesters cancel their own booking with a reason, at least 24 hours ahead');

$r = cancel_booking_by_requester($pdo, $after['booking_id'], MARIA, '');
check('Cancel without a reason -> refused', !$r['ok'] && status_of($pdo, $after['booking_id']) === 'Booked', $r['message']);
$r = cancel_booking_by_requester($pdo, $after['booking_id'], ANDI, 'Not my booking');
check("Andi cannot cancel Maria's booking D", !$r['ok'] && status_of($pdo, $after['booking_id']) === 'Booked', $r['message']);
$r = cancel_booking_by_requester($pdo, $after['booking_id'], MARIA, 'Seminar moved online');
$row = booking_row($pdo, $after['booking_id']);
check('Maria cancels D (20 days ahead) with a reason -> Cancelled, who/when/why stored',
    $r['ok'] && $row['status'] === 'Cancelled' && (int) $row['cancelled_by'] === MARIA
    && $row['cancel_reason'] === 'Seminar moved online' && $row['cancelled_at'] !== null);
$r = cancel_booking_by_requester($pdo, $after['booking_id'], MARIA, 'Again please');
check('Cancelling D again -> refused (already cancelled)', !$r['ok'], $r['message']);
$again = create_booking($pdo, ANDI, ENG202, $day, '15:00', '16:00', '[TEST] D2 takes the freed slot', 10);
check('The slot of cancelled D is free again -> booking it succeeds', $again['ok'], $again['error'] ?? '');

// A booking that starts in less than 24 hours (the first whole hour between 1 h and 23 h from now)
$soonDate = $soonTime = null;
for ($t = (int) ceil(time() / 3600) * 3600 + 3600; $t < time() + 23 * 3600; $t += 3600) {
    if (date('H', $t) >= '08' && date('H', $t) <= '15') { $soonDate = date('Y-m-d', $t); $soonTime = date('H:00', $t); break; }
}
$pdo->prepare("INSERT INTO bookings (user_id, room_id, booking_date, start_time, end_time, purpose, attendees, status)
               VALUES (?, ?, ?, ?, ADDTIME(?, '01:00:00'), '[TEST] starts within 24 h', 2, 'Booked')")
    ->execute([ANDI, LCS01, $soonDate, $soonTime, $soonTime]);
$soonId = (int) $pdo->lastInsertId();
$r = cancel_booking_by_requester($pdo, $soonId, ANDI, 'Too late to cancel');
check("Requester cancels a booking starting $soonDate $soonTime (< 24 h away) -> refused",
    !$r['ok'] && status_of($pdo, $soonId) === 'Booked', $r['message']);

/* ------------------------------------------------------------------ */
section('Administrator cancellation: reason required, allowed even within 24 hours');

$r = cancel_booking_by_admin($pdo, $soonId, ADMIN, '');
check('Admin cancel without a reason -> refused', !$r['ok'] && status_of($pdo, $soonId) === 'Booked', $r['message']);
$r = cancel_booking_by_admin($pdo, $soonId, ADMIN, 'Room needed for an urgent faculty meeting');
$row = booking_row($pdo, $soonId);
check('Admin cancels the < 24 h booking with a reason -> Cancelled by the admin',
    $r['ok'] && $row['status'] === 'Cancelled' && (int) $row['cancelled_by'] === ADMIN, $r['message']);

$pdo->prepare("INSERT INTO bookings (user_id, room_id, booking_date, start_time, end_time, purpose, attendees, status)
               VALUES (?, ?, CURDATE() - INTERVAL 1 DAY, '10:00', '11:00', '[TEST] past booked', 2, 'Booked')")
    ->execute([ANDI, LCS01]);
$pastId = (int) $pdo->lastInsertId();
$r = cancel_booking_by_admin($pdo, $pastId, ADMIN, 'Should not work');
check('Admin cannot cancel a booking that already started', !$r['ok'] && status_of($pdo, $pastId) === 'Booked', $r['message']);

/* ------------------------------------------------------------------ */
section('Rule 6: Booked bookings in the past become Completed');

$n = complete_past_bookings($pdo);
check("Yesterday's Booked booking -> Completed ($n row(s) updated)", status_of($pdo, $pastId) === 'Completed');
check('Future booking A stays Booked', status_of($pdo, $a['booking_id']) === 'Booked');

/* ------------------------------------------------------------------ */
section('Seed demo data: ENG-102 two days from today (#18 13:00-15:00)');

$seedDay = date('Y-m-d', strtotime('+2 days'));
$r = create_booking($pdo, MARIA, 2, $seedDay, '14:00', '16:00', '[TEST] overlaps seed #18', 20);
check('Booking ENG-102 14:00-16:00 is refused (overlaps #18)', !$r['ok'], $r['error'] ?? '');
check('Seed #18, #19, #20 are back-to-back and all Booked',
    status_of($pdo, 18) === 'Booked' && status_of($pdo, 19) === 'Booked' && status_of($pdo, 20) === 'Booked');

/* ------------------------------------------------------------------ */
section('Database CHECK constraints (direct INSERT, bypassing PHP)');

foreach ([
    ['end_time > start_time', "INSERT INTO bookings (user_id, room_id, booking_date, start_time, end_time, purpose, attendees) VALUES (2, 6, '$day', '11:00', '10:00', '[TEST] bad', 2)"],
    ['attendees > 0',         "INSERT INTO bookings (user_id, room_id, booking_date, start_time, end_time, purpose, attendees) VALUES (2, 6, '$day', '10:00', '11:00', '[TEST] bad', 0)"],
    ['hours 08:00-17:00',     "INSERT INTO bookings (user_id, room_id, booking_date, start_time, end_time, purpose, attendees) VALUES (2, 6, '$day', '05:00', '06:00', '[TEST] bad', 2)"],
    ['cancelled needs who/when/why', "INSERT INTO bookings (user_id, room_id, booking_date, start_time, end_time, purpose, attendees, status) VALUES (2, 6, '$day', '10:00', '11:00', '[TEST] bad', 2, 'Cancelled')"],
    ['only cancelled rows have a reason', "INSERT INTO bookings (user_id, room_id, booking_date, start_time, end_time, purpose, attendees, status, cancel_reason) VALUES (2, 6, '$day', '10:00', '11:00', '[TEST] bad', 2, 'Booked', 'x')"],
    ['capacity > 0',          "UPDATE rooms SET capacity = 0 WHERE room_id = 6"],
    ['quantity > 0',          "UPDATE room_facilities SET quantity = 0 WHERE room_id = 6 AND facility_id = 2"],
    ['inactive room needs a reason', "UPDATE rooms SET is_active = 0 WHERE room_id = 6"],
    ['active room has no reason',    "UPDATE rooms SET inactive_reason = 'Broken AC' WHERE room_id = 6"],
] as [$label, $sql]) {
    try {
        $pdo->exec($sql);
        check("CHECK ($label) rejects bad row", false, 'statement succeeded');
    } catch (PDOException $e) {
        check("CHECK ($label) rejects bad row", true, $e->errorInfo[2] ?? $e->getMessage());
    }
}
try {
    $pdo->exec('DELETE FROM buildings WHERE building_id = 1');
    check('ON DELETE RESTRICT: building with rooms cannot be deleted', false);
} catch (PDOException $e) {
    check('ON DELETE RESTRICT: building with rooms cannot be deleted', $e->errorInfo[1] == 1451, 'MySQL error ' . $e->errorInfo[1]);
}

/* ------------------------------------------------------------------ */
section('Concurrency: SELECT ... FOR UPDATE makes two bookings of the same room run one at a time');

// Session 1 holds the lock on room ENG-202 (as if another user were in the middle of booking it).
$pdo->beginTransaction();
$pdo->prepare('SELECT room_id FROM rooms WHERE room_id = ? FOR UPDATE')->execute([ENG202]);

// Session 2 (a second connection) tries to book the same room.
$pdo2 = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$pdo2->exec("SET time_zone = '" . date('P') . "'");
$pdo2->exec('SET SESSION innodb_lock_wait_timeout = 2');
$t = microtime(true);
try {
    create_booking($pdo2, MARIA, ENG202, $day, '16:00', '17:00', '[TEST] F concurrent', 5);
    check('Second session must wait for the room lock', false, 'booking did not wait');
} catch (PDOException $e) {
    $n = (int) $pdo2->query("SELECT COUNT(*) FROM bookings WHERE purpose = '[TEST] F concurrent'")->fetchColumn();
    check(sprintf('Second session waited %.1fs for the room lock, then timed out (error %s), nothing saved', microtime(true) - $t, $e->errorInfo[1]),
        $e->errorInfo[1] == 1205 && $n === 0);
}
$pdo->rollBack();   // session 1 releases the lock
$r = create_booking($pdo2, MARIA, ENG202, $day, '16:00', '17:00', '[TEST] F concurrent', 5);
check('After the lock is released the booking succeeds', $r['ok'], $r['error'] ?? '');

/* ------------------------------------------------------------------ */
section('Closing a room: reason required, upcoming bookings cancelled, reason shown to requesters');

$b1 = create_booking($pdo, ANDI,  LCS04, $day, '10:00', '11:00', '[TEST] G1 in LC-S04', 3);
$b2 = create_booking($pdo, MARIA, LCS04, $day, '11:00', '12:00', '[TEST] G2 in LC-S04', 3);
check('Two upcoming bookings in LC-S04', $b1['ok'] && $b2['ok']);

$r = deactivate_room($pdo, LCS04, ADMIN, '');
$room = $pdo->query('SELECT is_active, inactive_reason FROM rooms WHERE room_id = ' . LCS04)->fetch();
check('Deactivate without a reason -> refused, room stays active', !$r['ok'] && (int) $room['is_active'] === 1, $r['message']);

$r = deactivate_room($pdo, LCS04, ADMIN, 'The AC is broken and is being repaired.');
$room = $pdo->query('SELECT is_active, inactive_reason FROM rooms WHERE room_id = ' . LCS04)->fetch();
check('Deactivate with a reason -> room closed, reason stored',
    $r['ok'] && (int) $room['is_active'] === 0 && $room['inactive_reason'] === 'The AC is broken and is being repaired.', $r['message']);
$g1 = booking_row($pdo, $b1['booking_id']);
$g2 = booking_row($pdo, $b2['booking_id']);
check('Both upcoming bookings cancelled in the same transaction, by the admin, with the room reason',
    $r['cancelled'] === 2 && $g1['status'] === 'Cancelled' && $g2['status'] === 'Cancelled'
    && (int) $g1['cancelled_by'] === ADMIN && $g1['cancel_reason'] === 'Room closed: The AC is broken and is being repaired.',
    'cancelled ' . $r['cancelled'] . ', reason: ' . $g1['cancel_reason']);

$free   = array_column(find_available_rooms($pdo, $day, '13:00', '14:00', 2), 'room_id');
$closed = array_column(find_closed_rooms($pdo, 2), 'inactive_reason', 'room_id');
check('Room search: LC-S04 not bookable, listed as closed with its reason',
    !in_array(LCS04, array_map('intval', $free), true) && ($closed[LCS04] ?? '') === 'The AC is broken and is being repaired.');

$r = create_booking($pdo, ANDI, LCS04, $day, '13:00', '14:00', '[TEST] H closed room', 2);
check('Booking the closed room directly -> refused with the reason', !$r['ok'] && str_contains($r['error'] ?? '', 'The AC is broken'), $r['error'] ?? '');

$r = deactivate_room($pdo, LCS04, ADMIN, 'Second time');
check('Deactivating an already closed room -> refused', !$r['ok'], $r['message']);

$r = activate_room($pdo, LCS04);
$room = $pdo->query('SELECT is_active, inactive_reason FROM rooms WHERE room_id = ' . LCS04)->fetch();
check('Activate -> room open again, reason cleared, cancelled bookings stay cancelled',
    $r['ok'] && (int) $room['is_active'] === 1 && $room['inactive_reason'] === null
    && status_of($pdo, $b1['booking_id']) === 'Cancelled', $r['message']);
$r = create_booking($pdo, ANDI, LCS04, $day, '13:00', '14:00', '[TEST] H reopened room', 2);
check('After reopening, the room can be booked again', $r['ok'], $r['error'] ?? '');

/* ------------------------------------------------------------------ */
cleanup($pdo);
$left = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE purpose LIKE '[TEST]%'")->fetchColumn();
echo "\nCleanup: test bookings removed (" . ($left === 0 ? 'ok' : "$left left") . ").\n";
echo "\n\033[1mResult: $pass passed, $fail failed\033[0m\n";
exit($fail === 0 ? 0 : 1);
