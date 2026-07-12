<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_any_role(['is_supervisor','is_director','is_chief_director','is_head_of_service']);
$u = current_user();

$stmt = $conn->prepare("SELECT la.id AS approval_id, la.stage, la.approver_role, lr.id AS request_id,
                         lr.start_date, lr.end_date, lr.total_days, lr.reason, lr.attachment_path,
                         lt.name AS leave_type_name, emp.full_name AS employee_name, emp.department, emp.staff_no
                         FROM leave_approvals la
                         JOIN leave_requests lr ON lr.id = la.leave_request_id
                         JOIN leave_types lt ON lt.id = lr.leave_type_id
                         JOIN users emp ON emp.id = lr.user_id
                         WHERE la.approver_id = ? AND la.decision = 'pending'
                         ORDER BY lr.created_at ASC");
$stmt->bind_param('i', $u['id']);
$stmt->execute();
$pending = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Pending Approvals';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Pending Approvals</h4>
<?php if (!$pending): ?>
  <p class="text-muted">No pending requests assigned to you right now.</p>
<?php endif; ?>

<?php foreach ($pending as $p): ?>
<div class="card p-3 mb-3">
  <div class="d-flex justify-content-between">
    <div>
      <h6 class="mb-1"><?= h($p['employee_name']) ?> <span class="text-muted small">(<?= h($p['staff_no']) ?>, <?= h($p['department']) ?>)</span></h6>
      <div><strong><?= h($p['leave_type_name']) ?></strong> — <?= h($p['start_date']) ?> → <?= h($p['end_date']) ?> (<?= h($p['total_days']) ?> days)</div>
      <div class="text-muted small mt-1">Reason: <?= h($p['reason']) ?></div>
      <?php if ($p['attachment_path']): ?><div class="small"><a href="<?= BASE_URL . '/' . h($p['attachment_path']) ?>" target="_blank">View attachment</a></div><?php endif; ?>
      <span class="badge bg-info stage-badge">Stage: <?= h($p['stage']) ?> (<?= h(role_label($p['approver_role'])) ?>)</span>
    </div>
    <div>
      <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#approveModal<?= $p['approval_id'] ?>">Approve</button>
      <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectModal<?= $p['approval_id'] ?>">Reject</button>
    </div>
  </div>
</div>

<!-- Approve Modal -->
<div class="modal fade" id="approveModal<?= $p['approval_id'] ?>" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" action="<?= BASE_URL ?>/approvals/decide.php" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="approval_id" value="<?= $p['approval_id'] ?>">
      <input type="hidden" name="decision" value="approved">
      <div class="modal-header"><h5 class="modal-title">Approve Request</h5></div>
      <div class="modal-body">
        <?php if ($p['stage'] === 'stage1'): ?>
          <p class="small text-muted">As the first approver, you must nominate who will relieve <?= h($p['employee_name']) ?> while on leave.</p>
          <div class="mb-2">
            <label class="form-label">Relief Officer (select if in system)</label>
            <select name="relief_officer_id" class="form-select">
              <option value="">-- None / not in system --</option>
              <?php
              // Note: could filter by department too; kept simple for MVP
              $stmt2 = $conn->prepare("SELECT id, full_name, department FROM users WHERE status='active' AND id != ? ORDER BY full_name");
              $stmt2->bind_param('i', $u['id']);
              $stmt2->execute();
              $allStaff = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
              foreach ($allStaff as $s): ?>
                <option value="<?= $s['id'] ?>"><?= h($s['full_name']) ?> (<?= h($s['department']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label">Or type a name (if not in system)</label>
            <input type="text" name="relief_officer_name" class="form-control">
          </div>
        <?php endif; ?>
        <div class="mb-2">
          <label class="form-label">Note (optional)</label>
          <textarea name="decision_note" class="form-control" rows="2"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success">Confirm Approval</button>
      </div>
    </form>
  </div>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal<?= $p['approval_id'] ?>" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" action="<?= BASE_URL ?>/approvals/decide.php" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="approval_id" value="<?= $p['approval_id'] ?>">
      <input type="hidden" name="decision" value="rejected">
      <div class="modal-header"><h5 class="modal-title">Reject Request</h5></div>
      <div class="modal-body">
        <div class="mb-2">
          <label class="form-label">Reason for rejection</label>
          <textarea name="decision_note" class="form-control" rows="2" required></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger">Confirm Rejection</button>
      </div>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
