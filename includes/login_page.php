<?php
/**
 * Shared sign-in logic and form for the two login pages:
 *   login.php        -> Requesters only
 *   admin/login.php  -> Administrators only
 *
 * The including page sets $loginRole ('Requester' or 'Administrator') before
 * requiring this file. An account of the other role is refused with the same
 * generic message as a wrong password, so the form never reveals which emails exist.
 */
require_once __DIR__ . '/auth.php';

$isAdminLogin = $loginRole === 'Administrator';

if ($u = current_user()) {
    redirect(home_for($u));
}

$email = '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare(
        'SELECT u.user_id, u.password_hash, r.role_name
           FROM users u JOIN roles r ON r.role_id = u.role_id
          WHERE u.email = ? AND r.role_name = ?'
    );
    $stmt->execute([$email, $loginRole]);
    $row = $stmt->fetch();

    if ($row && password_verify($password, $row['password_hash'])) {
        session_regenerate_id(true);               // prevent session fixation
        $_SESSION['user_id'] = (int) $row['user_id'];
        redirect(home_for($row));
    }
    $error = 'Incorrect email or password.';
}

$pageTitle = $isAdminLogin ? 'Administrator Login' : 'Login';
require __DIR__ . '/header.php';
?>
<div class="auth-wrap">
    <div class="card auth-card<?= $isAdminLogin ? ' auth-admin' : '' ?>">
        <div class="card-body p-4 p-md-5">
            <?php if ($isAdminLogin): ?>
                <div class="auth-brand"><i class="bi bi-shield-lock"></i></div>
                <h1 class="h4 text-center fw-bold mb-1" style="color:var(--app-navy)">Administrator Login</h1>
                <p class="text-center text-muted mb-4">Staff access to manage bookings and rooms</p>
            <?php else: ?>
                <div class="auth-brand"><i class="bi bi-calendar2-check"></i></div>
                <h1 class="h4 text-center fw-bold mb-1" style="color:var(--app-navy)">Campus Room Booking</h1>
                <p class="text-center text-muted mb-4">Sign in to book study rooms and classrooms</p>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2"><i class="bi bi-exclamation-octagon-fill me-1"></i><?= h($error) ?></div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label" for="email"><?= $isAdminLogin ? 'Staff email' : 'Email' ?></label>
                    <input class="form-control" type="email" id="email" name="email" value="<?= h($email) ?>" required autofocus>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control" type="password" id="password" name="password" required>
                </div>
                <button class="btn <?= $isAdminLogin ? 'btn-dark' : 'btn-primary' ?> w-100" type="submit">
                    <i class="bi bi-box-arrow-in-right me-1"></i> <?= $isAdminLogin ? 'Log in as administrator' : 'Log in' ?></button>
            </form>

            <?php if ($isAdminLogin): ?>
                <p class="text-center mt-3 mb-3 small">Student or staff booking a room? <a href="<?= h(url('login.php')) ?>">Go to the user login</a></p>
                <div class="demo-box"><strong>Demo account</strong><br>admin@campus.test / admin123</div>
            <?php else: ?>
                <p class="text-center mt-3 mb-3 small">No account yet? <a href="<?= h(url('register.php')) ?>">Register as a requester</a></p>
                <div class="demo-box"><strong>Demo account</strong><br>andi.pratama@campus.test / password123</div>
                <p class="text-center mt-3 mb-0 small"><a class="text-muted" href="<?= h(url('admin/login.php')) ?>"><i class="bi bi-shield-lock me-1"></i>Administrator login</a></p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
