<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

complete_past_bookings($pdo);

$rooms = $pdo->query('SELECT room_id, room_code, room_name, is_active FROM rooms ORDER BY room_code')->fetchAll();

// Filters
//   room_id : one room, or 0 = all rooms
//   show    : 'upcoming' (default), 'today', 'date', 'past' or 'all'
//   date    : the day to show when show = 'date' (YYYY-MM-DD)
$roomId = (int) ($_GET['room_id'] ?? 0);
$show   = $_GET['show'] ?? 'upcoming';
if (!in_array($show, ['upcoming', 'today', 'date', 'past', 'all'], true)) {
    $show = 'upcoming';
}
$date = (string) ($_GET['date'] ?? '');
$parsed = DateTime::createFromFormat('!Y-m-d', $date);
if (!$parsed || $parsed->format('Y-m-d') !== $date) {
    $date = date('Y-m-d');   // invalid or empty date: fall back to today
}

// Build the WHERE clause from the chosen filters (values are bound, never concatenated)
$where  = ["b.status IN ('Booked', 'Completed')"];
$params = [];
if ($roomId) {
    $where[]  = 'b.room_id = ?';
    $params[] = $roomId;
}
switch ($show) {
    case 'upcoming': $where[] = 'b.booking_date >= CURDATE()'; break;
    case 'today':    $where[] = 'b.booking_date = CURDATE()';  break;
    case 'date':     $where[] = 'b.booking_date = ?'; $params[] = $date; break;
    case 'past':    $where[] = 'b.booking_date < CURDATE()';  break;
    // 'all': no date condition
}
// Past bookings: most recent day first. Everything else: earliest day first.
$dateOrder = $show === 'past' ? 'DESC' : 'ASC';

$stmt = $pdo->prepare(
    "SELECT b.booking_id, b.booking_date, b.start_time, b.end_time, b.purpose, b.attendees, b.status,
            b.created_at, r.room_code, r.room_name, bl.building_name, u.full_name, d.department_name
       FROM bookings b
       JOIN rooms r       ON r.room_id = b.room_id
       JOIN buildings bl  ON bl.building_id = r.building_id
       JOIN users u       ON u.user_id = b.user_id
       JOIN departments d ON d.department_id = u.department_id
      WHERE " . implode(' AND ', $where) . "
      ORDER BY b.booking_date $dateOrder, b.start_time, r.room_code"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Group rows by date for display
$byDate = [];
foreach ($rows as $r) {
    $byDate[$r['booking_date']][] = $r;
}

// Summary sentence above the list, e.g. "14 upcoming bookings, earliest first."
$n = count($rows);
$bookingWord = $n === 1 ? 'booking' : 'bookings';
$inRoom = '';
foreach ($rooms as $r) {
    if ((int) $r['room_id'] === $roomId) {
        $inRoom = ' in ' . $r['room_code'];
    }
}
$summary = match ($show) {
    'upcoming' => "$n upcoming $bookingWord$inRoom from today onwards, earliest first",
    'past'     => "$n past $bookingWord$inRoom, most recent first",
    'all'      => "$n $bookingWord$inRoom across all dates, earliest first",
    'today'    => "$n $bookingWord$inRoom today (" . fmt_date(date('Y-m-d')) . ")",
    'date'     => "$n $bookingWord$inRoom on " . fmt_date($date),
};

// Filters apply as soon as they change (no Apply button needed).
// Choosing "Specific date" shows the date box instead; picking a date then applies it.
$extraScripts = "<script>
    (function () {
        const form     = document.getElementById('scheduleFilters');
        const show     = document.getElementById('show');
        const dateBox  = document.getElementById('dateBox');
        const date     = document.getElementById('date');
        document.getElementById('room_id').addEventListener('change', () => form.submit());
        show.addEventListener('change', () => {
            if (show.value === 'date') {
                dateBox.classList.remove('d-none');
                date.disabled = false;
                date.focus();
                if (date.showPicker) { try { date.showPicker(); } catch (e) {} }
            } else {
                date.disabled = true;
                form.submit();
            }
        });
        date.addEventListener('change', () => { if (date.value) form.submit(); });
    })();
</script>";

$pageTitle = 'Room Schedule';
$active    = 'schedule';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Room Schedule</h1>
        <p>Booked rooms, grouped by day.</p>
    </div>
</div>

<div class="card mb-4"><div class="card-body">
    <form method="get" class="row g-3 align-items-end" id="scheduleFilters">
        <div class="col-md-4">
            <label class="form-label" for="room_id">Room</label>
            <select class="form-select" id="room_id" name="room_id">
                <option value="0">All rooms</option>
                <?php foreach ($rooms as $r): ?>
                    <option value="<?= (int) $r['room_id'] ?>" <?= $roomId === (int) $r['room_id'] ? 'selected' : '' ?>>
                        <?= h($r['room_code'] . ' – ' . $r['room_name']) ?><?= $r['is_active'] ? '' : ' (inactive)' ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="show">Show</label>
            <select class="form-select" id="show" name="show">
                <?php foreach ([
                    'upcoming' => 'Upcoming bookings',
                    'today'    => 'Today only',
                    'date'     => 'Specific date',
                    'past'     => 'Past bookings',
                    'all'      => 'All bookings',
                ] as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $show === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 <?= $show === 'date' ? '' : 'd-none' ?>" id="dateBox">
            <label class="form-label" for="date">Date</label>
            <input class="form-control" type="date" id="date" name="date" value="<?= h($date) ?>" <?= $show === 'date' ? '' : 'disabled' ?>>
        </div>
        <noscript><div class="col-auto"><button class="btn btn-primary" type="submit">Apply</button></div></noscript>
    </form>
</div></div>

<p class="muted-small mb-3"><?= h($summary) ?>.</p>

<?php if (!$rows): ?>
    <div class="card"><div class="card-body text-center text-muted py-5"><i class="bi bi-calendar-x fs-2 d-block mb-2"></i>No bookings for this selection.</div></div>
<?php endif; ?>

<?php foreach ($byDate as $day => $items): ?>
    <div class="card table-card mb-3">
        <div class="card-header d-flex justify-content-between">
            <span><i class="bi bi-calendar3 me-1"></i> <?= h(fmt_date($day)) ?>
                <?php if ($day === date('Y-m-d')): ?><span class="badge bg-primary ms-1">Today</span><?php endif; ?></span>
            <span class="muted-small"><?= count($items) ?> booking<?= count($items) > 1 ? 's' : '' ?></span>
        </div>
        <div class="table-responsive"><table class="table table-hover">
            <thead><tr><th style="width:110px">Time</th><th>Room</th><th>Requester</th><th>Purpose</th><th class="text-center">People</th><th>Booked on</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($items as $b): ?>
                <tr>
                    <td class="fw-semibold text-nowrap"><?= h(fmt_slot($b)) ?></td>
                    <td><strong><?= h($b['room_code']) ?></strong><div class="muted-small"><?= h($b['building_name']) ?></div></td>
                    <td><?= h($b['full_name']) ?><div class="muted-small"><?= h($b['department_name']) ?></div></td>
                    <td><?= h($b['purpose']) ?></td>
                    <td class="text-center"><?= (int) $b['attendees'] ?></td>
                    <td class="muted-small text-nowrap"><?= h(date('j M H:i', strtotime($b['created_at']))) ?></td>
                    <td><?= status_badge($b['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
