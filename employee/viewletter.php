<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
$u = current_user();
$requestId = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT lr.*, lt.name AS leave_type_name, emp.full_name AS employee_name, emp.department, emp.staff_no,
                         ro.full_name AS relief_name, ll.letter_body, ll.letter_type, ll.issued_at, hrUser.full_name AS issued_by_name
                         FROM leave_requests lr
                         JOIN leave_types lt ON lt.id = lr.leave_type_id
                         JOIN users emp ON emp.id = lr.user_id
                         LEFT JOIN users ro ON ro.id = lr.relief_officer_id
                         JOIN leave_letters ll ON ll.leave_request_id = lr.id
                         LEFT JOIN users hrUser ON hrUser.id = ll.processed_by
                         WHERE lr.id = ?");
$stmt->bind_param('i', $requestId);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();

if (!$data) { die('Letter not found.'); }

$isOwner = ($data['user_id'] == $u['id']);
$isStaff = has_role('is_hr') || has_role('is_schedule_officer') || has_role('is_admin');
if (!$isOwner && !$isStaff) {
    http_response_code(403);
    die('Access denied.');
}

$pageTitle = 'Leave Letter';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="mb-3 no-print">
  <button class="btn btn-primary btn-sm" onclick="window.print()">Print / Save as PDF</button>
  <a class="btn btn-outline-secondary btn-sm" href="javascript:history.back()">Back</a>
</div>
<div class="letter-sheet">
  <div class="letterhead">
    <h5 class="mb-0">[Organisation Letterhead]</h5>
    <div class="text-muted small">Human Resources Directorate</div>
  </div>
  <p><strong>Letter Type:</strong> <?= h(ucfirst($data['letter_type'])) ?> &nbsp; | &nbsp; <strong>Issued:</strong> <?= h(date('d M Y', strtotime($data['issued_at']))) ?></p>
  <div class="letter-body"><?= h($data['letter_body']) ?></div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
