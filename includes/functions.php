<?php
/** ---------- Output / redirect helpers ---------- */

function h($str) {
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect($path) {
    header('Location: ' . BASE_URL . $path);
    exit;
}

/** ---------- Auth / session helpers ---------- */

function current_user() {
    return $_SESSION['user'] ?? null;
}

function is_logged_in() {
    return isset($_SESSION['user']);
}

function require_login() {
    if (!is_logged_in()) {
        redirect('/auth/login.php');
    }
}

// $flag e.g. 'is_admin', 'is_hr', 'is_supervisor', 'is_director', 'is_chief_director',
// 'is_head_of_service', 'is_schedule_officer'
function has_role($flag) {
    $u = current_user();
    if (!$u) return false;
    return !empty($u[$flag]) || !empty($u['is_admin']); // admin can do everything
}

function require_role($flag) {
    require_login();
    if (!has_role($flag)) {
        http_response_code(403);
        die('Access denied. You do not have permission to view this page.');
    }
    require_onboarded();
}

function require_any_role(array $flags) {
    require_login();
    $ok = false;
    foreach ($flags as $f) {
        if (has_role($f)) { $ok = true; break; }
    }
    if (!$ok) {
        http_response_code(403);
        die('Access denied. You do not have permission to view this page.');
    }
    require_onboarded();
}

// Admin/HR/approver accounts are allowed to skip onboarding themselves if already flagged active;
// this only forces the ordinary employee onboarding flow.
function require_onboarded() {
    $u = current_user();
    if ($u && empty($u['onboarded']) && empty($u['is_admin'])) {
        redirect('/onboarding/completeprofile.php');
    }
}

function refresh_session_user($conn) {
    $u = current_user();
    if (!$u) return;
    $stmt = $conn->prepare("SELECT u.*, g.grade_name, g.staff_category, g.stage1_role, g.stage2_role
                             FROM users u LEFT JOIN grades g ON g.id = u.grade_id
                             WHERE u.id = ?");
    $stmt->bind_param('i', $u['id']);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
        unset($row['password_hash']);
        $_SESSION['user'] = $row;
    }
}

/** ---------- CSRF ---------- */

function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function verify_csrf() {
    $token = $_POST['csrf'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(400);
        die('Invalid or expired form submission (CSRF check failed). Go back and try again.');
    }
}

/** ---------- Notifications ---------- */

function notify_user($conn, $userId, $message, $link = null) {
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)");
    $stmt->bind_param('iss', $userId, $message, $link);
    $stmt->execute();
}

function notify_role($conn, $flagColumn, $message, $link = null) {
    $allowed = ['is_admin','is_hr','is_schedule_officer','is_supervisor','is_director','is_chief_director','is_head_of_service'];
    if (!in_array($flagColumn, $allowed, true)) return;
    $sql = "SELECT id FROM users WHERE $flagColumn = 1 AND status = 'active'";
    $res = $conn->query($sql);
    while ($row = $res->fetch_assoc()) {
        notify_user($conn, $row['id'], $message, $link);
    }
}

function unread_notification_count($conn, $userId) {
    $stmt = $conn->prepare("SELECT COUNT(*) c FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    return (int)$stmt->get_result()->fetch_assoc()['c'];
}

/** ---------- Audit log ---------- */

function log_audit($conn, $actorId, $action, $table = null, $targetId = null, $details = null) {
    $stmt = $conn->prepare("INSERT INTO audit_log (actor_id, action, target_table, target_id, details) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('issis', $actorId, $action, $table, $targetId, $details);
    $stmt->execute();
}

/** ---------- Leave day calculation ---------- */

// Counts Mon-Fri inclusive between two dates (simple working-day calculation; holidays not excluded in MVP)
function calculate_working_days($start, $end) {
    $startTs = strtotime($start);
    $endTs = strtotime($end);
    if ($startTs === false || $endTs === false || $endTs < $startTs) return 0;
    $days = 0;
    for ($ts = $startTs; $ts <= $endTs; $ts += 86400) {
        $dow = (int)date('N', $ts); // 1=Mon .. 7=Sun
        if ($dow < 6) $days++;
    }
    return $days;
}

/** ---------- Grades / routing ---------- */

function role_label($role) {
    $map = [
        'supervisor' => 'Supervisor',
        'director' => 'Director',
        'chief_director' => 'Chief Director',
        'head_of_service' => 'Head of the Civil Service',
        'none' => 'N/A',
    ];
    return $map[$role] ?? $role;
}

function role_flag_column($role) {
    $map = [
        'supervisor' => 'is_supervisor',
        'director' => 'is_director',
        'chief_director' => 'is_chief_director',
        'head_of_service' => 'is_head_of_service',
    ];
    return $map[$role] ?? null;
}

/** ---------- Letter templates ---------- */

function get_active_letter_template($conn, $type) {
    $stmt = $conn->prepare("SELECT * FROM letter_templates WHERE template_type = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('s', $type);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function fill_letter_placeholders($body, array $placeholders) {
    foreach ($placeholders as $key => $value) {
        $body = str_replace('{{' . $key . '}}', h($value), $body);
    }
    return $body;
}

/** ---------- Misc ---------- */

function flash_set($message, $type = 'success') {
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function flash_get() {
    if (empty($_SESSION['flash'])) return null;
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}
