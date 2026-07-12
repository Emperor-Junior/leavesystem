<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_admin');
$u = current_user();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $name = trim($_POST['grade_name'] ?? '');
    $category = $_POST['staff_category'] ?? '';
    $stage1 = $_POST['stage1_role'] ?? 'none';
    $stage2 = $_POST['stage2_role'] ?? 'none';
    $rank = (int)($_POST['rank_order'] ?? 0);

    if ($name === '' || !in_array($category, ['professional','subprofessional'], true)) {
        $error = 'Please fill in all fields.';
    } elseif ($action === 'create') {
        $stmt = $conn->prepare("INSERT INTO grades (grade_name, staff_category, stage1_role, stage2_role, rank_order) VALUES (?,?,?,?,?)");
        $stmt->bind_param('ssssi', $name, $category, $stage1, $stage2, $rank);
        $stmt->execute();
        log_audit($conn, $u['id'], 'created grade', 'grades', $conn->insert_id, $name);
        flash_set('Grade created.');
        redirect('/admin/managegrades.php');
    } elseif ($action === 'update') {
        $id = (int)$_POST['grade_id'];
        $stmt = $conn->prepare("UPDATE grades SET grade_name=?, staff_category=?, stage1_role=?, stage2_role=?, rank_order=? WHERE id=?");
        $stmt->bind_param('ssssii', $name, $category, $stage1, $stage2, $rank, $id);
        $stmt->execute();
        log_audit($conn, $u['id'], 'updated grade', 'grades', $id, $name);
        flash_set('Grade updated.');
        redirect('/admin/managegrades.php');
    }
}

$editId = (int)($_GET['edit'] ?? 0);
$editGrade = null;
if ($editId) {
    $stmt = $conn->prepare("SELECT * FROM grades WHERE id=?");
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editGrade = $stmt->get_result()->fetch_assoc();
}

$grades = $conn->query("SELECT * FROM grades ORDER BY rank_order")->fetch_all(MYSQLI_ASSOC);
$roleOptions = ['none'=>'None (no stage)','supervisor'=>'Supervisor','director'=>'Director','chief_director'=>'Chief Director','head_of_service'=>'Head of Civil Service'];

$pageTitle = 'Manage Grades';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Manage Grades & Approval Chains</h4>
<p class="text-muted small">This is where each grade's routing is configured — e.g. Deputy Director: Stage 1 = Director, Stage 2 = Chief Director.</p>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

<div class="row">
  <div class="col-md-5">
    <div class="card p-3 mb-3">
      <h6><?= $editGrade ? 'Edit Grade' : 'Add Grade' ?></h6>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editGrade ? 'update' : 'create' ?>">
        <?php if ($editGrade): ?><input type="hidden" name="grade_id" value="<?= $editGrade['id'] ?>"><?php endif; ?>
        <div class="mb-2"><label class="form-label">Grade Name</label><input type="text" name="grade_name" class="form-control" required value="<?= h($editGrade['grade_name'] ?? '') ?>"></div>
        <div class="mb-2"><label class="form-label">Staff Category</label>
          <select name="staff_category" class="form-select" required>
            <option value="professional" <?= ($editGrade['staff_category'] ?? '')==='professional'?'selected':'' ?>>Professional</option>
            <option value="subprofessional" <?= ($editGrade['staff_category'] ?? '')==='subprofessional'?'selected':'' ?>>Sub-professional</option>
          </select>
        </div>
        <div class="mb-2"><label class="form-label">Stage 1 Approver</label>
          <select name="stage1_role" class="form-select">
            <?php foreach ($roleOptions as $val => $label): if ($val==='none') continue; ?>
              <option value="<?= $val ?>" <?= ($editGrade['stage1_role'] ?? '')===$val?'selected':'' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2"><label class="form-label">Stage 2 Approver (final — leave "None" for single-stage grades)</label>
          <select name="stage2_role" class="form-select">
            <?php foreach ($roleOptions as $val => $label): ?>
              <option value="<?= $val ?>" <?= ($editGrade['stage2_role'] ?? 'none')===$val?'selected':'' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2"><label class="form-label">Rank Order (for sorting, lower = junior)</label><input type="number" name="rank_order" class="form-control" value="<?= h($editGrade['rank_order'] ?? 0) ?>"></div>
        <button class="btn btn-primary btn-sm" type="submit"><?= $editGrade ? 'Save Changes' : 'Create Grade' ?></button>
        <?php if ($editGrade): ?><a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/admin/managegrades.php">Cancel</a><?php endif; ?>
      </form>
    </div>
  </div>
  <div class="col-md-7">
    <div class="card p-3">
      <h6>All Grades</h6>
      <table class="table table-sm">
        <thead><tr><th>Grade</th><th>Category</th><th>Stage 1</th><th>Stage 2 (Final)</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($grades as $g): ?>
          <tr>
            <td><?= h($g['grade_name']) ?></td>
            <td><?= h(ucfirst($g['staff_category'])) ?></td>
            <td><?= h(role_label($g['stage1_role'])) ?></td>
            <td><?= h(role_label($g['stage2_role'])) ?></td>
            <td><a class="btn btn-sm btn-outline-primary" href="?edit=<?= $g['id'] ?>">Edit</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
