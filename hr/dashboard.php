<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_any_role(['is_hr','is_schedule_officer']);

$counts = [];
$counts['queue'] = $conn->query("SELECT COUNT(*) c FROM leave_requests WHERE current_stage='hr_processing' AND status IN ('approved','rejected')")->fetch_assoc()['c'];
$counts['employees'] = $conn->query("SELECT COUNT(*) c FROM users WHERE status != 'disabled'")->fetch_assoc()['c'];
$counts['pending_onboarding'] = $conn->query("SELECT COUNT(*) c FROM users WHERE onboarded = 0 AND is_admin = 0")->fetch_assoc()['c'];
$counts['letters_issued'] = $conn->query("SELECT COUNT(*) c FROM leave_letters")->fetch_assoc()['c'];

$pageTitle = 'HR Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">HR Dashboard</h4>
<div class="row">
  <div class="col-md-3 mb-3"><div class="card p-3"><div class="text-muted small">Awaiting Letter Processing</div><div class="fs-3 fw-bold"><?= $counts['queue'] ?></div><a href="<?= BASE_URL ?>/hr/scheduleofficerqueue.php">Open queue →</a></div></div>
  <div class="col-md-3 mb-3"><div class="card p-3"><div class="text-muted small">Total Staff</div><div class="fs-3 fw-bold"><?= $counts['employees'] ?></div><a href="<?= BASE_URL ?>/hr/employeelist.php">View list →</a></div></div>
  <div class="col-md-3 mb-3"><div class="card p-3"><div class="text-muted small">Not Yet Onboarded</div><div class="fs-3 fw-bold"><?= $counts['pending_onboarding'] ?></div></div></div>
  <div class="col-md-3 mb-3"><div class="card p-3"><div class="text-muted small">Letters Issued (all time)</div><div class="fs-3 fw-bold"><?= $counts['letters_issued'] ?></div></div></div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
