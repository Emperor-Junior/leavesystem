<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_admin');

if (($_GET['export'] ?? '') === 'csv') {
    $stmt = $conn->query("SELECT emp.full_name, emp.staff_no, emp.department, lt.name AS leave_type, lr.start_date, lr.end_date, lr.total_days, lr.status, lr.current_stage
                           FROM leave_requests lr
                           JOIN users emp ON emp.id = lr.user_id
                           JOIN leave_types lt ON lt.id = lr.leave_type_id
                           ORDER BY lr.created_at DESC");
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="leave_report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Employee','Staff No','Department','Leave Type','Start','End','Days','Status','Stage']);
    while ($row = $stmt->fetch_assoc()) { fputcsv($out, $row); }
    fclose($out);
    exit;
}

$byStatus = $conn->query("SELECT status, COUNT(*) c FROM leave_requests GROUP BY status")->fetch_all(MYSQLI_ASSOC);
$byDept = $conn->query("SELECT emp.department, COUNT(*) c, SUM(lr.total_days) days
                         FROM leave_requests lr JOIN users emp ON emp.id = lr.user_id
                         GROUP BY emp.department ORDER BY c DESC")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Reports';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Reports</h4>
<a class="btn btn-outline-secondary btn-sm mb-3" href="?export=csv">Export All Requests (CSV)</a>

<div class="row">
  <div class="col-md-5">
    <div class="card p-3 mb-3">
      <h6>Requests by Status</h6>
      <table class="table table-sm">
        <thead><tr><th>Status</th><th>Count</th></tr></thead>
        <tbody><?php foreach ($byStatus as $s): ?><tr><td><?= h(ucfirst($s['status'])) ?></td><td><?= $s['c'] ?></td></tr><?php endforeach; ?></tbody>
      </table>
    </div>
  </div>
  <div class="col-md-7">
    <div class="card p-3 mb-3">
      <h6>Requests by Department</h6>
      <table class="table table-sm">
        <thead><tr><th>Department</th><th>Requests</th><th>Total Days</th></tr></thead>
        <tbody><?php foreach ($byDept as $d): ?><tr><td><?= h($d['department']) ?></td><td><?= $d['c'] ?></td><td><?= h($d['days']) ?></td></tr><?php endforeach; ?></tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
