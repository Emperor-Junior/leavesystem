<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_any_role(['is_hr','is_schedule_officer']);
$u = current_user();
$requestId = (int)($_GET['id'] ?? $_POST['request_id'] ?? 0);

$stmt = $conn->prepare("SELECT lr.*, lt.name AS leave_type_name, emp.full_name AS employee_name, emp.department, emp.staff_no,
                         ro.full_name AS relief_name
                         FROM leave_requests lr
                         JOIN leave_types lt ON lt.id = lr.leave_type_id
                         JOIN users emp ON emp.id = lr.user_id
                         LEFT JOIN users ro ON ro.id = lr.relief_officer_id
                         WHERE lr.id = ?");
$stmt->bind_param('i', $requestId);
$stmt->execute();
$req = $stmt->get_result()->fetch_assoc();

if (!$req) { die('Request not found.'); }
if ($req['current_stage'] !== 'hr_processing' || !in_array($req['status'], ['approved','rejected'], true)) {
    die('This request is not ready for letter processing.');
}

// Already processed?
$stmt = $conn->prepare("SELECT * FROM leave_letters WHERE leave_request_id = ?");
$stmt->bind_param('i', $requestId);
$stmt->execute();
$existingLetter = $stmt->get_result()->fetch_assoc();

$letterType = $req['status'] === 'approved' ? 'approved' : 'rejected';
$reliefName = $req['relief_name'] ?? $req['relief_officer_name'] ?? 'N/A';

$placeholders = [
    'employee_name' => $req['employee_name'],
    'staff_no' => $req['staff_no'],
    'department' => $req['department'],
    'leave_type' => $req['leave_type_name'],
    'start_date' => date('d M Y', strtotime($req['start_date'])),
    'end_date' => date('d M Y', strtotime($req['end_date'])),
    'total_days' => $req['total_days'],
    'relief_officer_name' => $reliefName,
    'issue_date' => date('d M Y'),
    'hr_officer_name' => $u['full_name'],
];

$error = null;
$prefilledBody = null;

if (!$existingLetter) {
    $template = get_active_letter_template($conn, $letterType);
    $prefilledBody = $template
        ? strtr($template['body'], array_combine(
            array_map(fn($k) => '{{' . $k . '}}', array_keys($placeholders)), $placeholders
          ))
        : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$existingLetter) {
    verify_csrf();
    $body = $_POST['letter_body'] ?? '';
    if (trim($body) === '') {
        $error = 'Letter body cannot be empty.';
    } else {
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO leave_letters (leave_request_id, letter_type, processed_by, letter_body) VALUES (?,?,?,?)");
            $stmt->bind_param('isis', $requestId, $letterType, $u['id'], $body);
            $stmt->execute();

            $stmt = $conn->prepare("UPDATE leave_requests SET current_stage='completed' WHERE id=?");
            $stmt->bind_param('i', $requestId);
            $stmt->execute();

            // Deduct balance only when the outcome is an approval
            if ($letterType === 'approved') {
                $year = date('Y', strtotime($req['start_date']));
                $stmt = $conn->prepare("UPDATE leave_balances SET days_used = days_used + ? WHERE user_id=? AND leave_type_id=? AND year=?");
                $stmt->bind_param('diii', $req['total_days'], $req['user_id'], $req['leave_type_id'], $year);
                $stmt->execute();
            }

            $conn->commit();
            notify_user($conn, $req['user_id'], "Your leave letter has been issued. You can download it from your dashboard.", BASE_URL . '/employee/viewletter.php?id=' . $requestId);
            log_audit($conn, $u['id'], 'issued leave letter', 'leave_requests', $requestId, "Type: $letterType");
            flash_set('Letter issued successfully.');
            redirect('/employee/viewletter.php?id=' . $requestId);
        } catch (Exception $e) {
            $conn->rollback();
            $error = 'Failed to issue letter: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Process Leave Letter';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Process Leave Request — <?= h($req['employee_name']) ?></h4>
<div class="row">
  <div class="col-md-4">
    <div class="card p-3 mb-3">
      <p class="small mb-1"><strong>Leave Type:</strong> <?= h($req['leave_type_name']) ?></p>
      <p class="small mb-1"><strong>Dates:</strong> <?= h($req['start_date']) ?> → <?= h($req['end_date']) ?> (<?= h($req['total_days']) ?> days)</p>
      <p class="small mb-1"><strong>Outcome:</strong> <span class="badge bg-<?= $letterType==='approved'?'success':'danger' ?>"><?= h(ucfirst($letterType)) ?></span></p>
      <p class="small mb-0"><strong>Relief Officer:</strong> <?= h($reliefName) ?></p>
    </div>
  </div>
  <div class="col-md-8">
    <div class="card p-3">
      <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
      <?php if ($existingLetter): ?>
        <p class="text-muted">This letter has already been issued.</p>
        <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>/employee/viewletter.php?id=<?= $requestId ?>">View Letter</a>
      <?php else: ?>
        <form method="post">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label">Letter Body (edit as needed before issuing)</label>
            <textarea name="letter_body" class="form-control" rows="16"><?= h($prefilledBody) ?></textarea>
          </div>
          <button class="btn btn-success" type="submit">Issue Letter</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
