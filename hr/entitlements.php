<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_hr');
$u = current_user();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $category = $_POST['staff_category'] ?? '';
    $leaveTypeId = (int)($_POST['leave_type_id'] ?? 0);
    $days = $_POST['days_per_year'] ?? '';

    if (!in_array($category, ['professional','subprofessional'], true) || !$leaveTypeId || $days === '' || !is_numeric($days)) {
        $error = 'Please fill in all fields correctly.';
    } else {
        $stmt = $conn->prepare("INSERT INTO leave_entitlements (staff_category, leave_type_id, days_per_year)
                                 VALUES (?,?,?) ON DUPLICATE KEY UPDATE days_per_year = VALUES(days_per_year)");
        $stmt->bind_param('sid', $category, $leaveTypeId, $days);
        $stmt->execute();
        log_audit($conn, $u['id'], 'updated leave entitlement', 'leave_entitlements', $leaveTypeId, "$category: $days days/year");
        flash_set('Entitlement saved.');
        redirect('/hr/entitlements.php');
    }
}

$leaveTypes = $conn->query("SELECT * FROM leave_types ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$entitlements = $conn->query("SELECT le.*, lt.name AS leave_type_name FROM leave_entitlements le
                               JOIN leave_types lt ON lt.id = le.leave_type_id
                               ORDER BY lt.name, le.staff_category")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Leave Entitlements';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Leave Entitlements by Staff Category</h4>
<p class="text-muted small">Professional and Sub-professional staff can have different default annual allocations per leave type. This applies automatically when an employee's balance is first created.</p>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

<div class="row">
  <div class="col-md-5">
    <div class="card p-3 mb-3">
      <h6>Set / Update Entitlement</h6>
      <form method="post">
        <?= csrf_field() ?>
        <div class="mb-2">
          <label class="form-label">Staff Category</label>
          <select name="staff_category" class="form-select" required>
            <option value="professional">Professional</option>
            <option value="subprofessional">Sub-professional</option>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label">Leave Type</label>
          <select name="leave_type_id" class="form-select" required>
            <?php foreach ($leaveTypes as $lt): ?><option value="<?= $lt['id'] ?>"><?= h($lt['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label">Days Per Year</label>
          <input type="number" step="0.5" min="0" name="days_per_year" class="form-control" required>
        </div>
        <button class="btn btn-primary btn-sm" type="submit">Save</button>
      </form>
    </div>
  </div>
  <div class="col-md-7">
    <div class="card p-3">
      <h6>Current Entitlements</h6>
      <table class="table table-sm">
        <thead><tr><th>Leave Type</th><th>Category</th><th>Days/Year</th></tr></thead>
        <tbody>
        <?php foreach ($entitlements as $e): ?>
          <tr><td><?= h($e['leave_type_name']) ?></td><td><?= h(ucfirst($e['staff_category'])) ?></td><td><?= h($e['days_per_year']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$entitlements): ?><tr><td colspan="3" class="text-muted">None set yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
