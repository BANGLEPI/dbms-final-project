<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

// Close (with a reason) / reopen a room. Closing also cancels the room's
// upcoming bookings in the same transaction (see deactivate_room()).
// Rooms are never deleted, so their booking history stays intact.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $roomId = (int) ($_POST['room_id'] ?? 0);
    $result = ($_POST['action'] ?? '') === 'deactivate'
        ? deactivate_room($pdo, $roomId, (int) $user['user_id'], (string) ($_POST['inactive_reason'] ?? ''))
        : activate_room($pdo, $roomId);
    flash($result['ok'] ? 'success' : 'danger', $result['message']);
    redirect('admin/rooms.php');
}

$rooms = $pdo->query(
    "SELECT r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity, r.is_active, r.inactive_reason, b.building_name,
            GROUP_CONCAT(CASE WHEN rf.quantity > 1 THEN CONCAT(f.facility_name, ' ×', rf.quantity) ELSE f.facility_name END
                         ORDER BY f.facility_name SEPARATOR '|') AS facilities,
            (SELECT COUNT(*) FROM bookings bk WHERE bk.room_id = r.room_id) AS booking_count,
            (SELECT COUNT(*) FROM bookings bk WHERE bk.room_id = r.room_id AND bk.status = 'Booked'
                AND TIMESTAMP(bk.booking_date, bk.start_time) > NOW()) AS upcoming_count
       FROM rooms r
       JOIN buildings b             ON b.building_id = r.building_id
       LEFT JOIN room_facilities rf ON rf.room_id = r.room_id
       LEFT JOIN facilities f       ON f.facility_id = rf.facility_id
      GROUP BY r.room_id, r.room_code, r.room_name, r.room_type, r.floor, r.capacity, r.is_active, r.inactive_reason, b.building_name
      ORDER BY b.building_name, r.room_code"
)->fetchAll();

$extraScripts = "<script>
    document.getElementById('closeRoomModal').addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        const n = parseInt(btn.getAttribute('data-upcoming'), 10);
        document.getElementById('closeRoomId').value = btn.getAttribute('data-room-id');
        document.getElementById('closeRoomLabel').textContent = btn.getAttribute('data-room-label');
        document.getElementById('closeRoomReason').value = '';
        const warn = document.getElementById('closeRoomWarn');
        warn.className = n > 0 ? 'alert alert-warning py-2 small mb-0 mt-3' : 'alert alert-light py-2 small mb-0 mt-3';
        warn.textContent = n > 0
            ? 'This room has ' + n + ' upcoming booking' + (n === 1 ? '' : 's') + '. ' + (n === 1 ? 'It' : 'They') + ' will be cancelled now, and the requesters will see this reason.'
            : 'This room has no upcoming bookings, so nothing will be cancelled.';
    });
    document.getElementById('closeRoomModal').addEventListener('shown.bs.modal', function () {
        document.getElementById('closeRoomReason').focus();
    });
</script>";

$pageTitle = 'Manage Rooms';
$active    = 'manage';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Manage Rooms</h1>
        <p>Add and edit rooms, assign facilities, and close rooms that can't be used for now (with a reason).</p>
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
            <tr class="<?= $r['is_active'] ? '' : 'table-light' ?>">
                <td><strong><?= h($r['room_code']) ?></strong></td>
                <td><?= h($r['room_name']) ?><div class="muted-small"><?= (int) $r['booking_count'] ?> bookings<?= $r['upcoming_count'] ? ', ' . (int) $r['upcoming_count'] . ' upcoming' : '' ?></div></td>
                <td><?= h($r['room_type']) ?></td>
                <td><?= h($r['building_name']) ?></td>
                <td class="text-center"><?= (int) $r['floor'] ?></td>
                <td class="text-center"><?= (int) $r['capacity'] ?></td>
                <td style="max-width:240px"><?php foreach (array_filter(explode('|', (string) $r['facilities'])) as $f): ?><span class="facility-chip"><?= h($f) ?></span><?php endforeach; ?></td>
                <td style="max-width:220px">
                    <?php if ($r['is_active']): ?>
                        <span class="badge bg-success-subtle text-success-emphasis">Active</span>
                    <?php else: ?>
                        <span class="badge bg-danger-subtle text-danger-emphasis">Closed</span>
                        <div class="muted-small mt-1"><?= h($r['inactive_reason']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                    <a class="btn btn-sm btn-outline-primary" href="<?= h(url('admin/room_form.php') . '?id=' . (int) $r['room_id']) ?>"><i class="bi bi-pencil"></i> Edit</a>
                    <?php if ($r['is_active']): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                data-bs-toggle="modal" data-bs-target="#closeRoomModal"
                                data-room-id="<?= (int) $r['room_id'] ?>"
                                data-room-label="<?= h($r['room_code'] . ' · ' . $r['room_name']) ?>"
                                data-upcoming="<?= (int) $r['upcoming_count'] ?>">
                            <i class="bi bi-slash-circle"></i> Deactivate</button>
                    <?php else: ?>
                        <form method="post" class="d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="activate">
                            <input type="hidden" name="room_id" value="<?= (int) $r['room_id'] ?>">
                            <button class="btn btn-sm btn-outline-success"><i class="bi bi-check-circle"></i> Activate</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>

<div class="modal fade" id="closeRoomModal" tabindex="-1" aria-labelledby="closeRoomTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="deactivate">
            <input type="hidden" name="room_id" id="closeRoomId" value="">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="closeRoomTitle"><i class="bi bi-slash-circle text-danger me-1"></i> Deactivate room</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3 fw-semibold" id="closeRoomLabel"></p>
                <label class="form-label" for="closeRoomReason">Why is the room closed?</label>
                <textarea class="form-control" id="closeRoomReason" name="inactive_reason" rows="2"
                          minlength="5" maxlength="200" required placeholder="e.g. The AC is broken and is being repaired."></textarea>
                <div class="form-text">Requesters see this reason in the room search while the room is closed.</div>
                <div id="closeRoomWarn"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep it open</button>
                <button type="submit" class="btn btn-danger"><i class="bi bi-slash-circle me-1"></i> Deactivate room</button>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
