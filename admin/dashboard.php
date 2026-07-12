<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_admin');

$counts = [];
$counts['users'] = $conn->query("SELECT COUNT(*) c FROM users")->fetch_assoc()['c'];
$counts['pending_approvals'] = $conn->query("SELECT COUNT(*) c FROM leave_approvals WHERE decision='pending'")->fetch_assoc()['c'];
$counts['hr_queue'] = $conn->query("SELECT COUNT(*) c FROM leave_requests WHERE current_stage='hr_processing' AND status IN ('approved','rejected')")->fetch_assoc()['c'];
$counts['letters'] = $conn->query("SELECT COUNT(*) c FROM leave_letters")->fetch_assoc()['c'];

$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Admin Dashboard</h4>
<div class="row mb-4">
  <div class="col-md-3 mb-3"><div class="card p-3"><div class="text-muted small">Total Users</div><div class="fs-3 fw-bold"><?= $counts['users'] ?></div></div></div>
  <div class="col-md-3 mb-3"><div class="card p-3"><div class="text-muted small">Pending Approvals (all stages)</div><div class="fs-3 fw-bold"><?= $counts['pending_approvals'] ?></div><a href="<?= BASE_URL ?>/admin/overrideapproval.php">Review →</a></div></div>
  <div class="col-md-3 mb-3"><div class="card p-3"><div class="text-muted small">HR Letter Queue</div><div class="fs-3 fw-bold"><?= $counts['hr_queue'] ?></div><a href="<?= BASE_URL ?>/hr/scheduleofficerqueue.php">Process →</a></div></div>
  <div class="col-md-3 mb-3"><div class="card p-3"><div class="text-muted small">Letters Issued</div><div class="fs-3 fw-bold"><?= $counts['letters'] ?></div></div></div>
</div>
<div class="card p-3">
  <h6>Quick Links</h6>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/admin/manageusers.php">Manage Users</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/admin/managegrades.php">Manage Grades</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/admin/managedirectorates.php">Manage Directorates</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/admin/manageleavetypes.php">Manage Leave Types</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/admin/overrideapproval.php">Override Approvals</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/admin/auditlog.php">Audit Log</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/admin/reports.php">Reports</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/hr/bulkupload.php">Bulk Upload Staff</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/hr/letterconfig.php">Letter Templates</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/hr/entitlements.php">Leave Entitlements</a>
    <a class="btn btn-outline-primary btn-sm" href="<?= BASE_URL ?>/hr/carryforward.php">Carry-Forward Days</a>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
