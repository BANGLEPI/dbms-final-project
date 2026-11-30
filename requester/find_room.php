<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Requester');

// Search form (GET so the result page can be bookmarked / screenshotted)
$date      = $_GET['date'] ?? date('Y-m-d', strtotime('+1 day'));
$start     = $_GET['start'] ?? '10:00';
$end       = $_GET['end'] ?? '12:00';
$attendees = max(1, (int) ($_GET['attendees'] ?? 4));
$type      = in_array($_GET['type'] ?? '', ['Study Room', 'Classroom'], true) ? $_GET['type'] : '';
$searched  = isset($_GET['search']);

$error = null;
$rooms = [];
$closed = [];   // inactive rooms that would fit: shown with the reason, not bookable
if ($searched) {
    $error = validate_slot($date, $start, $end);
    if (!$error) {
        $rooms  = find_available_rooms($pdo, $date, $start, $end, $attendees, $type);
        $closed = find_closed_rooms($pdo, $attendees, $type);
    }
}

$slots     = time_slots();
$pageTitle = 'Find a Room';
$active    = 'find';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Find a Room</h1>
        <p>Choose a date, time and group size to see rooms that are free. A free room is booked immediately, with no approval needed.</p>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <input type="hidden" name="search" value="1">
            <div class="col-md-3">
                <label class="form-label" for="date">Date</label>
                <input class="form-control" type="date" id="date" name="date" value="<?= h($date) ?>" min="<?= h(date('Y-m-d')) ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="start">Start</label>
                <select class="form-select" id="start" name="start">
                    <?php foreach (array_slice($slots, 0, -1) as $s): ?>
                        <option <?= $s === $start ? 'selected' : '' ?>><?= h($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="end">End</label>
                <select class="form-select" id="end" name="end">
                    <?php foreach (array_slice($slots, 1) as $s): ?>
                        <option <?= $s === $end ? 'selected' : '' ?>><?= h($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="attendees">Attendees</label>
                <input class="form-control" type="number" id="attendees" name="attendees" min="1" max="500" value="<?= (int) $attendees ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="type">Room type</label>
                <select class="form-select" id="type" name="type">
                    <option value="">Any</option>
                    <option <?= $type === 'Study Room' ? 'selected' : '' ?>>Study Room</option>
                    <option <?= $type === 'Classroom' ? 'selected' : '' ?>>Classroom</option>
                </select>
            </div>
            <div class="col-md-1 d-grid">
                <button class="btn btn-primary" type="submit" title="Search"><i class="bi bi-search"></i></button>
            </div>
        </form>
        <div class="muted-small mt-2"><i class="bi bi-info-circle"></i> Opening hours <?= OPEN_TIME ?>–<?= CLOSE_TIME ?>. Bookings are for today or later.</div>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill me-1"></i><?= h($error) ?></div>
<?php elseif ($searched): ?>
    <div class="card table-card">
        <div class="card-header">
            <i class="bi bi-door-open me-1"></i>
            <?= count($rooms) ?> room<?= count($rooms) === 1 ? '' : 's' ?> free on <?= h(fmt_date($date)) ?>, <?= h($start) ?>–<?= h($end) ?>
            for <?= (int) $attendees ?> <?= $attendees === 1 ? 'person' : 'people' ?>
        </div>
        <?php if (!$rooms): ?>
            <div class="card-body text-center text-muted py-5">No room is free for that slot and group size. Try another time or a smaller group.</div>
        <?php endif; ?>
        <?php if ($rooms || $closed): ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead><tr><th>Room</th><th>Type</th><th>Building</th><th class="text-center">Floor</th><th class="text-center">Capacity</th><th>Facilities</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($rooms as $r): ?>
                        <tr>
                            <td><strong><?= h($r['room_code']) ?></strong><div class="muted-small"><?= h($r['room_name']) ?></div></td>
                            <td><span class="badge <?= $r['room_type'] === 'Classroom' ? 'bg-primary-subtle text-primary-emphasis' : 'bg-success-subtle text-success-emphasis' ?>"><?= h($r['room_type']) ?></span></td>
                            <td><?= h($r['building_name']) ?></td>
                            <td class="text-center"><?= (int) $r['floor'] ?></td>
                            <td class="text-center"><i class="bi bi-people text-muted"></i> <?= (int) $r['capacity'] ?></td>
                            <td>
                                <?php foreach (array_filter(explode('|', (string) $r['facilities'])) as $f): ?>
                                    <span class="facility-chip"><?= h($f) ?></span>
                                <?php endforeach; ?>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-primary text-nowrap" href="<?= h(url('requester/book.php') . '?' . http_build_query([
                                    'room_id' => $r['room_id'], 'date' => $date, 'start' => $start, 'end' => $end, 'attendees' => $attendees,
                                ])) ?>">Book <i class="bi bi-arrow-right"></i></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($closed as $r): ?>
                        <tr class="table-light text-muted">
                            <td><strong><?= h($r['room_code']) ?></strong><div class="muted-small"><?= h($r['room_name']) ?></div></td>
                            <td><span class="badge bg-secondary-subtle text-secondary-emphasis"><?= h($r['room_type']) ?></span></td>
                            <td><?= h($r['building_name']) ?></td>
                            <td class="text-center"><?= (int) $r['floor'] ?></td>
                            <td class="text-center"><i class="bi bi-people"></i> <?= (int) $r['capacity'] ?></td>
                            <td colspan="2">
                                <span class="badge bg-danger-subtle text-danger-emphasis"><i class="bi bi-slash-circle me-1"></i>Closed, can't be booked</span>
                                <div class="muted-small mt-1"><?= h($r['inactive_reason']) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
