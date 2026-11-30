<?php
/**
 * Small helper functions shared by every page.
 */

/** Escape output for HTML (use on EVERY value printed into a page). */
function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** URL path of the app folder, e.g. "/FINAL%20DBMS/roombooking". */
function base_url(): string
{
    static $base = null;
    if ($base === null) {
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
        $appRoot = realpath(__DIR__ . '/..');
        $rel = ($docRoot !== '' && str_starts_with($appRoot, $docRoot))
            ? str_replace('\\', '/', substr($appRoot, strlen($docRoot)))
            : '';
        $base = implode('/', array_map('rawurlencode', explode('/', $rel)));
    }
    return $base;
}

/** Build a link to a page inside the app, e.g. url('admin/rooms.php'). */
function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/* ---------------- CSRF protection ---------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

/** Call at the top of every POST handler. */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Invalid or expired form token. Please go back, reload the page and try again.');
    }
}

/* ---------------- Flash messages (one-time alerts) ---------------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function render_flashes(): string
{
    $html = '';
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $icon = match ($f['type']) {
            'success' => 'check-circle-fill',
            'danger'  => 'exclamation-octagon-fill',
            'warning' => 'exclamation-triangle-fill',
            default   => 'info-circle-fill',
        };
        $html .= '<div class="alert alert-' . h($f['type']) . ' alert-dismissible fade show d-flex align-items-start gap-2" role="alert">'
            . '<i class="bi bi-' . $icon . ' mt-1"></i><div>' . h($f['message']) . '</div>'
            . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

/* ---------------- Formatting ---------------- */

function status_badge(string $status): string
{
    $class = match ($status) {
        'Booked'    => 'text-bg-success',
        'Cancelled' => 'text-bg-secondary',
        'Completed' => 'text-bg-info',
        default     => 'text-bg-light',
    };
    return '<span class="badge rounded-pill status-badge ' . $class . '">' . h($status) . '</span>';
}

/** '13:00:00' -> '13:00' */
function fmt_time(string $time): string
{
    return substr($time, 0, 5);
}

/** '2026-11-25' -> 'Wed, 25 Nov 2026' */
function fmt_date(string $date): string
{
    return date('D, j M Y', strtotime($date));
}

function fmt_slot(array $b): string
{
    return fmt_time($b['start_time']) . '–' . fmt_time($b['end_time']);
}

/* ---------------- Booking rules ---------------- */

const OPEN_TIME  = '08:00';
const CLOSE_TIME = '17:00';

/** Half-hour time options between opening and closing time. */
function time_slots(): array
{
    $slots = [];
    for ($t = strtotime(OPEN_TIME); $t <= strtotime(CLOSE_TIME); $t += 1800) {
        $slots[] = date('H:i', $t);
    }
    return $slots;
}

/**
 * Rule 7: today or a future date, between 08:00 and 17:00, end after start,
 * and (for today) a start time that has not passed yet.
 * Returns an error message, or null when the slot is valid.
 */
function validate_slot(string $date, string $start, string $end): ?string
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        return 'Please choose a valid date.';
    }
    if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) {
        return 'Please choose a valid start and end time.';
    }
    if ($date < date('Y-m-d')) {
        return 'Bookings can only be made for today or a future date.';
    }
    if ($start < OPEN_TIME || $end > CLOSE_TIME) {
        return 'Rooms can only be booked between ' . OPEN_TIME . ' and ' . CLOSE_TIME . '.';
    }
    if ($end <= $start) {
        return 'The end time must be after the start time.';
    }
    if ($date === date('Y-m-d') && $start <= date('H:i')) {
        return 'That start time has already passed today.';
    }
    return null;
}

/**
 * Rule 6: Booked bookings whose end time has passed become 'Completed'.
 * Called when a dashboard (and a few list pages) load.
 */
function complete_past_bookings(PDO $pdo): int
{
    $stmt = $pdo->prepare(
        "UPDATE bookings
            SET status = 'Completed'
          WHERE status = 'Booked'
            AND TIMESTAMP(booking_date, end_time) <= NOW()"
    );
    $stmt->execute();
    return $stmt->rowCount();
}
