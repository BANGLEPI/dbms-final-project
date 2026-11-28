<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Requester');

complete_past_bookings($pdo);   // Rule 6

// Counters for this requester
$stmt = $pdo->prepare(
    "SELECT
        SUM(status = 'Booked')    AS upcoming,
        SUM(status = 'Cancelled') AS cancelled,
        SUM(status = 'Completed') AS completed,
        COUNT(*)                  AS total
       FROM bookings
      WHERE user_id = ?"
);
$stmt->execute([$user['user_id']]);
$stats = array_map('intval', $stmt->fetch());

// Upcoming bookings (every status, so the requester also sees cancellations)
$stmt = $pdo->prepare(
    "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.purpose, b.attendees, b.status,
            b.cancelled_by, b.cancel_reason,
            r.room_code, r.room_name, bl.building_name
       FROM bookings b
       JOIN rooms r      ON r.room_id = b.room_id
       JOIN buildings bl ON bl.building_id = r.building_id
      WHERE b.user_id = ?
        AND TIMESTAMP(b.booking_date, b.end_time) > NOW()
      ORDER BY b.booking_date, b.start_time"
);
$stmt->execute([$user['user_id']]);
$upcoming = $stmt->fetchAll();

$pageTitle = 'Dashboard';
$active    = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Welcome back, <?= h(explode(' ', $user['full_name'])[0]) ?></h1>
        <p><?= h($user['department_name']) ?> · Campus ID <?= h($user['campus_id']) ?></p>
    </div>
    <a class="btn btn-primary" href="<?= h(url('requester/find_room.php')) ?>"><i class="bi bi-search me-1"></i> Find a Room</a>
</div>

<div class="row g-3 mb-4">
    <?php
    $cards = [
        ['Upcoming bookings', $stats['upcoming'],  'calendar-check', 'success'],
        ['Cancelled',         $stats['cancelled'], 'x-circle',       'warning'],
        ['Completed',         $stats['completed'], 'check2-all',     'info'],
        ['All my bookings',   $stats['total'],     'journal-text',   'primary'],
    ];
    foreach ($cards as [$label, $value, $icon, $tone]): ?>
        <div class="col-md-3">
            <div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-soft-<?= $tone ?>"><i class="bi bi-<?= $icon ?>"></i></div>
                <div><div class="stat-value"><?= $value ?></div><div class="stat-label"><?= h($label) ?></div></div>
            </div></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card table-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-calendar-week me-1"></i> My upcoming bookings</span>
        <a class="small" href="<?= h(url('requester/my_bookings.php')) ?>">View full history →</a>
    </div>
    <?php if (!$upcoming): ?>
        <div class="card-body text-center text-muted py-5">
            <i class="bi bi-calendar-x fs-2 d-block mb-2"></i>
            You have no upcoming bookings. <a href="<?= h(url('requester/find_room.php')) ?>">Find a free room</a>.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead><tr>
                    <th>#</th><th>Date</th><th>Time</th><th>Room</th><th>Purpose</th><th class="text-center">People</th><th>Status</th>
                </tr></thead>
                <tbody>
                <?php foreach ($upcoming as $b): ?>
                    <tr>
                        <td class="text-muted"><?= (int) $b['booking_id'] ?></td>
                        <td class="text-nowrap"><?= h(fmt_date($b['booking_date'])) ?></td>
                        <td class="text-nowrap"><?= h(fmt_slot($b)) ?></td>
                        <td><strong><?= h($b['room_code']) ?></strong> <span class="muted-small"><?= h($b['room_name']) ?> · <?= h($b['building_name']) ?></span></td>
                        <td><?= h($b['purpose']) ?>
                            <?php if ($b['status'] === 'Cancelled'): ?><div class="muted-small"><i class="bi bi-chat-left-text"></i>
                                <?= (int) $b['cancelled_by'] === (int) $user['user_id'] ? 'You cancelled' : 'Cancelled by the administrator' ?>: “<?= h($b['cancel_reason']) ?>”</div><?php endif; ?>
                        </td>
                        <td class="text-center"><?= (int) $b['attendees'] ?></td>
                        <td><?= status_badge($b['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
