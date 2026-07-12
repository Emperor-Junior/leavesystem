<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Change this if the app lives in a different folder / domain root.
define('BASE_URL', '/leavesystem');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';
