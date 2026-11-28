<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

// Filter tabs: 'upcoming' (default) = Booked, 'cancelled', 'completed', 'all'
const VIEWS = [
    'upcoming'  => ['Upcoming',  "b.status = 'Booked'",    'ASC'],
    'cancelled' => ['Cancelled', "b.status = 'Cancelled'", 'DESC'],
    'completed' => ['Completed', "b.status = 'Completed'", 'DESC'],
    'all'       => ['All',       '1 = 1',                  'DESC'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    // Admin cancellation: reason required, allowed any time before the start
    $result = cancel_booking_by_admin(
        $pdo, (int) ($_POST['booking_id'] ?? 0), (int) $user['user_id'], (string) ($_POST['cancel_reason'] ?? '')
    );
    flash($result['ok'] ? 'success' : 'danger', $result['message']);
    $back = $_POST['view'] ?? '';
    redirect('admin/bookings.php' . (isset(VIEWS[$back]) ? '?view=' . $back : ''));
}

complete_past_bookings($pdo);

$view = isset(VIEWS[$_GET['view'] ?? '']) ? $_GET['view'] : 'upcoming';
[, $where, $dir] = VIEWS[$view];

$bookings = $pdo->query(
    "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.purpose, b.attendees, b.status,
            b.created_at, b.cancelled_at, b.cancel_reason,
            r.room_code, r.room_name, r.capacity,
            u.full_name, d.department_name,
            cu.full_name AS cancelled_by_name, cr.role_name AS cancelled_by_role
       FROM bookings b
       JOIN rooms r       ON r.room_id = b.room_id
       JOIN users u       ON u.user_id = b.user_id
       JOIN departments d ON d.department_id = u.department_id
       LEFT JOIN users cu ON cu.user_id = b.cancelled_by
       LEFT JOIN roles cr ON cr.role_id = cu.role_id
      WHERE $where
      ORDER BY b.booking_date $dir, b.start_time $dir, r.room_code"
)->fetchAll();

$counts = array_column(
    $pdo->query('SELECT status, COUNT(*) AS n FROM bookings GROUP BY status')->fetchAll(), 'n', 'status'
);
$tabCount = [
    'upcoming'  => (int) ($counts['Booked'] ?? 0),
    'cancelled' => (int) ($counts['Cancelled'] ?? 0),
    'completed' => (int) ($counts['Completed'] ?? 0),
    'all'       => (int) array_sum($counts),
];

$pageTitle = 'Bookings';
$active    = 'bookings';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Bookings</h1>
        <p>Rooms are booked instantly when they are free. You can cancel any booking before it starts; the requester sees your reason.</p>
    </div>
</div>

<ul class="nav nav-pills mb-3 gap-1">
    <?php foreach (VIEWS as $key => [$label]): ?>
        <li class="nav-item"><a class="nav-link <?= $view === $key ? 'active' : '' ?>" href="<?= h(url('admin/bookings.php') . '?view=' . $key) ?>">
            <?= h($label) ?> <span class="badge bg-light text-dark ms-1"><?= $tabCount[$key] ?></span></a></li>
    <?php endforeach; ?>
</ul>

<div class="card table-card">
    <?php if (!$bookings): ?>
        <div class="card-body text-center text-muted py-5"><i class="bi bi-journal-x fs-2 d-block mb-2"></i>No bookings here.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>#</th><th>Date &amp; time</th><th>Room</th><th>Requester</th><th>Purpose</th><th class="text-center">People</th><th>Status</th><th style="width:130px"></th></tr></thead>
                <tbody>
                <?php foreach ($bookings as $b): ?>
                    <tr>
                        <td class="text-muted"><?= (int) $b['booking_id'] ?></td>
                        <td class="text-nowrap"><?= h(fmt_date($b['booking_date'])) ?><div class="fw-semibold"><?= h(fmt_slot($b)) ?></div></td>
                        <td><strong><?= h($b['room_code']) ?></strong><div class="muted-small"><?= h($b['room_name']) ?></div></td>
                        <td><?= h($b['full_name']) ?><div class="muted-small"><?= h($b['department_name']) ?></div></td>
                        <td style="max-width:260px"><?= h($b['purpose']) ?>
                            <?php if ($b['status'] === 'Cancelled'): ?>
                                <div class="muted-small mt-1"><i class="bi bi-chat-left-text"></i>
                                    Cancelled by <?= h($b['cancelled_by_role'] === 'Administrator' ? $b['cancelled_by_name'] . ' (admin)' : 'the requester') ?>,
                                    <?= h(date('j M H:i', strtotime($b['cancelled_at']))) ?>: “<?= h($b['cancel_reason']) ?>”</div>
                            <?php else: ?>
                                <div class="muted-small">Booked <?= h(date('j M H:i', strtotime($b['created_at']))) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?= (int) $b['attendees'] ?><div class="muted-small">of <?= (int) $b['capacity'] ?></div></td>
                        <td><?= status_badge($b['status']) ?>
                            <?php if (inside_cancel_window($b)): ?>
                                <div class="mt-1"><span class="badge bg-warning-subtle text-warning-emphasis" title="Starts in less than <?= CANCEL_NOTICE_HOURS ?> hours: the requester can no longer cancel it, only an administrator can.">&lt; <?= CANCEL_NOTICE_HOURS ?> h</span></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php if (admin_can_cancel($b)): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger text-nowrap"
                                        data-bs-toggle="modal" data-bs-target="#cancelModal"
                                        data-booking-id="<?= (int) $b['booking_id'] ?>"
                                        data-booking-label="<?= h('#' . $b['booking_id'] . ' · ' . $b['room_code'] . ' · ' . fmt_date($b['booking_date']) . ', ' . fmt_slot($b) . ' · ' . $b['full_name']) ?>">
                                    <i class="bi bi-x-circle"></i> Cancel</button>
                            <?php elseif ($b['status'] === 'Booked'): ?>
                                <span class="muted-small">In progress</span>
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
$cancelHint = 'The requester will see this reason in My Bookings. The room is released immediately.';
$cancelKeep = ['view' => $view];
require __DIR__ . '/../includes/cancel_modal.php';
require __DIR__ . '/../includes/footer.php';
