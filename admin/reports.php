<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

complete_past_bookings($pdo);

// Report 1: bookings per room (LEFT JOIN so rooms with no bookings still appear)
$perRoom = $pdo->query(
    "SELECT r.room_code, r.room_name, bl.building_name, r.capacity,
            COUNT(b.booking_id)                                        AS total_bookings,
            COALESCE(SUM(b.status IN ('Booked', 'Completed')), 0)    AS confirmed,
            COALESCE(SUM(b.status = 'Cancelled'), 0)                   AS cancelled,
            ROUND(COALESCE(SUM(CASE WHEN b.status IN ('Booked', 'Completed')
                                    THEN TIME_TO_SEC(TIMEDIFF(b.end_time, b.start_time)) END), 0) / 3600, 1) AS confirmed_hours
       FROM rooms r
       JOIN buildings bl    ON bl.building_id = r.building_id
       LEFT JOIN bookings b ON b.room_id = r.room_id
      GROUP BY r.room_id, r.room_code, r.room_name, bl.building_name, r.capacity
      ORDER BY total_bookings DESC, r.room_code"
)->fetchAll();

// Report 2: bookings per department (department -> users -> bookings)
$perDept = $pdo->query(
    "SELECT d.department_name,
            COUNT(DISTINCT u.user_id)                                  AS users,
            COUNT(b.booking_id)                                        AS total_bookings,
            COALESCE(SUM(b.status IN ('Booked', 'Completed')), 0)    AS confirmed,
            COALESCE(SUM(b.status = 'Cancelled'), 0)                   AS cancelled,
            ROUND(AVG(b.attendees), 1)                                 AS avg_attendees
       FROM departments d
       LEFT JOIN users u    ON u.department_id = d.department_id
       LEFT JOIN bookings b ON b.user_id = u.user_id
      GROUP BY d.department_id, d.department_name
      ORDER BY total_bookings DESC, d.department_name"
)->fetchAll();

// Report 3: bookings per weekday (WEEKDAY(): 0 = Monday ... 6 = Sunday)
$weekdayRows = $pdo->query(
    "SELECT WEEKDAY(b.booking_date)                                 AS weekday_no,
            DAYNAME(b.booking_date)                                 AS weekday_name,
            COUNT(*)                                                AS total_bookings,
            SUM(b.status IN ('Booked', 'Completed'))              AS confirmed,
            SUM(b.status = 'Cancelled')                             AS cancelled
       FROM bookings b
      GROUP BY WEEKDAY(b.booking_date), DAYNAME(b.booking_date)
      ORDER BY weekday_no"
)->fetchAll();

// Show all seven days, also those without bookings
$perWeekday = [];
foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $i => $day) {
    $perWeekday[$i] = ['weekday_name' => $day, 'total_bookings' => 0, 'confirmed' => 0, 'cancelled' => 0];
}
foreach ($weekdayRows as $row) {
    $perWeekday[(int) $row['weekday_no']] = $row;
}

// Headline numbers
$totals = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(status IN ('Booked','Completed')) AS confirmed,
            SUM(status = 'Cancelled')            AS cancelled
       FROM bookings"
)->fetch();
$cancelRate   = $totals['total'] ? round($totals['cancelled'] / $totals['total'] * 100) : 0;
$busiestRoom  = $perRoom[0]['room_code'] ?? '-';
$busiestDay   = array_reduce($perWeekday, fn($c, $d) => $c === null || $d['total_bookings'] > $c['total_bookings'] ? $d : $c);

$chartData = [
    'room'    => ['labels' => array_column($perRoom, 'room_code'),           'total' => array_map('intval', array_column($perRoom, 'total_bookings')),    'confirmed' => array_map('intval', array_column($perRoom, 'confirmed'))],
    'dept'    => ['labels' => array_column($perDept, 'department_name'),     'total' => array_map('intval', array_column($perDept, 'total_bookings')),    'confirmed' => array_map('intval', array_column($perDept, 'confirmed'))],
    'weekday' => ['labels' => array_column($perWeekday, 'weekday_name'),     'total' => array_map('intval', array_column($perWeekday, 'total_bookings')), 'confirmed' => array_map('intval', array_column($perWeekday, 'confirmed'))],
];

$pageTitle = 'Reports';
$active    = 'reports';
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>'
    . '<script>const REPORT_DATA = ' . json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>'
    . '<script src="' . h(url('assets/js/reports.js')) . '"></script>';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>Reports</h1><p>Booking statistics from GROUP BY + JOIN queries. “Confirmed” = Booked or Completed.</p></div>
</div>

<div class="row g-3 mb-4">
    <?php foreach ([
        ['All bookings', (int) $totals['total'], 'journal-text', 'primary'],
        ['Cancellation rate', $cancelRate . '%', 'x-circle', 'success'],
        ['Busiest room', $busiestRoom, 'door-open', 'info'],
        ['Busiest weekday', $busiestDay['weekday_name'], 'calendar-week', 'warning'],
    ] as [$label, $value, $icon, $tone]): ?>
        <div class="col-md-3"><div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
            <div class="stat-icon bg-soft-<?= $tone ?>"><i class="bi bi-<?= $icon ?>"></i></div>
            <div><div class="stat-value" style="font-size:1.5rem"><?= h($value) ?></div><div class="stat-label"><?= h($label) ?></div></div>
        </div></div></div>
    <?php endforeach; ?>
</div>

<!-- Report 1 -->
<div class="card mb-4">
    <div class="card-header"><i class="bi bi-door-open me-1"></i> Report 1 · Bookings per room</div>
    <div class="card-body">
        <div class="row g-4">
            <div class="col-lg-5"><div class="chart-box"><canvas id="chartRoom"></canvas></div></div>
            <div class="col-lg-7"><div class="table-responsive"><table class="table table-sm table-hover">
                <thead><tr><th>Room</th><th>Building</th><th class="text-end">Total</th><th class="text-end">Confirmed</th><th class="text-end">Cancelled</th><th class="text-end">Hours</th></tr></thead>
                <tbody>
                <?php foreach ($perRoom as $r): ?>
                    <tr>
                        <td><strong><?= h($r['room_code']) ?></strong></td>
                        <td class="muted-small text-nowrap"><?= h($r['building_name']) ?></td>
                        <td class="text-end fw-semibold"><?= (int) $r['total_bookings'] ?></td>
                        <td class="text-end"><?= (int) $r['confirmed'] ?></td>
                        <td class="text-end"><?= (int) $r['cancelled'] ?></td>
                        <td class="text-end"><?= h($r['confirmed_hours']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div></div>
        </div>
    </div>
</div>

<!-- Report 2 -->
<div class="card mb-4">
    <div class="card-header"><i class="bi bi-diagram-3 me-1"></i> Report 2 · Bookings per department</div>
    <div class="card-body">
        <div class="row g-4">
            <div class="col-lg-5"><div class="chart-box"><canvas id="chartDept"></canvas></div></div>
            <div class="col-lg-7"><div class="table-responsive"><table class="table table-sm table-hover">
                <thead><tr><th>Department</th><th class="text-end">Users</th><th class="text-end">Total</th><th class="text-end">Confirmed</th><th class="text-end">Cancelled</th><th class="text-end">Avg. people</th></tr></thead>
                <tbody>
                <?php foreach ($perDept as $d): ?>
                    <tr>
                        <td><strong><?= h($d['department_name']) ?></strong></td>
                        <td class="text-end"><?= (int) $d['users'] ?></td>
                        <td class="text-end fw-semibold"><?= (int) $d['total_bookings'] ?></td>
                        <td class="text-end"><?= (int) $d['confirmed'] ?></td>
                        <td class="text-end"><?= (int) $d['cancelled'] ?></td>
                        <td class="text-end"><?= h($d['avg_attendees'] ?? '-') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div></div>
        </div>
    </div>
</div>

<!-- Report 3 -->
<div class="card mb-4">
    <div class="card-header"><i class="bi bi-calendar-week me-1"></i> Report 3 · Bookings per weekday</div>
    <div class="card-body">
        <div class="row g-4">
            <div class="col-lg-5"><div class="chart-box"><canvas id="chartWeekday"></canvas></div></div>
            <div class="col-lg-7"><div class="table-responsive"><table class="table table-sm table-hover">
                <thead><tr><th>Weekday</th><th class="text-end">Total</th><th class="text-end">Confirmed</th><th class="text-end">Cancelled</th></tr></thead>
                <tbody>
                <?php foreach ($perWeekday as $w): ?>
                    <tr>
                        <td><strong><?= h($w['weekday_name']) ?></strong></td>
                        <td class="text-end fw-semibold"><?= (int) $w['total_bookings'] ?></td>
                        <td class="text-end"><?= (int) $w['confirmed'] ?></td>
                        <td class="text-end"><?= (int) $w['cancelled'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
