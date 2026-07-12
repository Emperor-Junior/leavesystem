<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
require_onboarded();
$u = current_user();
$year = date('Y');

// Balances for current year (auto-create missing rows on the fly for display only)
$stmt = $conn->prepare("SELECT lt.id AS leave_type_id, lt.name,
                         COALESCE(lb.brought_forward_days,0) brought_forward_days,
                         COALESCE(lb.days_allocated, le.days_per_year, 0) days_allocated,
                         COALESCE(lb.days_used,0) days_used
                         FROM leave_types lt
                         LEFT JOIN leave_balances lb ON lb.leave_type_id = lt.id AND lb.user_id = ? AND lb.year = ?
                         LEFT JOIN leave_entitlements le ON le.leave_type_id = lt.id AND le.staff_category = ?
                         ORDER BY lt.name");
$cat = $u['staff_category'] ?? 'professional';
$stmt->bind_param('iis', $u['id'], $year, $cat);
$stmt->execute();
$balances = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Recent requests
$stmt = $conn->prepare("SELECT lr.*, lt.name AS leave_type_name FROM leave_requests lr
                         JOIN leave_types lt ON lt.id = lr.leave_type_id
                         WHERE lr.user_id = ? ORDER BY lr.created_at DESC LIMIT 5");
$stmt->bind_param('i', $u['id']);
$stmt->execute();
$recent = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Relief duties assigned to me
$stmt = $conn->prepare("SELECT lr.*, u2.full_name AS employee_name, lt.name AS leave_type_name
                         FROM leave_requests lr
                         JOIN users u2 ON u2.id = lr.user_id
                         JOIN leave_types lt ON lt.id = lr.leave_type_id
                         WHERE lr.relief_officer_id = ? AND lr.status IN ('approved','processed')
                         ORDER BY lr.start_date DESC LIMIT 5");
$stmt->bind_param('i', $u['id']);
$stmt->execute();
$reliefDuties = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'My Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Welcome, <?= h($u['full_name']) ?></h4>

<div class="row mb-4">
  <?php foreach ($balances as $b):
      $remaining = $b['days_allocated'] + $b['brought_forward_days'] - $b['days_used']; ?>
  <div class="col-md-3 mb-3">
    <div class="card p-3">
      <div class="text-muted small"><?= h($b['name']) ?></div>
      <div class="fs-4 fw-bold"><?= $remaining ?> <span class="fs-6 fw-normal text-muted">days left</span></div>
      <div class="small text-muted">Allocated <?= $b['days_allocated'] ?> + Carried <?= $b['brought_forward_days'] ?> − Used <?= $b['days_used'] ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div class="row">
  <div class="col-md-7">
    <div class="card p-3 mb-3">
      <h6>Recent Requests</h6>
      <table class="table table-sm">
        <thead><tr><th>Type</th><th>Dates</th><th>Days</th><th>Stage</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td><?= h($r['leave_type_name']) ?></td>
            <td><?= h($r['start_date']) ?> → <?= h($r['end_date']) ?></td>
            <td><?= h($r['total_days']) ?></td>
            <td><span class="badge bg-secondary stage-badge"><?= h($r['current_stage']) ?></span></td>
            <td><span class="badge bg-<?= $r['status']==='approved'||$r['status']==='processed' ? 'success' : ($r['status']==='rejected' ? 'danger' : 'warning') ?>"><?= h($r['status']) ?></span></td>
            <td><?php if ($r['status']==='processed'): ?><a href="<?= BASE_URL ?>/employee/viewletter.php?id=<?= $r['id'] ?>">Letter</a><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="6" class="text-muted">No requests yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
      <a href="<?= BASE_URL ?>/employee/myrequests.php">View all my requests →</a>
    </div>
  </div>
  <div class="col-md-5">
    <div class="card p-3 mb-3">
      <h6>Relief Duties Assigned To You</h6>
      <?php if (!$reliefDuties): ?>
        <p class="text-muted small mb-0">You are not currently covering for anyone.</p>
      <?php else: ?>
        <ul class="list-unstyled mb-0">
        <?php foreach ($reliefDuties as $rd): ?>
          <li class="mb-2"><strong><?= h($rd['employee_name']) ?></strong> (<?= h($rd['leave_type_name']) ?>)<br>
          <span class="text-muted small"><?= h($rd['start_date']) ?> → <?= h($rd['end_date']) ?></span></li>
        <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
