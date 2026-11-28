<?php
// Logs out the administrator session only; a requester logged in in another tab stays logged in.
require_once __DIR__ . '/../includes/auth.php';
logout_and_redirect();
