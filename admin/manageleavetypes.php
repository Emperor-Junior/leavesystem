<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_admin');
$u = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    if ($name !== '') {
        $stmt = $conn->prepare("INSERT INTO leave_types (name) VALUES (?)");
        $stmt->bind_param('s', $name);
        $stmt->execute();
        log_audit($conn, $u['id'], 'created leave type', 'leave_types', $conn->insert_id, $name);
        flash_set('Leave type added.');
    }
    redirect('/admin/manageleavetypes.php');
}

$types = $conn->query("SELECT * FROM leave_types ORDER BY name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Manage Leave Types';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Manage Leave Types</h4>
<div class="row">
  <div class="col-md-4">
    <div class="card p-3 mb-3">
      <h6>Add Leave Type</h6>
      <form method="post">
        <?= csrf_field() ?>
        <div class="mb-2"><input type="text" name="name" class="form-control" placeholder="e.g. Study Leave" required></div>
        <button class="btn btn-primary btn-sm" type="submit">Add</button>
      </form>
    </div>
  </div>
  <div class="col-md-8">
    <div class="card p-3">
      <table class="table table-sm">
        <thead><tr><th>Name</th></tr></thead>
        <tbody><?php foreach ($types as $t): ?><tr><td><?= h($t['name']) ?></td></tr><?php endforeach; ?></tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
