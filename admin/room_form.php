<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

$roomId     = (int) ($_GET['id'] ?? $_POST['room_id'] ?? 0);
$buildings  = $pdo->query('SELECT building_id, building_name FROM buildings ORDER BY building_name')->fetchAll();
$facilities = $pdo->query('SELECT facility_id, facility_name FROM facilities ORDER BY facility_name')->fetchAll();

$room = ['building_id' => '', 'room_code' => '', 'room_name' => '', 'room_type' => 'Classroom', 'floor' => 1, 'capacity' => 30, 'is_active' => 1, 'inactive_reason' => null];
$assigned = [];   // facility_id => quantity

if ($roomId) {
    $stmt = $pdo->prepare('SELECT * FROM rooms WHERE room_id = ?');
    $stmt->execute([$roomId]);
    $room = $stmt->fetch();
    if (!$room) {
        flash('danger', 'Room not found.');
        redirect('admin/rooms.php');
    }
    $stmt = $pdo->prepare('SELECT facility_id, quantity FROM room_facilities WHERE room_id = ?');
    $stmt->execute([$roomId]);
    $assigned = array_column($stmt->fetchAll(), 'quantity', 'facility_id');
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $room = [
        'building_id' => (int) ($_POST['building_id'] ?? 0),
        'room_code'   => strtoupper(trim($_POST['room_code'] ?? '')),
        'room_name'   => trim($_POST['room_name'] ?? ''),
        'room_type'   => $_POST['room_type'] ?? '',
        'floor'       => (int) ($_POST['floor'] ?? 0),
        'capacity'    => (int) ($_POST['capacity'] ?? 0),
        // Status is not edited here: closing a room needs a reason and cancels
        // its bookings, so it is done with Deactivate on the Rooms page.
        'is_active'       => $room['is_active'],
        'inactive_reason' => $room['inactive_reason'],
    ];
    $assigned = [];
    $validFacilityIds = array_map('intval', array_column($facilities, 'facility_id'));
    foreach ((array) ($_POST['facility'] ?? []) as $fid => $on) {
        if (in_array((int) $fid, $validFacilityIds, true)) {
            $assigned[(int) $fid] = max(1, (int) ($_POST['quantity'][$fid] ?? 1));
        }
    }

    if (!in_array($room['building_id'], array_map('intval', array_column($buildings, 'building_id')), true)) $errors[] = 'Choose a building.';
    if (!preg_match('/^[A-Z0-9-]{2,20}$/', $room['room_code'])) $errors[] = 'Room code must be 2–20 characters (letters, digits, dash).';
    if ($room['room_name'] === '') $errors[] = 'Room name is required.';
    if (!in_array($room['room_type'], ['Study Room', 'Classroom'], true)) $errors[] = 'Choose a room type.';
    if ($room['capacity'] < 1) $errors[] = 'Capacity must be greater than 0.';

    if (!$errors) {
        // Room row + its facility assignments are saved together in ONE transaction.
        $pdo->beginTransaction();
        try {
            if ($roomId) {
                $stmt = $pdo->prepare(
                    'UPDATE rooms SET building_id = ?, room_code = ?, room_name = ?, room_type = ?, floor = ?, capacity = ?
                      WHERE room_id = ?'
                );
                $stmt->execute([$room['building_id'], $room['room_code'], $room['room_name'], $room['room_type'],
                                $room['floor'], $room['capacity'], $roomId]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO rooms (building_id, room_code, room_name, room_type, floor, capacity)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$room['building_id'], $room['room_code'], $room['room_name'], $room['room_type'],
                                $room['floor'], $room['capacity']]);
                $roomId = (int) $pdo->lastInsertId();
            }

            // Replace the facility list for this room
            $pdo->prepare('DELETE FROM room_facilities WHERE room_id = ?')->execute([$roomId]);
            $ins = $pdo->prepare('INSERT INTO room_facilities (room_id, facility_id, quantity) VALUES (?, ?, ?)');
            foreach ($assigned as $fid => $qty) {
                $ins->execute([$roomId, $fid, $qty]);
            }

            $pdo->commit();
            flash('success', "Room {$room['room_code']} saved.");
            redirect('admin/rooms.php');
        } catch (PDOException $e) {
            $pdo->rollBack();
            if ($e->errorInfo[1] == 1062) {           // duplicate key -> UNIQUE(room_code)
                $errors[] = "Room code {$room['room_code']} is already used by another room.";
                $roomId = (int) ($_POST['room_id'] ?? 0);
            } else {
                throw $e;
            }
        }
    }
}

$pageTitle = $roomId ? 'Edit Room' : 'Add Room';
$active    = 'manage';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1><?= $roomId ? 'Edit room ' . h($room['room_code']) : 'Add a room' ?></h1><p>Room details and the facilities available in it.</p></div>
    <a class="btn btn-outline-secondary" href="<?= h(url('admin/rooms.php')) ?>"><i class="bi bi-arrow-left"></i> Back to rooms</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="room_id" value="<?= (int) $roomId ?>">
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card h-100"><div class="card-header">Room details</div><div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="room_code">Room code</label>
                        <input class="form-control" id="room_code" name="room_code" value="<?= h($room['room_code']) ?>" required maxlength="20" placeholder="ENG-105">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="room_name">Room name</label>
                        <input class="form-control" id="room_name" name="room_name" value="<?= h($room['room_name']) ?>" required maxlength="100">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="building_id">Building</label>
                        <select class="form-select" id="building_id" name="building_id" required>
                            <option value="">Choose…</option>
                            <?php foreach ($buildings as $b): ?>
                                <option value="<?= (int) $b['building_id'] ?>" <?= (int) $room['building_id'] === (int) $b['building_id'] ? 'selected' : '' ?>><?= h($b['building_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="room_type">Room type</label>
                        <select class="form-select" id="room_type" name="room_type">
                            <?php foreach (['Classroom', 'Study Room'] as $t): ?>
                                <option <?= $room['room_type'] === $t ? 'selected' : '' ?>><?= $t ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="floor">Floor</label>
                        <input class="form-control" type="number" id="floor" name="floor" value="<?= (int) $room['floor'] ?>" min="-5" max="50">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="capacity">Capacity</label>
                        <input class="form-control" type="number" id="capacity" name="capacity" value="<?= (int) $room['capacity'] ?>" min="1" required>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="mb-2 small">
                            Status:
                            <?php if (!$roomId): ?>
                                <span class="badge bg-success-subtle text-success-emphasis">Active</span> new rooms can be booked straight away.
                            <?php elseif ($room['is_active']): ?>
                                <span class="badge bg-success-subtle text-success-emphasis">Active</span>
                            <?php else: ?>
                                <span class="badge bg-danger-subtle text-danger-emphasis">Closed</span> <?= h($room['inactive_reason']) ?>
                            <?php endif; ?>
                            <div class="text-muted">Use Deactivate / Activate on the Rooms page to change it.</div>
                        </div>
                    </div>
                </div>
            </div></div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100"><div class="card-header">Facilities in this room</div><div class="card-body">
                <?php foreach ($facilities as $f): $fid = (int) $f['facility_id']; ?>
                    <div class="d-flex align-items-center justify-content-between border-bottom py-2">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="f<?= $fid ?>" name="facility[<?= $fid ?>]" value="1" <?= isset($assigned[$fid]) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="f<?= $fid ?>"><?= h($f['facility_name']) ?></label>
                        </div>
                        <div class="input-group input-group-sm" style="width:120px">
                            <span class="input-group-text">Qty</span>
                            <input class="form-control" type="number" min="1" name="quantity[<?= $fid ?>]" value="<?= (int) ($assigned[$fid] ?? 1) ?>">
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="muted-small mt-2"><a href="<?= h(url('admin/facilities.php')) ?>">Manage the facility list</a></div>
            </div></div>
        </div>
    </div>
    <div class="mt-4"><button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i> Save room</button></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
