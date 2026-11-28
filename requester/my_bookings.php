<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Requester');

const STATUSES = ['Booked', 'Cancelled', 'Completed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    // Rule 5: own booking, a reason, and at least 24 hours before the start
    $result = cancel_booking_by_requester(
        $pdo, (int) ($_POST['booking_id'] ?? 0), (int) $user['user_id'], (string) ($_POST['cancel_reason'] ?? '')
    );
    flash($result['ok'] ? 'success' : 'danger', $result['message']);
    redirect('requester/my_bookings.php' . (!empty($_POST['status']) ? '?status=' . urlencode($_POST['status']) : ''));
}

complete_past_bookings($pdo);

$status = in_array($_GET['status'] ?? '', STATUSES, true) ? $_GET['status'] : '';

$sql = "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.purpose, b.attendees, b.status,
               b.created_at, b.cancelled_at, b.cancel_reason, b.cancelled_by,
               r.room_code, r.room_name, bl.building_name,
               cu.full_name AS cancelled_by_name, cr.role_name AS cancelled_by_role
          FROM bookings b
          JOIN rooms r      ON r.room_id = b.room_id
          JOIN buildings bl ON bl.building_id = r.building_id
          LEFT JOIN users cu ON cu.user_id = b.cancelled_by
          LEFT JOIN roles cr ON cr.role_id = cu.role_id
         WHERE b.user_id = ?" . ($status ? ' AND b.status = ?' : '') . "
         ORDER BY b.booking_date DESC, b.start_time DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($status ? [$user['user_id'], $status] : [$user['user_id']]);
$bookings = $stmt->fetchAll();

// Count per status for the filter pills
$stmt = $pdo->prepare('SELECT status, COUNT(*) AS n FROM bookings WHERE user_id = ? GROUP BY status');
$stmt->execute([$user['user_id']]);
$counts = array_column($stmt->fetchAll(), 'n', 'status');

$pageTitle = 'My Bookings';
$active    = 'mine';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>My Bookings</h1>
        <p>Your complete booking history. You can cancel a booking, with a reason, up to <?= CANCEL_NOTICE_HOURS ?> hours before it starts.</p>
    </div>
    <a class="btn btn-primary" href="<?= h(url('requester/find_room.php')) ?>"><i class="bi bi-plus-lg me-1"></i> New booking</a>
</div>

<ul class="nav nav-pills mb-3 gap-1">
    <li class="nav-item"><a class="nav-link <?= $status === '' ? 'active' : '' ?>" href="<?= h(url('requester/my_bookings.php')) ?>">All <span class="badge bg-light text-dark ms-1"><?= array_sum($counts) ?></span></a></li>
    <?php foreach (STATUSES as $s): ?>
        <li class="nav-item"><a class="nav-link <?= $status === $s ? 'active' : '' ?>" href="<?= h(url('requester/my_bookings.php') . '?status=' . urlencode($s)) ?>">
            <?= h($s) ?> <span class="badge bg-light text-dark ms-1"><?= (int) ($counts[$s] ?? 0) ?></span></a></li>
    <?php endforeach; ?>
</ul>

<div class="card table-card">
    <?php if (!$bookings): ?>
        <div class="card-body text-center text-muted py-5">No bookings<?= $status ? ' with status ' . h($status) : '' ?>.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>#</th><th>Date</th><th>Time</th><th>Room</th><th>Purpose</th><th class="text-center">People</th><th>Status</th><th style="width:170px"></th></tr></thead>
                <tbody>
                <?php foreach ($bookings as $b): ?>
                    <tr>
                        <td class="text-muted"><?= (int) $b['booking_id'] ?></td>
                        <td class="text-nowrap"><?= h(fmt_date($b['booking_date'])) ?></td>
                        <td class="text-nowrap"><?= h(fmt_slot($b)) ?></td>
                        <td><strong><?= h($b['room_code']) ?></strong><div class="muted-small"><?= h($b['building_name']) ?></div></td>
                        <td style="max-width:260px"><?= h($b['purpose']) ?>
                            <?php if ($b['status'] === 'Cancelled'): ?>
                                <div class="muted-small mt-1"><i class="bi bi-chat-left-text"></i>
                                    <?= (int) $b['cancelled_by'] === (int) $user['user_id'] ? 'You cancelled' : 'Cancelled by the administrator' ?>,
                                    <?= h(date('j M H:i', strtotime($b['cancelled_at']))) ?>: “<?= h($b['cancel_reason']) ?>”</div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?= (int) $b['attendees'] ?></td>
                        <td><?= status_badge($b['status']) ?></td>
                        <td class="text-end">
                            <?php if (requester_can_cancel($b)): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger text-nowrap"
                                        data-bs-toggle="modal" data-bs-target="#cancelModal"
                                        data-booking-id="<?= (int) $b['booking_id'] ?>"
                                        data-booking-label="<?= h('#' . $b['booking_id'] . ' · ' . $b['room_code'] . ' · ' . fmt_date($b['booking_date']) . ', ' . fmt_slot($b)) ?>">
                                    <i class="bi bi-x-circle"></i> Cancel</button>
                                <div class="muted-small mt-1">until <?= h(cancel_deadline($b)) ?></div>
                            <?php elseif (inside_cancel_window($b)): ?>
                                <span class="muted-small" title="Bookings can only be cancelled at least <?= CANCEL_NOTICE_HOURS ?> hours before they start. Please contact the administrator.">
                                    <i class="bi bi-lock"></i> Less than <?= CANCEL_NOTICE_HOURS ?> h to go, can’t cancel</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php
$cancelHint = 'Bookings can be cancelled up to ' . CANCEL_NOTICE_HOURS . ' hours before they start. The room is released immediately.';
$cancelKeep = ['status' => $status];
require __DIR__ . '/../includes/cancel_modal.php';
require __DIR__ . '/../includes/footer.php';
