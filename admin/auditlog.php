<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_admin');

$stmt = $conn->query("SELECT al.*, u.full_name AS actor_name FROM audit_log al
                       LEFT JOIN users u ON u.id = al.actor_id
                       ORDER BY al.created_at DESC LIMIT 300");
$logs = $stmt->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Audit Log';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Audit Log</h4>
<p class="text-muted small">Every state-changing action taken by any user, across every module. Showing the most recent 300 entries.</p>
<div class="card p-3">
<table class="table table-sm">
<thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Target</th><th>Details</th></tr></thead>
<tbody>
<?php foreach ($logs as $l): ?>
  <tr>
    <td class="text-nowrap"><?= h(date('d M Y H:i', strtotime($l['created_at']))) ?></td>
    <td><?= h($l['actor_name'] ?? 'Unknown') ?></td>
    <td><?= h($l['action']) ?></td>
    <td><?= h($l['target_table']) ?><?= $l['target_id'] ? ' #' . $l['target_id'] : '' ?></td>
    <td class="small text-muted"><?= h($l['details']) ?></td>
  </tr>
<?php endforeach; ?>
<?php if (!$logs): ?><tr><td colspan="5" class="text-muted">No activity logged yet.</td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
