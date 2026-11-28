<?php
/**
 * Page header + role-based navbar.
 * Set $pageTitle and $active (nav key) before including this file.
 */
$user      = current_user();
$pageTitle = $pageTitle ?? 'Campus Room Booking';
$active    = $active ?? '';

$nav = [];
if ($user && $user['role_name'] === 'Administrator') {
    $nav = [
        'dashboard' => ['admin/dashboard.php',  'speedometer2',   'Dashboard'],
        'bookings'  => ['admin/bookings.php',   'journal-text',   'Bookings'],
        'schedule'  => ['admin/schedule.php',   'calendar3',      'Room Schedule'],
        'manage'    => [null,                   'building-gear',  'Manage', [
            ['admin/rooms.php',      'door-open',  'Rooms'],
            ['admin/buildings.php',  'buildings',  'Buildings'],
            ['admin/facilities.php', 'easel',      'Facilities'],
        ]],
        'users'     => ['admin/users.php',      'people',         'Users'],
        'reports'   => ['admin/reports.php',    'bar-chart-line', 'Reports'],
    ];
} elseif ($user) {
    $nav = [
        'dashboard' => ['requester/dashboard.php',   'house',      'Dashboard'],
        'find'      => ['requester/find_room.php',   'search',     'Find a Room'],
        'mine'      => ['requester/my_bookings.php', 'list-check', 'My Bookings'],
    ];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> · Campus Room Booking</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= h(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<?php if ($user): ?>
<nav class="navbar navbar-expand-lg navbar-dark app-navbar">
    <div class="container-xl">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= h(url(home_for($user))) ?>">
            <span class="brand-mark"><i class="bi bi-calendar2-check"></i></span>
            <span>Campus Room Booking</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto ms-lg-3">
                <?php foreach ($nav as $key => $item): ?>
                    <?php if (isset($item[3])): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle <?= $active === $key ? 'active' : '' ?>" href="#"
                               role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-<?= h($item[1]) ?>"></i> <?= h($item[2]) ?>
                            </a>
                            <ul class="dropdown-menu">
                                <?php foreach ($item[3] as $sub): ?>
                                    <li><a class="dropdown-item" href="<?= h(url($sub[0])) ?>">
                                        <i class="bi bi-<?= h($sub[1]) ?> me-2"></i><?= h($sub[2]) ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $active === $key ? 'active' : '' ?>" href="<?= h(url($item[0])) ?>">
                                <i class="bi bi-<?= h($item[1]) ?>"></i> <?= h($item[2]) ?>
                            </a>
                        </li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
            <div class="d-flex align-items-center gap-3">
                <div class="text-end lh-sm d-none d-lg-block user-box">
                    <div class="text-white fw-semibold small"><?= h($user['full_name']) ?></div>
                    <div class="text-white-50" style="font-size:.75rem"><?= h($user['role_name']) ?></div>
                </div>
                <a class="btn btn-sm btn-outline-light" href="<?= h(url(IS_ADMIN_AREA ? 'admin/logout.php' : 'logout.php')) ?>">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </a>
            </div>
        </div>
    </div>
</nav>
<?php endif; ?>
<main class="container-xl py-4">
    <?= render_flashes() ?>
