<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

// Deactivate / reactivate (soft delete keeps the booking history intact)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $roomId = (int) ($_POST['room_id'] ?? 0);
    $stmt = $pdo->prepare('UPDATE rooms SET is_active = NOT is_active WHERE room_id = ?');
    $stmt->execute([$roomId]);

    $stmt = $pdo->prepare('SELECT room_code, is_active FROM rooms WHERE room_id = ?');
    $stmt->execute([$roomId]);
    if ($r = $stmt->fetch()) {
        flash('success', "Room {$r['room_code']} is now " . ($r['is_active'] ? 'active and can be booked.' : 'deactivated and hidden from the room search.'));
    }
    redirect('admin/rooms.php');
}

$rooms = $pdo->query(
    "SELECT r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity, r.is_active, b.building_name,
            GROUP_CONCAT(CASE WHEN rf.quantity > 1 THEN CONCAT(f.facility_name, ' ×', rf.quantity) ELSE f.facility_name END
                         ORDER BY f.facility_name SEPARATOR '|') AS facilities,
            (SELECT COUNT(*) FROM bookings bk WHERE bk.room_id = r.room_id) AS booking_count
       FROM rooms r
       JOIN buildings b             ON b.building_id = r.building_id
       LEFT JOIN room_facilities rf ON rf.room_id = r.room_id
       LEFT JOIN facilities f       ON f.facility_id = rf.facility_id
      GROUP BY r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity, r.is_active, b.building_name
      ORDER BY b.building_name, r.room_code"
)->fetchAll();

$pageTitle = 'Manage Rooms';
$active    = 'manage';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Manage Rooms</h1>
        <p>Add and edit rooms, assign facilities, and deactivate rooms that should no longer be booked.</p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= h(url('admin/buildings.php')) ?>"><i class="bi bi-buildings me-1"></i> Buildings</a>
        <a class="btn btn-outline-secondary" href="<?= h(url('admin/facilities.php')) ?>"><i class="bi bi-easel me-1"></i> Facilities</a>
        <a class="btn btn-primary" href="<?= h(url('admin/room_form.php')) ?>"><i class="bi bi-plus-lg me-1"></i> Add room</a>
    </div>
</div>

<div class="card table-card">
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Building</th><th class="text-center">Floor</th><th class="text-center">Capacity</th><th>Facilities</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rooms as $r): ?>
            <tr class="<?= $r['is_active'] ? '' : 'opacity-75' ?>">
                <td><strong><?= h($r['room_code']) ?></strong></td>
                <td><?= h($r['room_name']) ?><div class="muted-small"><?= (int) $r['booking_count'] ?> bookings</div></td>
                <td><?= h($r['room_type']) ?></td>
                <td><?= h($r['building_name']) ?></td>
                <td class="text-center"><?= (int) $r['floor'] ?></td>
                <td class="text-center"><?= (int) $r['capacity'] ?></td>
                <td style="max-width:260px"><?php foreach (array_filter(explode('|', (string) $r['facilities'])) as $f): ?><span class="facility-chip"><?= h($f) ?></span><?php endforeach; ?></td>
                <td><?= $r['is_active'] ? '<span class="badge bg-success-subtle text-success-emphasis">Active</span>' : '<span class="badge bg-secondary-subtle text-secondary-emphasis">Inactive</span>' ?></td>
                <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-primary" href="<?= h(url('admin/room_form.php') . '?id=' . (int) $r['room_id']) ?>"><i class="bi bi-pencil"></i> Edit</a>
                    <form method="post" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="room_id" value="<?= (int) $r['room_id'] ?>">
                        <?php if ($r['is_active']): ?>
                            <button class="btn btn-sm btn-outline-secondary" onclick="return confirm('Deactivate <?= h($r['room_code']) ?>? It will no longer appear in the room search.')"><i class="bi bi-slash-circle"></i> Deactivate</button>
                        <?php else: ?>
                            <button class="btn btn-sm btn-outline-success"><i class="bi bi-check-circle"></i> Activate</button>
                        <?php endif; ?>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
