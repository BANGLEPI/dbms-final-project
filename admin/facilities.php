<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

$editId = (int) ($_GET['edit'] ?? 0);
$name   = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id     = (int) ($_POST['facility_id'] ?? 0);

    if ($action === 'delete') {
        try {
            $pdo->prepare('DELETE FROM facilities WHERE facility_id = ?')->execute([$id]);
            flash('success', 'Facility deleted.');
        } catch (PDOException $e) {
            // ON DELETE RESTRICT: a facility still assigned to a room cannot be deleted
            if ($e->errorInfo[1] != 1451) throw $e;
            flash('danger', 'This facility is still assigned to one or more rooms (ON DELETE RESTRICT). Remove it from those rooms first.');
        }
        redirect('admin/facilities.php');
    }

    $name = trim($_POST['facility_name'] ?? '');
    if ($name === '') {
        $errors[] = 'Facility name is required.';
    } else {
        try {
            if ($id) {
                $pdo->prepare('UPDATE facilities SET facility_name = ? WHERE facility_id = ?')->execute([$name, $id]);
            } else {
                $pdo->prepare('INSERT INTO facilities (facility_name) VALUES (?)')->execute([$name]);
            }
            flash('success', "Facility \"$name\" saved.");
            redirect('admin/facilities.php');
        } catch (PDOException $e) {
            if ($e->errorInfo[1] != 1062) throw $e;
            $errors[] = 'A facility with that name already exists.';
        }
    }
    $editId = $id;
} elseif ($editId) {
    $stmt = $pdo->prepare('SELECT facility_name FROM facilities WHERE facility_id = ?');
    $stmt->execute([$editId]);
    $name = (string) $stmt->fetchColumn();
}

$facilities = $pdo->query(
    "SELECT f.facility_id, f.facility_name,
            COUNT(rf.room_id) AS room_count,
            COALESCE(SUM(rf.quantity), 0) AS total_units,
            GROUP_CONCAT(r.room_code ORDER BY r.room_code SEPARATOR ', ') AS rooms
       FROM facilities f
       LEFT JOIN room_facilities rf ON rf.facility_id = f.facility_id
       LEFT JOIN rooms r            ON r.room_id = rf.room_id
      GROUP BY f.facility_id, f.facility_name
      ORDER BY f.facility_name"
)->fetchAll();

$pageTitle = 'Manage Facilities';
$active    = 'manage';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>Manage Facilities</h1><p>Equipment that can be assigned to rooms (assign them on the room edit page).</p></div>
    <a class="btn btn-outline-secondary" href="<?= h(url('admin/rooms.php')) ?>"><i class="bi bi-door-open me-1"></i> Rooms</a>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><?= $editId ? 'Edit facility' : 'Add a facility' ?></div>
            <div class="card-body">
                <?php if ($errors): ?><div class="alert alert-danger py-2 small"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="facility_id" value="<?= (int) $editId ?>">
                    <div class="mb-3">
                        <label class="form-label" for="facility_name">Facility name</label>
                        <input class="form-control" id="facility_name" name="facility_name" value="<?= h($name) ?>" required maxlength="100" placeholder="e.g. Document Camera">
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i> Save</button>
                    <?php if ($editId): ?><a class="btn btn-link" href="<?= h(url('admin/facilities.php')) ?>">Cancel</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card table-card">
            <div class="table-responsive"><table class="table table-hover">
                <thead><tr><th>Facility</th><th class="text-center">Rooms</th><th class="text-center">Units</th><th>Assigned to</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($facilities as $f): ?>
                    <tr>
                        <td><strong><?= h($f['facility_name']) ?></strong></td>
                        <td class="text-center"><?= (int) $f['room_count'] ?></td>
                        <td class="text-center"><?= (int) $f['total_units'] ?></td>
                        <td class="muted-small"><?= h($f['rooms'] ?? '-') ?></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="<?= h(url('admin/facilities.php') . '?edit=' . (int) $f['facility_id']) ?>"><i class="bi bi-pencil"></i> Edit</a>
                            <form method="post" class="d-inline" onsubmit="return confirm('Delete this facility?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="facility_id" value="<?= (int) $f['facility_id'] ?>">
                                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
