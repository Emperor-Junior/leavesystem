<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_any_role(['is_hr','is_schedule_officer']);

$stmt = $conn->query("SELECT lr.*, lt.name AS leave_type_name, emp.full_name AS employee_name, emp.staff_no, emp.department,
                       ro.full_name AS relief_name
                       FROM leave_requests lr
                       JOIN leave_types lt ON lt.id = lr.leave_type_id
                       JOIN users emp ON emp.id = lr.user_id
                       LEFT JOIN users ro ON ro.id = lr.relief_officer_id
                       WHERE lr.current_stage = 'hr_processing' AND lr.status IN ('approved','rejected')
                       ORDER BY lr.created_at ASC");
$queue = $stmt->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Letter Processing Queue';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Letter Processing Queue</h4>
<div class="card p-3">
<table class="table table-sm align-middle">
<thead><tr><th>Employee</th><th>Type</th><th>Dates</th><th>Days</th><th>Outcome</th><th>Relief Officer</th><th></th></tr></thead>
<tbody>
<?php foreach ($queue as $q): ?>
  <tr>
    <td><?= h($q['employee_name']) ?> <div class="text-muted small"><?= h($q['staff_no']) ?>, <?= h($q['department']) ?></div></td>
    <td><?= h($q['leave_type_name']) ?></td>
    <td><?= h($q['start_date']) ?> → <?= h($q['end_date']) ?></td>
    <td><?= h($q['total_days']) ?></td>
    <td><span class="badge bg-<?= $q['status']==='approved' ? 'success' : 'danger' ?>"><?= h(ucfirst($q['status'])) ?></span></td>
    <td><?= h($q['relief_name'] ?? $q['relief_officer_name'] ?? '—') ?></td>
    <td><a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>/hr/generateletter.php?id=<?= $q['id'] ?>">Process & Issue Letter</a></td>
  </tr>
<?php endforeach; ?>
<?php if (!$queue): ?><tr><td colspan="7" class="text-muted">Queue is empty.</td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
