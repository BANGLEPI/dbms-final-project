<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

$autoCompleted = complete_past_bookings($pdo);   // Rule 6

// Summary cards - one query with scalar subqueries
$stats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM bookings WHERE status = 'Booked')                                          AS upcoming_bookings,
        (SELECT COUNT(*) FROM bookings WHERE booking_date = CURDATE() AND status IN ('Booked','Completed')) AS todays_bookings,
        (SELECT COUNT(*) FROM rooms    WHERE is_active = 1)                                              AS active_rooms,
        (SELECT COUNT(*) FROM users)                                                                     AS total_users"
)->fetch();

// Today's schedule
$today = $pdo->query(
    "SELECT b.booking_id, b.start_time, b.end_time, b.purpose, b.attendees, b.status,
            r.room_code, u.full_name, d.department_name
       FROM bookings b
       JOIN rooms r       ON r.room_id = b.room_id
       JOIN users u       ON u.user_id = b.user_id
       JOIN departments d ON d.department_id = u.department_id
      WHERE b.booking_date = CURDATE() AND b.status IN ('Booked','Completed')
      ORDER BY b.start_time, r.room_code"
)->fetchAll();

// Most recently made bookings (they are confirmed instantly, so this is the activity feed)
$recent = $pdo->query(
    "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.status, b.created_at, r.room_code, u.full_name
       FROM bookings b
       JOIN rooms r ON r.room_id = b.room_id
       JOIN users u ON u.user_id = b.user_id
      ORDER BY b.created_at DESC, b.booking_id DESC
      LIMIT 6"
)->fetchAll();

$pageTitle = 'Admin Dashboard';
$active    = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Administrator Dashboard</h1>
        <p>Overview for <?= h(date('l, j F Y')) ?></p>
    </div>
    <a class="btn btn-primary" href="<?= h(url('admin/bookings.php')) ?>"><i class="bi bi-journal-text me-1"></i> All bookings</a>
</div>

<?php if ($autoCompleted > 0): ?>
    <div class="alert alert-info py-2 small"><i class="bi bi-check2-all me-1"></i>
        <?= (int) $autoCompleted ?> booking<?= $autoCompleted > 1 ? 's' : '' ?> whose end time has passed <?= $autoCompleted > 1 ? 'were' : 'was' ?> marked as <strong>Completed</strong>.</div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <?php
    $cards = [
        ['Upcoming bookings', $stats['upcoming_bookings'], 'calendar-check', 'warning', 'admin/bookings.php'],
        ["Today's bookings", $stats['todays_bookings'],  'calendar-day',    'success', 'admin/schedule.php?show=today'],
        ['Active rooms',     $stats['active_rooms'],     'door-open',       'primary', 'admin/rooms.php'],
        ['Total users',      $stats['total_users'],      'people',          'info',    'admin/users.php'],
    ];
    foreach ($cards as [$label, $value, $icon, $tone, $link]): ?>
        <div class="col-md-3">
            <a class="text-decoration-none" href="<?= h(url($link)) ?>">
                <div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon bg-soft-<?= $tone ?>"><i class="bi bi-<?= $icon ?>"></i></div>
                    <div><div class="stat-value"><?= (int) $value ?></div><div class="stat-label"><?= h($label) ?></div></div>
                </div></div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card table-card h-100">
            <div class="card-header"><i class="bi bi-calendar-day me-1"></i> Today's bookings</div>
            <?php if (!$today): ?>
                <div class="card-body text-center text-muted py-5">No bookings today.</div>
            <?php else: ?>
                <div class="table-responsive"><table class="table table-hover">
                    <thead><tr><th>Time</th><th>Room</th><th>Requester</th><th>Purpose</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($today as $b): ?>
                        <tr>
                            <td class="text-nowrap"><?= h(fmt_slot($b)) ?></td>
                            <td><strong><?= h($b['room_code']) ?></strong></td>
                            <td><?= h($b['full_name']) ?><div class="muted-small"><?= h($b['department_name']) ?></div></td>
                            <td><?= h($b['purpose']) ?></td>
                            <td><?= status_badge($b['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card table-card h-100">
            <div class="card-header d-flex justify-content-between">
                <span><i class="bi bi-clock-history me-1"></i> Recently booked</span>
                <a class="small" href="<?= h(url('admin/bookings.php')) ?>">All bookings →</a>
            </div>
            <?php if (!$recent): ?>
                <div class="card-body text-center text-muted py-5">No bookings yet.</div>
            <?php else: ?>
                <div class="table-responsive"><table class="table table-hover">
                    <thead><tr><th>#</th><th>When</th><th>Room</th><th>Requester</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $b): ?>
                        <tr>
                            <td class="text-muted"><?= (int) $b['booking_id'] ?></td>
                            <td class="text-nowrap"><?= h(date('D j M', strtotime($b['booking_date']))) ?><div class="muted-small"><?= h(fmt_slot($b)) ?></div></td>
                            <td><strong><?= h($b['room_code']) ?></strong>
                                <?php if ($b['status'] === 'Cancelled'): ?><span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Cancelled</span><?php endif; ?></td>
                            <td><?= h($b['full_name']) ?><div class="muted-small">booked <?= h(date('j M H:i', strtotime($b['created_at']))) ?></div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
