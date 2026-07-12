<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_hr');
$u = current_user();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $employeeId = (int)($_POST['user_id'] ?? 0);
    $leaveTypeId = (int)($_POST['leave_type_id'] ?? 0);
    $year = (int)($_POST['year'] ?? date('Y'));
    $days = $_POST['brought_forward_days'] ?? '';

    if (!$employeeId || !$leaveTypeId || $days === '' || !is_numeric($days)) {
        $error = 'Please fill in all fields correctly.';
    } else {
        // Ensure allocated default exists too, so the balance row is complete
        $stmt = $conn->prepare("SELECT staff_category FROM users u JOIN grades g ON g.id=u.grade_id WHERE u.id=?");
        $stmt->bind_param('i', $employeeId);
        $stmt->execute();
        $cat = $stmt->get_result()->fetch_assoc()['staff_category'] ?? 'professional';

        $stmt = $conn->prepare("SELECT days_per_year FROM leave_entitlements WHERE staff_category=? AND leave_type_id=?");
        $stmt->bind_param('si', $cat, $leaveTypeId);
        $stmt->execute();
        $allocated = $stmt->get_result()->fetch_assoc()['days_per_year'] ?? 0;

        $stmt = $conn->prepare("INSERT INTO leave_balances (user_id, leave_type_id, year, brought_forward_days, days_allocated, days_used)
                                 VALUES (?,?,?,?,?,0)
                                 ON DUPLICATE KEY UPDATE brought_forward_days = VALUES(brought_forward_days)");
        $stmt->bind_param('iiidd', $employeeId, $leaveTypeId, $year, $days, $allocated);
        $stmt->execute();

        log_audit($conn, $u['id'], 'set carry-forward days', 'leave_balances', $employeeId, "Type $leaveTypeId, Year $year: $days days");
        flash_set('Carry-forward days saved.');
        redirect('/hr/carryforward.php');
    }
}

$employees = $conn->query("SELECT id, full_name, staff_no FROM users WHERE status != 'disabled' ORDER BY full_name")->fetch_all(MYSQLI_ASSOC);
$leaveTypes = $conn->query("SELECT * FROM leave_types ORDER BY name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Carry-Forward Days';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Set Carry-Forward Days From Previous Year</h4>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
<div class="card p-3" style="max-width:600px;">
  <form method="post">
    <?= csrf_field() ?>
    <div class="mb-2">
      <label class="form-label">Employee</label>
      <select name="user_id" class="form-select" required>
        <option value="">-- Select --</option>
        <?php foreach ($employees as $e): ?><option value="<?= $e['id'] ?>"><?= h($e['full_name']) ?> (<?= h($e['staff_no']) ?>)</option><?php endforeach; ?>
      </select>
    </div>
    <div class="mb-2">
      <label class="form-label">Leave Type</label>
      <select name="leave_type_id" class="form-select" required>
        <?php foreach ($leaveTypes as $lt): ?><option value="<?= $lt['id'] ?>"><?= h($lt['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="mb-2">
      <label class="form-label">Year to Apply To</label>
      <input type="number" name="year" class="form-control" value="<?= date('Y') ?>" required>
    </div>
    <div class="mb-2">
      <label class="form-label">Brought-Forward Days</label>
      <input type="number" step="0.5" min="0" name="brought_forward_days" class="form-control" required>
    </div>
    <button class="btn btn-primary btn-sm" type="submit">Save</button>
  </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
