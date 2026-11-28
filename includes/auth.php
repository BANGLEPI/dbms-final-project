<?php
/**
 * Session handling and role checks.
 * Every page starts with:  require_once __DIR__ . '/../includes/auth.php';
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/booking.php';

// Two separate sessions, one per area, each with its own cookie:
//   pages in admin/    -> cookie RB_ADMIN (administrator login)
//   all other pages    -> cookie RB_USER  (requester login)
// This lets an administrator and a requester be logged in at the same time
// in the same browser (e.g. in two tabs) without one replacing the other.
define('IS_ADMIN_AREA', basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'admin');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name(IS_ADMIN_AREA ? 'RB_ADMIN' : 'RB_USER');
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

/**
 * The logged-in user, re-read from the database on every request so that a
 * role change made by an administrator takes effect immediately.
 */
function current_user(): ?array
{
    global $pdo;
    static $user = false;

    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $stmt = $pdo->prepare(
                'SELECT u.user_id, u.full_name, u.email, u.campus_id, r.role_name, d.department_name
                   FROM users u
                   JOIN roles r       ON r.role_id = u.role_id
                   JOIN departments d ON d.department_id = u.department_id
                  WHERE u.user_id = ?'
            );
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
        }
    }
    return $user;
}

/** Redirect to the login page if nobody is logged in. */
function require_login(string $loginPage = 'login.php'): array
{
    $user = current_user();
    if (!$user) {
        flash('warning', 'Please log in first.');
        redirect($loginPage);
    }
    return $user;
}

/** Only allow users with the given role; others are sent to their own dashboard. */
function require_role(string $role): array
{
    // Admin pages send logged-out visitors to the administrator login
    $user = require_login($role === 'Administrator' ? 'admin/login.php' : 'login.php');
    if ($user['role_name'] !== $role) {
        flash('danger', 'You do not have permission to open that page.');
        redirect(home_for($user));
    }
    return $user;
}

/** Dashboard path for a user's role. */
function home_for(array $user): string
{
    return $user['role_name'] === 'Administrator' ? 'admin/dashboard.php' : 'requester/dashboard.php';
}

/** Log out of the current area only (the other area's session is left alone). */
function logout_and_redirect(): void
{
    $loginPage = IS_ADMIN_AREA ? 'admin/login.php' : 'login.php';

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();

    session_start();                // fresh session, only to carry the flash message
    flash('info', 'You have been logged out.');
    redirect($loginPage);
}
