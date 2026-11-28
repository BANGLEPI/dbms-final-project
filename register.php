<?php
require_once __DIR__ . '/includes/auth.php';

if ($u = current_user()) {
    redirect(home_for($u));
}

$departments = $pdo->query('SELECT department_id, department_name FROM departments ORDER BY department_name')->fetchAll();

$form   = ['full_name' => '', 'campus_id' => '', 'email' => '', 'department_id' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($form as $k => $_) {
        $form[$k] = trim($_POST[$k] ?? '');
    }
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    if ($form['full_name'] === '' || mb_strlen($form['full_name']) > 100) $errors[] = 'Full name is required (max 100 characters).';
    if (!preg_match('/^[A-Za-z0-9]{4,20}$/', $form['campus_id']))           $errors[] = 'Campus ID must be 4–20 letters or digits.';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL))                 $errors[] = 'Please enter a valid email address.';
    if (!in_array((int) $form['department_id'], array_map('intval', array_column($departments, 'department_id')), true)) {
        $errors[] = 'Please choose your department.';
    }
    if (strlen($password) < 8)  $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm) $errors[] = 'The two passwords do not match.';

    if (!$errors) {
        // UNIQUE(email) and UNIQUE(campus_id) are enforced by the database;
        // check first so we can show a friendly message.
        $stmt = $pdo->prepare('SELECT email, campus_id FROM users WHERE email = ? OR campus_id = ?');
        $stmt->execute([$form['email'], $form['campus_id']]);
        foreach ($stmt->fetchAll() as $dup) {
            if (strcasecmp($dup['email'], $form['email']) === 0) $errors[] = 'That email is already registered.';
            if (strcasecmp($dup['campus_id'], $form['campus_id']) === 0) $errors[] = 'That campus ID is already registered.';
        }
    }

    if (!$errors) {
        // New accounts always get the 'Requester' role.
        $stmt = $pdo->prepare(
            "INSERT INTO users (role_id, department_id, campus_id, full_name, email, password_hash)
             SELECT role_id, ?, ?, ?, ?, ? FROM roles WHERE role_name = 'Requester'"
        );
        $stmt->execute([
            (int) $form['department_id'],
            $form['campus_id'],
            $form['full_name'],
            $form['email'],
            password_hash($password, PASSWORD_DEFAULT),
        ]);
        flash('success', 'Account created. You can now log in.');
        redirect('login.php');
    }
}

$pageTitle = 'Register';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
    <div class="card auth-card wide">
        <div class="card-body p-4 p-md-5">
            <div class="auth-brand"><i class="bi bi-person-plus"></i></div>
            <h1 class="h4 text-center fw-bold mb-1" style="color:var(--app-navy)">Create a requester account</h1>
            <p class="text-center text-muted mb-4">Students and staff can request rooms after registering</p>

            <?php if ($errors): ?>
                <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">
                    <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
                </ul></div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label" for="full_name">Full name</label>
                        <input class="form-control" id="full_name" name="full_name" value="<?= h($form['full_name']) ?>" required maxlength="100">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="campus_id">Campus ID</label>
                        <input class="form-control" id="campus_id" name="campus_id" value="<?= h($form['campus_id']) ?>" required maxlength="20" placeholder="e.g. 2024010123">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="email">Email</label>
                        <input class="form-control" type="email" id="email" name="email" value="<?= h($form['email']) ?>" required maxlength="150">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="department_id">Department</label>
                        <select class="form-select" id="department_id" name="department_id" required>
                            <option value="">Choose…</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int) $d['department_id'] ?>" <?= (string) $d['department_id'] === $form['department_id'] ? 'selected' : '' ?>>
                                    <?= h($d['department_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password">Password</label>
                        <input class="form-control" type="password" id="password" name="password" required minlength="8">
                        <div class="form-text">At least 8 characters.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password_confirm">Confirm password</label>
                        <input class="form-control" type="password" id="password_confirm" name="password_confirm" required>
                    </div>
                </div>
                <button class="btn btn-primary w-100 mt-4" type="submit"><i class="bi bi-person-check me-1"></i> Create account</button>
            </form>
            <p class="text-center mt-3 mb-0 small">Already registered? <a href="<?= h(url('login.php')) ?>">Log in</a></p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
