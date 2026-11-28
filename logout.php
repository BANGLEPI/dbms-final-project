<?php
// Logs out the requester session. Administrators log out via admin/logout.php.
require_once __DIR__ . '/includes/auth.php';
logout_and_redirect();
