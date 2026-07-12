<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
require_onboarded();
$u = current_user();

$stmt = $conn->prepare("SELECT lr.*, lt.name AS leave_type_name, ro.full_name AS relief_name
                         FROM leave_requests lr
                         JOIN leave_types lt ON lt.id = lr.leave_type_id
                         LEFT JOIN users ro ON ro.id = lr.relief_officer_id
                         WHERE lr.user_id = ? ORDER BY lr.created_at DESC");
$stmt->bind_param('i', $u['id']);
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'My Requests';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">My Leave Requests</h4>
<div class="card p-3">
<table class="table table-sm align-middle">
<thead><tr><th>Type</th><th>Dates</th><th>Days</th><th>Relief Officer</th><th>Stage</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
<tbody>
<?php foreach ($requests as $r): ?>
  <tr>
    <td><?= h($r['leave_type_name']) ?></td>
    <td><?= h($r['start_date']) ?> → <?= h($r['end_date']) ?></td>
    <td><?= h($r['total_days']) ?></td>
    <td><?= h($r['relief_name'] ?? $r['relief_officer_name'] ?? '—') ?></td>
    <td><span class="badge bg-secondary stage-badge"><?= h($r['current_stage']) ?></span></td>
    <td><span class="badge bg-<?= $r['status']==='approved'||$r['status']==='processed' ? 'success' : ($r['status']==='rejected' ? 'danger' : 'warning') ?>"><?= h($r['status']) ?></span></td>
    <td><?= h(date('d M Y', strtotime($r['created_at']))) ?></td>
    <td><?php if ($r['status']==='processed'): ?><a href="<?= BASE_URL ?>/employee/viewletter.php?id=<?= $r['id'] ?>">View Letter</a><?php endif; ?></td>
  </tr>
<?php endforeach; ?>
<?php if (!$requests): ?><tr><td colspan="8" class="text-muted">No leave requests yet.</td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
