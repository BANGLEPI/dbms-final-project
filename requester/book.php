<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Requester');

$src       = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$roomId    = (int) ($src['room_id'] ?? 0);
$date      = (string) ($src['date'] ?? '');
$start     = (string) ($src['start'] ?? '');
$end       = (string) ($src['end'] ?? '');
$attendees = (int) ($src['attendees'] ?? 1);
$purpose   = trim((string) ($_POST['purpose'] ?? ''));
$error     = null;

// Room details (with building and facilities) for the summary panel
$stmt = $pdo->prepare(
    "SELECT r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity, r.is_active, r.inactive_reason, b.building_name, b.location,
            GROUP_CONCAT(f.facility_name ORDER BY f.facility_name SEPARATOR '|') AS facilities
       FROM rooms r
       JOIN buildings b             ON b.building_id = r.building_id
       LEFT JOIN room_facilities rf ON rf.room_id = r.room_id
       LEFT JOIN facilities f       ON f.facility_id = rf.facility_id
      WHERE r.room_id = ?
      GROUP BY r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity, r.is_active, r.inactive_reason, b.building_name, b.location"
);
$stmt->execute([$roomId]);
$room = $stmt->fetch();

if ($room && !$room['is_active']) {
    flash('danger', "{$room['room_code']} is closed and can't be booked right now: {$room['inactive_reason']}");
    redirect('requester/find_room.php');
}
if (!$room) {
    flash('danger', 'Please choose an available room first.');
    redirect('requester/find_room.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $result = create_booking($pdo, (int) $user['user_id'], $roomId, $date, $start, $end, $purpose, $attendees);
    if ($result['ok']) {
        flash('success', sprintf(
            'Booked! %s is yours on %s, %s–%s (booking #%d). You can cancel it up to %d hours before it starts.',
            $room['room_code'], fmt_date($date), $start, $end, $result['booking_id'], CANCEL_NOTICE_HOURS
        ));
        redirect('requester/my_bookings.php');
    }
    $error = $result['error'];
} else {
    $error = validate_slot($date, $start, $end);
}

$pageTitle = 'Book ' . $room['room_code'];
$active    = 'find';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Book a Room</h1>
        <p>If the room is still free, it is <strong>booked immediately</strong>. No approval is needed.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= h(url('requester/find_room.php') . '?' . http_build_query(['search' => 1, 'date' => $date, 'start' => $start, 'end' => $end, 'attendees' => $attendees])) ?>">
        <i class="bi bi-arrow-left"></i> Back to results</a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill me-1"></i><?= h($error) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-door-open me-1"></i> Room</div>
            <div class="card-body">
                <h2 class="h4 mb-0"><?= h($room['room_code']) ?></h2>
                <div class="text-muted mb-3"><?= h($room['room_name']) ?> · <?= h($room['room_type']) ?></div>
                <dl class="row mb-0 small">
                    <dt class="col-4">Building</dt><dd class="col-8"><?= h($room['building_name']) ?><div class="muted-small"><?= h($room['location']) ?></div></dd>
                    <dt class="col-4">Floor</dt><dd class="col-8"><?= (int) $room['floor'] ?></dd>
                    <dt class="col-4">Capacity</dt><dd class="col-8"><?= (int) $room['capacity'] ?> people</dd>
                    <dt class="col-4">Facilities</dt>
                    <dd class="col-8"><?php foreach (array_filter(explode('|', (string) $room['facilities'])) as $f): ?><span class="facility-chip"><?= h($f) ?></span><?php endforeach; ?></dd>
                    <dt class="col-4">Date</dt><dd class="col-8"><?= h($date ? fmt_date($date) : '-') ?></dd>
                    <dt class="col-4">Time</dt><dd class="col-8"><?= h($start) ?>–<?= h($end) ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-pencil-square me-1"></i> Booking details</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="room_id" value="<?= (int) $roomId ?>">
                    <input type="hidden" name="date" value="<?= h($date) ?>">
                    <input type="hidden" name="start" value="<?= h($start) ?>">
                    <input type="hidden" name="end" value="<?= h($end) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="purpose">Purpose</label>
                        <textarea class="form-control" id="purpose" name="purpose" rows="3" maxlength="255" required
                                  placeholder="e.g. Database Systems group project meeting"><?= h($purpose) ?></textarea>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="attendees">Number of attendees</label>
                        <input class="form-control" type="number" id="attendees" name="attendees" min="1" value="<?= (int) $attendees ?>" required style="max-width:160px">
                        <div class="form-text">Maximum <?= (int) $room['capacity'] ?> for this room.</div>
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle me-1"></i> Book this room</button>
                    <div class="form-text mt-2"><i class="bi bi-info-circle"></i> You can cancel a booking, with a reason, up to <?= CANCEL_NOTICE_HOURS ?> hours before it starts.</div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
