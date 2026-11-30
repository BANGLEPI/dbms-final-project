<?php
/**
 * Booking business rules (used by the requester and admin pages and by
 * tests/run_tests.php). The SQL here is the same SQL listed and explained
 * in database/queries.sql.
 *
 * A booking is confirmed immediately: if the room is free it is saved with
 * status 'Booked'. There is no approval step.
 */

/** Requesters must cancel at least this many hours before the start time. */
const CANCEL_NOTICE_HOURS = 24;

/**
 * Availability search: active rooms big enough for the group that have NO
 * Booked booking overlapping [start, end) on that date.
 * Overlap test: existing.start_time < new.end_time AND existing.end_time > new.start_time
 */
function find_available_rooms(PDO $pdo, string $date, string $start, string $end, int $attendees, string $type = ''): array
{
    $sql = "SELECT r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity,
                   b.building_name,
                   GROUP_CONCAT(
                       CASE WHEN rf.quantity > 1 THEN CONCAT(f.facility_name, ' ×', rf.quantity)
                            ELSE f.facility_name END
                       ORDER BY f.facility_name SEPARATOR '|') AS facilities
              FROM rooms r
              JOIN buildings b             ON b.building_id = r.building_id
              LEFT JOIN room_facilities rf ON rf.room_id = r.room_id
              LEFT JOIN facilities f       ON f.facility_id = rf.facility_id
             WHERE r.is_active = 1
               AND r.capacity >= :attendees
               AND (:type1 = '' OR r.room_type = :type2)
               AND NOT EXISTS (
                     SELECT 1
                       FROM bookings bk
                      WHERE bk.room_id      = r.room_id
                        AND bk.booking_date = :booking_date
                        AND bk.status       = 'Booked'
                        AND bk.start_time   < :new_end
                        AND bk.end_time     > :new_start
                   )
             GROUP BY r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity, b.building_name
             ORDER BY r.capacity, r.room_code";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'attendees'    => $attendees,
        'type1'        => $type,
        'type2'        => $type,
        'booking_date' => $date,
        'new_end'      => $end,
        'new_start'    => $start,
    ]);
    return $stmt->fetchAll();
}

/**
 * The first BOOKED booking of a room that overlaps the given slot, or null.
 * Back-to-back slots (10:00-11:00 and 11:00-12:00) do NOT overlap because
 * the comparisons are strict (< and >). Cancelled bookings never block a slot.
 */
function find_booked_overlap(PDO $pdo, int $roomId, string $date, string $start, string $end, bool $lock = false): ?array
{
    $sql = "SELECT booking_id, user_id, start_time, end_time
              FROM bookings
             WHERE room_id      = ?
               AND booking_date = ?
               AND status       = 'Booked'
               AND start_time   < ?
               AND end_time     > ?
             ORDER BY start_time
             LIMIT 1" . ($lock ? ' FOR UPDATE' : '');
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$roomId, $date, $end, $start]);
    return $stmt->fetch() ?: null;
}

/**
 * Book a room. If the slot is free the booking is saved as 'Booked' at once.
 *
 * Rule 2: the check and the INSERT run in ONE transaction:
 *  START TRANSACTION
 *  1. SELECT the room row ... FOR UPDATE   -> bookings for the same room run one at a time
 *  2. capacity check against the locked room row
 *  3. overlap check against Booked bookings (locking read = latest committed data)
 *  4. INSERT ... status = 'Booked'
 *  COMMIT   (any failed step -> ROLLBACK)
 * Two people who click "Book" for the same free slot at the same moment can
 * therefore never both succeed: the second one waits at step 1, then finds
 * the first booking at step 3.
 *
 * Returns ['ok' => true, 'booking_id' => int] or ['ok' => false, 'error' => string].
 */
function create_booking(PDO $pdo, int $userId, int $roomId, string $date, string $start, string $end, string $purpose, int $attendees): array
{
    // Rule 7: date/time window
    if ($err = validate_slot($date, $start, $end)) {
        return ['ok' => false, 'error' => $err];
    }
    $purpose = trim($purpose);
    if ($purpose === '' || mb_strlen($purpose) > 255) {
        return ['ok' => false, 'error' => 'Please describe the purpose of the booking (max 255 characters).'];
    }
    if ($attendees < 1) {
        return ['ok' => false, 'error' => 'Number of attendees must be at least 1.'];
    }

    $pdo->beginTransaction();                                   // START TRANSACTION
    try {
        // 1. Lock the room row. Another booking for the same room now waits
        //    here until we COMMIT or ROLLBACK.
        $stmt = $pdo->prepare('SELECT room_id, room_code, capacity, is_active, inactive_reason FROM rooms WHERE room_id = ? FOR UPDATE');
        $stmt->execute([$roomId]);
        $room = $stmt->fetch();
        if (!$room) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That room does not exist.'];
        }
        if (!$room['is_active']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => "{$room['room_code']} is closed and can't be booked right now: {$room['inactive_reason']}"];
        }

        // 2. Rule 3: attendees must not exceed room capacity
        if ($attendees > (int) $room['capacity']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => sprintf(
                '%d attendees exceed the capacity of %s (max %d people).',
                $attendees, $room['room_code'], $room['capacity']
            )];
        }

        // 3. Rule 1: the slot must not overlap another Booked booking
        if ($clash = find_booked_overlap($pdo, $roomId, $date, $start, $end, true)) {
            $pdo->rollBack();                                   // ROLLBACK
            return ['ok' => false, 'error' => sprintf(
                '%s is already booked for %s on that day. Please choose another time or room.',
                $room['room_code'], fmt_slot($clash)
            )];
        }

        // 4. The room is free: book it immediately
        $stmt = $pdo->prepare(
            "INSERT INTO bookings (user_id, room_id, booking_date, start_time, end_time, purpose, attendees, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'Booked')"
        );
        $stmt->execute([$userId, $roomId, $date, $start, $end, $purpose, $attendees]);
        $bookingId = (int) $pdo->lastInsertId();

        $pdo->commit();                                         // COMMIT
        return ['ok' => true, 'booking_id' => $bookingId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Trim and check a cancellation reason. Returns [reason, error]. */
function clean_cancel_reason(string $reason): array
{
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) {
        return [null, 'Please give a reason for the cancellation (at least 5 characters).'];
    }
    if (mb_strlen($reason) > 255) {
        return [null, 'The reason can be at most 255 characters.'];
    }
    return [$reason, null];
}

/**
 * Rule 5: a requester cancels their OWN Booked booking, with a reason, at
 * least 24 hours before it starts. All conditions are in one UPDATE ... WHERE,
 * so a booking can never be cancelled late, twice, or by someone else.
 */
function cancel_booking_by_requester(PDO $pdo, int $bookingId, int $userId, string $reason): array
{
    [$reason, $err] = clean_cancel_reason($reason);
    if ($err) {
        return ['ok' => false, 'message' => $err];
    }

    $stmt = $pdo->prepare(
        "UPDATE bookings
            SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ?
          WHERE booking_id = ?
            AND user_id    = ?
            AND status     = 'Booked'
            AND TIMESTAMP(booking_date, start_time) >= NOW() + INTERVAL " . CANCEL_NOTICE_HOURS . " HOUR"
    );
    $stmt->execute([$userId, $reason, $bookingId, $userId]);
    if ($stmt->rowCount() === 1) {
        return ['ok' => true, 'message' => "Booking #$bookingId has been cancelled."];
    }

    // Nothing was updated: explain why
    $stmt = $pdo->prepare('SELECT user_id, status FROM bookings WHERE booking_id = ?');
    $stmt->execute([$bookingId]);
    $b = $stmt->fetch();
    if (!$b || (int) $b['user_id'] !== $userId) {
        $why = 'it is not your booking';
    } elseif ($b['status'] !== 'Booked') {
        $why = 'it is already ' . strtolower($b['status']);
    } else {
        $why = 'it starts in less than ' . CANCEL_NOTICE_HOURS . ' hours. Please contact the administrator';
    }
    return ['ok' => false, 'message' => "Booking #$bookingId cannot be cancelled: $why."];
}

/**
 * An administrator cancels any Booked booking, with a reason the requester
 * will see. Allowed at any time before the booking starts (no 24-hour limit).
 */
function cancel_booking_by_admin(PDO $pdo, int $bookingId, int $adminId, string $reason): array
{
    [$reason, $err] = clean_cancel_reason($reason);
    if ($err) {
        return ['ok' => false, 'message' => $err];
    }

    $stmt = $pdo->prepare(
        "UPDATE bookings
            SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ?
          WHERE booking_id = ?
            AND status     = 'Booked'
            AND TIMESTAMP(booking_date, start_time) > NOW()"
    );
    $stmt->execute([$adminId, $reason, $bookingId]);
    return $stmt->rowCount() === 1
        ? ['ok' => true,  'message' => "Booking #$bookingId has been cancelled. The requester will see your reason."]
        : ['ok' => false, 'message' => "Booking #$bookingId cannot be cancelled (it is no longer Booked or it has already started)."];
}

/**
 * Inactive rooms that would otherwise fit the search (big enough, right type).
 * The room search lists them as "Closed" with the reason, without a Book button.
 */
function find_closed_rooms(PDO $pdo, int $attendees, string $type = ''): array
{
    $stmt = $pdo->prepare(
        "SELECT r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity, r.inactive_reason,
                b.building_name
           FROM rooms r
           JOIN buildings b ON b.building_id = r.building_id
          WHERE r.is_active = 0
            AND r.capacity >= ?
            AND (? = '' OR r.room_type = ?)
          ORDER BY r.capacity, r.room_code"
    );
    $stmt->execute([$attendees, $type, $type]);
    return $stmt->fetchAll();
}

/**
 * Close a room (e.g. "The AC is broken"). In ONE transaction:
 *   1. lock the room row (the same lock a new booking takes, so no booking
 *      can slip in while the room is being closed),
 *   2. set is_active = 0 and store the reason,
 *   3. cancel every Booked booking of this room that has not started yet,
 *      as the administrator, with "Room closed: <reason>" as the reason.
 * Returns ['ok', 'message', 'cancelled' => number of bookings cancelled].
 */
function deactivate_room(PDO $pdo, int $roomId, int $adminId, string $reason): array
{
    $reason = trim(preg_replace('/\s+/', ' ', $reason));
    if (mb_strlen($reason) < 5) {
        return ['ok' => false, 'message' => 'Please give a reason for closing the room (at least 5 characters).', 'cancelled' => 0];
    }
    if (mb_strlen($reason) > 200) {
        return ['ok' => false, 'message' => 'The reason can be at most 200 characters.', 'cancelled' => 0];
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT room_code, is_active FROM rooms WHERE room_id = ? FOR UPDATE');
        $stmt->execute([$roomId]);
        $room = $stmt->fetch();
        if (!$room || !$room['is_active']) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'That room does not exist or is already inactive.', 'cancelled' => 0];
        }

        $pdo->prepare('UPDATE rooms SET is_active = 0, inactive_reason = ? WHERE room_id = ?')
            ->execute([$reason, $roomId]);

        $stmt = $pdo->prepare(
            "UPDATE bookings
                SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ?
              WHERE room_id = ?
                AND status  = 'Booked'
                AND TIMESTAMP(booking_date, start_time) > NOW()"
        );
        $stmt->execute([$adminId, 'Room closed: ' . $reason, $roomId]);
        $cancelled = $stmt->rowCount();

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $msg = "{$room['room_code']} is now closed and can't be booked. ";
    $msg .= $cancelled === 0
        ? 'It had no upcoming bookings.'
        : ($cancelled === 1 ? '1 upcoming booking was' : "$cancelled upcoming bookings were")
          . ' cancelled; the requesters will see your reason.';
    return ['ok' => true, 'message' => $msg, 'cancelled' => $cancelled];
}

/** Reopen a closed room. Bookings cancelled when it was closed stay cancelled. */
function activate_room(PDO $pdo, int $roomId): array
{
    $stmt = $pdo->prepare('UPDATE rooms SET is_active = 1, inactive_reason = NULL WHERE room_id = ? AND is_active = 0');
    $stmt->execute([$roomId]);
    $stmt2 = $pdo->prepare('SELECT room_code FROM rooms WHERE room_id = ?');
    $stmt2->execute([$roomId]);
    $code = $stmt2->fetchColumn() ?: 'The room';
    return $stmt->rowCount() === 1
        ? ['ok' => true,  'message' => "$code is open again and can be booked."]
        : ['ok' => false, 'message' => "$code is already active."];
}

/** Start of a booking as a Unix timestamp. */
function booking_start_ts(array $b): int
{
    return strtotime($b['booking_date'] . ' ' . $b['start_time']);
}

/** Can the owner still cancel this booking? (Booked and >= 24 hours before the start) */
function requester_can_cancel(array $b): bool
{
    return $b['status'] === 'Booked' && booking_start_ts($b) >= time() + CANCEL_NOTICE_HOURS * 3600;
}

/** Booked, not started yet, but already inside the 24-hour window. */
function inside_cancel_window(array $b): bool
{
    return $b['status'] === 'Booked' && booking_start_ts($b) > time() && !requester_can_cancel($b);
}

/** Can an administrator still cancel this booking? (Booked and not started yet) */
function admin_can_cancel(array $b): bool
{
    return $b['status'] === 'Booked' && booking_start_ts($b) > time();
}

/** Last moment the requester may cancel, e.g. 'Wed 26 Nov, 13:00'. */
function cancel_deadline(array $b): string
{
    return date('D j M, H:i', booking_start_ts($b) - CANCEL_NOTICE_HOURS * 3600);
}
