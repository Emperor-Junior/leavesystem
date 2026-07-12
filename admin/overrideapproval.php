<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_admin');

$stmt = $conn->query("SELECT la.id AS approval_id, la.stage, la.approver_role, lr.id AS request_id,
                       lr.start_date, lr.end_date, lr.total_days, lt.name AS leave_type_name,
                       emp.full_name AS employee_name, emp.department,
                       appr.full_name AS approver_name
                       FROM leave_approvals la
                       JOIN leave_requests lr ON lr.id = la.leave_request_id
                       JOIN leave_types lt ON lt.id = lr.leave_type_id
                       JOIN users emp ON emp.id = lr.user_id
                       JOIN users appr ON appr.id = la.approver_id
                       WHERE la.decision = 'pending'
                       ORDER BY lr.created_at ASC");
$pending = $stmt->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Override Approvals';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Override Approvals</h4>
<p class="text-muted small">Admin can act on behalf of any approver. This is logged in the audit trail as an override.</p>
<?php if (!$pending): ?><p class="text-muted">No pending approvals system-wide.</p><?php endif; ?>

<?php foreach ($pending as $p): ?>
<div class="card p-3 mb-3">
  <div class="d-flex justify-content-between">
    <div>
      <h6 class="mb-1"><?= h($p['employee_name']) ?> <span class="text-muted small">(<?= h($p['department']) ?>)</span></h6>
      <div><strong><?= h($p['leave_type_name']) ?></strong> — <?= h($p['start_date']) ?> → <?= h($p['end_date']) ?> (<?= h($p['total_days']) ?> days)</div>
      <span class="badge bg-info stage-badge">Stage: <?= h($p['stage']) ?> — assigned to <?= h($p['approver_name']) ?> (<?= h(role_label($p['approver_role'])) ?>)</span>
    </div>
    <div>
      <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#ovApprove<?= $p['approval_id'] ?>">Approve</button>
      <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#ovReject<?= $p['approval_id'] ?>">Reject</button>
    </div>
  </div>
</div>

<div class="modal fade" id="ovApprove<?= $p['approval_id'] ?>" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" action="<?= BASE_URL ?>/admin/overridedecide.php" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="approval_id" value="<?= $p['approval_id'] ?>">
      <input type="hidden" name="decision" value="approved">
      <div class="modal-header"><h5 class="modal-title">Override: Approve</h5></div>
      <div class="modal-body">
        <?php if ($p['stage'] === 'stage1'): ?>
          <div class="mb-2"><label class="form-label">Relief Officer name</label><input type="text" name="relief_officer_name" class="form-control" placeholder="Required for stage-1 approval"></div>
        <?php endif; ?>
        <div class="mb-2"><label class="form-label">Note</label><textarea name="decision_note" class="form-control" rows="2"></textarea></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success">Confirm</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="ovReject<?= $p['approval_id'] ?>" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" action="<?= BASE_URL ?>/admin/overridedecide.php" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="approval_id" value="<?= $p['approval_id'] ?>">
      <input type="hidden" name="decision" value="rejected">
      <div class="modal-header"><h5 class="modal-title">Override: Reject</h5></div>
      <div class="modal-body">
        <div class="mb-2"><label class="form-label">Reason</label><textarea name="decision_note" class="form-control" rows="2" required></textarea></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger">Confirm</button>
      </div>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
