<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (is_logged_in()) {
    log_audit($conn, current_user()['id'], 'logout', 'users', current_user()['id'], null);
}
$_SESSION = [];
session_destroy();
header('Location: ' . BASE_URL . '/auth/login.php');
exit;
