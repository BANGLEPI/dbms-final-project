<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

$editId = (int) ($_GET['edit'] ?? 0);
$form   = ['building_name' => '', 'location' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id     = (int) ($_POST['building_id'] ?? 0);

    if ($action === 'delete') {
        try {
            $pdo->prepare('DELETE FROM buildings WHERE building_id = ?')->execute([$id]);
            flash('success', 'Building deleted.');
        } catch (PDOException $e) {
            // 1451 = foreign key violation: ON DELETE RESTRICT protects buildings that still have rooms
            if ($e->errorInfo[1] != 1451) throw $e;
            flash('danger', 'This building still has rooms, so it cannot be deleted (ON DELETE RESTRICT). Move or remove its rooms first.');
        }
        redirect('admin/buildings.php');
    }

    $form = ['building_name' => trim($_POST['building_name'] ?? ''), 'location' => trim($_POST['location'] ?? '')];
    if ($form['building_name'] === '') $errors[] = 'Building name is required.';
    if ($form['location'] === '')      $errors[] = 'Location is required.';

    if (!$errors) {
        try {
            if ($id) {
                $pdo->prepare('UPDATE buildings SET building_name = ?, location = ? WHERE building_id = ?')
                    ->execute([$form['building_name'], $form['location'], $id]);
            } else {
                $pdo->prepare('INSERT INTO buildings (building_name, location) VALUES (?, ?)')
                    ->execute([$form['building_name'], $form['location']]);
            }
            flash('success', "Building \"{$form['building_name']}\" saved.");
            redirect('admin/buildings.php');
        } catch (PDOException $e) {
            if ($e->errorInfo[1] != 1062) throw $e;
            $errors[] = 'A building with that name already exists.';
        }
    }
    $editId = $id;
} elseif ($editId) {
    $stmt = $pdo->prepare('SELECT building_name, location FROM buildings WHERE building_id = ?');
    $stmt->execute([$editId]);
    $form = $stmt->fetch() ?: $form;
}

$buildings = $pdo->query(
    'SELECT b.building_id, b.building_name, b.location,
            COUNT(r.room_id) AS room_count, COALESCE(SUM(r.is_active), 0) AS active_rooms, COALESCE(SUM(r.capacity), 0) AS total_seats
       FROM buildings b
       LEFT JOIN rooms r ON r.building_id = b.building_id
      GROUP BY b.building_id, b.building_name, b.location
      ORDER BY b.building_name'
)->fetchAll();

$pageTitle = 'Manage Buildings';
$active    = 'manage';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>Manage Buildings</h1><p>Buildings group rooms by location. A building that still has rooms cannot be deleted.</p></div>
    <a class="btn btn-outline-secondary" href="<?= h(url('admin/rooms.php')) ?>"><i class="bi bi-door-open me-1"></i> Rooms</a>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><?= $editId ? 'Edit building' : 'Add a building' ?></div>
            <div class="card-body">
                <?php if ($errors): ?><div class="alert alert-danger py-2 small"><?= implode('<br>', array_map('h', $errors)) ?></div><?php endif; ?>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="building_id" value="<?= (int) $editId ?>">
                    <div class="mb-3">
                        <label class="form-label" for="building_name">Building name</label>
                        <input class="form-control" id="building_name" name="building_name" value="<?= h($form['building_name']) ?>" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="location">Location</label>
                        <input class="form-control" id="location" name="location" value="<?= h($form['location']) ?>" required maxlength="150">
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i> Save</button>
                    <?php if ($editId): ?><a class="btn btn-link" href="<?= h(url('admin/buildings.php')) ?>">Cancel</a><?php endif; ?>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card table-card">
            <div class="table-responsive"><table class="table table-hover">
                <thead><tr><th>Building</th><th>Location</th><th class="text-center">Rooms</th><th class="text-center">Active</th><th class="text-center">Seats</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($buildings as $b): ?>
                    <tr>
                        <td><strong><?= h($b['building_name']) ?></strong></td>
                        <td><?= h($b['location']) ?></td>
                        <td class="text-center"><?= (int) $b['room_count'] ?></td>
                        <td class="text-center"><?= (int) $b['active_rooms'] ?></td>
                        <td class="text-center"><?= (int) $b['total_seats'] ?></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="<?= h(url('admin/buildings.php') . '?edit=' . (int) $b['building_id']) ?>"><i class="bi bi-pencil"></i> Edit</a>
                            <form method="post" class="d-inline" onsubmit="return confirm('Delete this building?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="building_id" value="<?= (int) $b['building_id'] ?>">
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
