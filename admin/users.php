<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_role('Administrator');

$roles = $pdo->query('SELECT role_id, role_name FROM roles ORDER BY role_id')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $targetId = (int) ($_POST['user_id'] ?? 0);
    $roleId   = (int) ($_POST['role_id'] ?? 0);

    if ($targetId === (int) $user['user_id']) {
        flash('warning', 'You cannot change your own role (this keeps at least one administrator).');
    } elseif (!in_array($roleId, array_map('intval', array_column($roles, 'role_id')), true)) {
        flash('danger', 'Unknown role.');
    } else {
        $stmt = $pdo->prepare('UPDATE users SET role_id = ? WHERE user_id = ?');
        $stmt->execute([$roleId, $targetId]);
        $stmt = $pdo->prepare('SELECT u.full_name, r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?');
        $stmt->execute([$targetId]);
        if ($u = $stmt->fetch()) {
            flash('success', "{$u['full_name']} is now " . (preg_match('/^[AEIOU]/i', $u['role_name']) ? 'an' : 'a') . " {$u['role_name']}.");
        }
    }
    redirect('admin/users.php' . (isset($_POST['q']) && $_POST['q'] !== '' ? '?q=' . urlencode($_POST['q']) : ''));
}

$q = trim($_GET['q'] ?? '');
$sql = "SELECT u.user_id, u.campus_id, u.full_name, u.email, u.created_at, u.role_id, r.role_name, d.department_name,
               COUNT(b.booking_id) AS booking_count
          FROM users u
          JOIN roles r       ON r.role_id = u.role_id
          JOIN departments d ON d.department_id = u.department_id
          LEFT JOIN bookings b ON b.user_id = u.user_id
         " . ($q !== '' ? 'WHERE u.full_name LIKE ? OR u.email LIKE ? OR u.campus_id LIKE ?' : '') . "
         GROUP BY u.user_id, u.campus_id, u.full_name, u.email, u.created_at, u.role_id, r.role_name, d.department_name
         ORDER BY r.role_name, u.full_name";
$stmt = $pdo->prepare($sql);
$stmt->execute($q !== '' ? array_fill(0, 3, "%$q%") : []);
$users = $stmt->fetchAll();

$pageTitle = 'User Management';
$active    = 'users';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>User Management</h1><p>All registered accounts. Change a user's role to grant or remove administrator access.</p></div>
    <form method="get" class="d-flex gap-2">
        <input class="form-control" name="q" value="<?= h($q) ?>" placeholder="Search name, email, campus ID" style="width:260px">
        <button class="btn btn-outline-primary"><i class="bi bi-search"></i></button>
    </form>
</div>

<div class="card table-card">
    <div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>Campus ID</th><th>Name</th><th>Email</th><th>Department</th><th class="text-center">Bookings</th><th>Joined</th><th>Role</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td class="text-muted"><?= h($u['campus_id']) ?></td>
                <td><strong><?= h($u['full_name']) ?></strong></td>
                <td><?= h($u['email']) ?></td>
                <td><?= h($u['department_name']) ?></td>
                <td class="text-center"><?= (int) $u['booking_count'] ?></td>
                <td class="muted-small"><?= h(date('j M Y', strtotime($u['created_at']))) ?></td>
                <td>
                    <?php if ((int) $u['user_id'] === (int) $user['user_id']): ?>
                        <span class="badge bg-primary-subtle text-primary-emphasis"><?= h($u['role_name']) ?> (you)</span>
                    <?php else: ?>
                        <form method="post" class="d-flex gap-1">
                            <?= csrf_field() ?>
                            <input type="hidden" name="user_id" value="<?= (int) $u['user_id'] ?>">
                            <input type="hidden" name="q" value="<?= h($q) ?>">
                            <select class="form-select form-select-sm" name="role_id" style="width:140px">
                                <?php foreach ($roles as $r): ?>
                                    <option value="<?= (int) $r['role_id'] ?>" <?= (int) $r['role_id'] === (int) $u['role_id'] ? 'selected' : '' ?>><?= h($r['role_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-sm btn-outline-primary">Save</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
