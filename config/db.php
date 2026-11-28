<?php
/**
 * Database connection (PDO).
 * Default XAMPP credentials: user "root", empty password.
 */

// Local time zone of the campus. PHP and MySQL must agree on "now" for the
// time-based rules (cancel before start, auto-complete, no past bookings).
const APP_TIMEZONE = 'Asia/Jakarta';

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'campus_room_booking';
const DB_USER = 'root';
const DB_PASS = '';

date_default_timezone_set(APP_TIMEZONE);

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // throw on every SQL error
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,                  // real server-side prepared statements
        ]
    );
    // Make MySQL's NOW()/CURDATE() use the same offset as PHP's date().
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
    http_response_code(500);
    exit('<h3 style="font-family:sans-serif">Database connection failed</h3>'
        . '<p style="font-family:sans-serif">Start MySQL in XAMPP and import <code>database/schema.sql</code> '
        . 'and <code>database/seed.sql</code> in phpMyAdmin.</p>'
        . '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>');
}
