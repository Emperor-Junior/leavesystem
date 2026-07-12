<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_any_role(['is_hr','is_schedule_officer']);

$search = trim($_GET['q'] ?? '');
$sql = "SELECT u.*, g.grade_name FROM users u LEFT JOIN grades g ON g.id = u.grade_id WHERE 1=1";
$params = []; $types = '';
if ($search !== '') {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.staff_no LIKE ?)";
    $like = "%$search%";
    $params = [$like, $like, $like];
    $types = 'sss';
}
$sql .= " ORDER BY u.full_name";
$stmt = $conn->prepare($sql);
if ($params) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$employees = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Employee List';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Employee List</h4>
<form method="get" class="mb-3">
  <input type="text" name="q" class="form-control" style="max-width:300px" placeholder="Search name, email, staff no" value="<?= h($search) ?>">
</form>
<div class="card p-3">
<table class="table table-sm">
<thead><tr><th>Name</th><th>Staff No</th><th>Grade</th><th>Department</th><th>Status</th><th>Onboarded</th></tr></thead>
<tbody>
<?php foreach ($employees as $e): ?>
  <tr>
    <td><?= h($e['full_name']) ?><div class="text-muted small"><?= h($e['email']) ?></div></td>
    <td><?= h($e['staff_no']) ?></td>
    <td><?= h($e['grade_name'] ?? '—') ?></td>
    <td><?= h($e['department']) ?></td>
    <td><span class="badge bg-<?= $e['status']==='active'?'success':($e['status']==='pending'?'warning':'secondary') ?>"><?= h($e['status']) ?></span></td>
    <td><?= $e['onboarded'] ? '✅' : '—' ?></td>
  </tr>
<?php endforeach; ?>
<?php if (!$employees): ?><tr><td colspan="6" class="text-muted">No employees found.</td></tr><?php endif; ?>
</tbody>
</table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
