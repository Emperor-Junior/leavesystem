<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_admin');
$u = current_user();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $directorId = (int)($_POST['director_id'] ?? 0) ?: null;
    $chiefDirectorId = (int)($_POST['chief_director_id'] ?? 0) ?: null;

    if ($name === '') {
        $error = 'Directorate name is required.';
    } elseif ($action === 'create') {
        $stmt = $conn->prepare("INSERT INTO directorates (name, director_id, chief_director_id) VALUES (?,?,?)");
        $stmt->bind_param('sii', $name, $directorId, $chiefDirectorId);
        if ($stmt->execute()) {
            log_audit($conn, $u['id'], 'created directorate', 'directorates', $conn->insert_id, $name);
            flash_set('Directorate created.');
            redirect('/admin/managedirectorates.php');
        } else {
            $error = 'Could not create directorate (name may already exist).';
        }
    } elseif ($action === 'update') {
        $id = (int)$_POST['directorate_id'];
        $stmt = $conn->prepare("UPDATE directorates SET name=?, director_id=?, chief_director_id=? WHERE id=?");
        $stmt->bind_param('siii', $name, $directorId, $chiefDirectorId, $id);
        $stmt->execute();

        // Keep the free-text department field on member users in sync with the new name
        $stmt = $conn->prepare("UPDATE users SET department=? WHERE directorate_id=?");
        $stmt->bind_param('si', $name, $id);
        $stmt->execute();

        log_audit($conn, $u['id'], 'updated directorate', 'directorates', $id, $name);
        flash_set('Directorate updated.');
        redirect('/admin/managedirectorates.php');
    } elseif ($action === 'delete') {
        $id = (int)$_POST['directorate_id'];
        $stmt = $conn->prepare("SELECT COUNT(*) c FROM users WHERE directorate_id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $inUse = $stmt->get_result()->fetch_assoc()['c'];
        if ($inUse > 0) {
            flash_set("Can't delete: $inUse user(s) are still assigned to this directorate. Reassign them first.", 'error');
        } else {
            $stmt = $conn->prepare("DELETE FROM directorates WHERE id=?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            log_audit($conn, $u['id'], 'deleted directorate', 'directorates', $id, null);
            flash_set('Directorate deleted.');
        }
        redirect('/admin/managedirectorates.php');
    }
}

$editId = (int)($_GET['edit'] ?? 0);
$editDirectorate = null;
if ($editId) {
    $stmt = $conn->prepare("SELECT * FROM directorates WHERE id=?");
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editDirectorate = $stmt->get_result()->fetch_assoc();
}

$directors = $conn->query("SELECT id, full_name FROM users WHERE is_director=1 AND status!='disabled' ORDER BY full_name")->fetch_all(MYSQLI_ASSOC);
$chiefDirectors = $conn->query("SELECT id, full_name FROM users WHERE is_chief_director=1 AND status!='disabled' ORDER BY full_name")->fetch_all(MYSQLI_ASSOC);

$directorates = $conn->query("SELECT d.*, du.full_name AS director_name, cdu.full_name AS chief_director_name,
                               (SELECT COUNT(*) FROM users WHERE directorate_id = d.id) AS staff_count
                               FROM directorates d
                               LEFT JOIN users du ON du.id = d.director_id
                               LEFT JOIN users cdu ON cdu.id = d.chief_director_id
                               ORDER BY d.name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Manage Directorates';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Manage Directorates</h4>
<p class="text-muted small">Directorates are the organisational units staff belong to. Recording a Director/Chief Director here is for reference only — actual leave approval routing still uses the specific approvers each employee selects during onboarding.</p>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

<div class="row">
  <div class="col-md-5">
    <div class="card p-3 mb-3">
      <h6><?= $editDirectorate ? 'Edit Directorate' : 'Add Directorate' ?></h6>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editDirectorate ? 'update' : 'create' ?>">
        <?php if ($editDirectorate): ?><input type="hidden" name="directorate_id" value="<?= $editDirectorate['id'] ?>"><?php endif; ?>

        <div class="mb-2">
          <label class="form-label">Directorate Name</label>
          <input type="text" name="name" class="form-control" required value="<?= h($editDirectorate['name'] ?? '') ?>">
        </div>
        <div class="mb-2">
          <label class="form-label">Director (optional)</label>
          <select name="director_id" class="form-select">
            <option value="">-- None --</option>
            <?php foreach ($directors as $d): ?>
              <option value="<?= $d['id'] ?>" <?= (($editDirectorate['director_id'] ?? null) == $d['id']) ? 'selected' : '' ?>><?= h($d['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label">Chief Director (optional)</label>
          <select name="chief_director_id" class="form-select">
            <option value="">-- None --</option>
            <?php foreach ($chiefDirectors as $cd): ?>
              <option value="<?= $cd['id'] ?>" <?= (($editDirectorate['chief_director_id'] ?? null) == $cd['id']) ? 'selected' : '' ?>><?= h($cd['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn-primary btn-sm" type="submit"><?= $editDirectorate ? 'Save Changes' : 'Create Directorate' ?></button>
        <?php if ($editDirectorate): ?><a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/admin/managedirectorates.php">Cancel</a><?php endif; ?>
      </form>
    </div>
  </div>

  <div class="col-md-7">
    <div class="card p-3">
      <h6>All Directorates</h6>
      <table class="table table-sm">
        <thead><tr><th>Name</th><th>Director</th><th>Chief Director</th><th>Staff</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($directorates as $d): ?>
          <tr>
            <td><?= h($d['name']) ?></td>
            <td><?= h($d['director_name'] ?? '—') ?></td>
            <td><?= h($d['chief_director_name'] ?? '—') ?></td>
            <td><?= (int)$d['staff_count'] ?></td>
            <td>
              <a class="btn btn-sm btn-outline-primary" href="?edit=<?= $d['id'] ?>">Edit</a>
              <form method="post" class="d-inline" onsubmit="return confirm('Delete this directorate?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="directorate_id" value="<?= $d['id'] ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$directorates): ?><tr><td colspan="5" class="text-muted">No directorates yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
