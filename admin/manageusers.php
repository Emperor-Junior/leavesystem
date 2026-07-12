<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_admin');
$u = current_user();
$error = null;

$grades = $conn->query("SELECT * FROM grades ORDER BY rank_order")->fetch_all(MYSQLI_ASSOC);
$directorates = $conn->query("SELECT * FROM directorates ORDER BY name")->fetch_all(MYSQLI_ASSOC);

// ---- Handle actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $staffNo = trim($_POST['staff_no'] ?? '');
        $directorateId = (int)($_POST['directorate_id'] ?? 0) ?: null;
        $department = null;
        if ($directorateId) {
            $stmt = $conn->prepare("SELECT name FROM directorates WHERE id=?");
            $stmt->bind_param('i', $directorateId);
            $stmt->execute();
            $department = $stmt->get_result()->fetch_assoc()['name'] ?? null;
        }
        $gradeId = (int)($_POST['grade_id'] ?? 0) ?: null;
        $flags = array_map(fn($f) => !empty($_POST[$f]) ? 1 : 0,
            array_combine(
                ['is_admin','is_hr','is_schedule_officer','is_supervisor','is_director','is_chief_director','is_head_of_service'],
                ['is_admin','is_hr','is_schedule_officer','is_supervisor','is_director','is_chief_director','is_head_of_service']
            )
        );

        if ($fullName === '' || $email === '' || $staffNo === '') {
            $error = 'Full name, email, and staff number are required.';
        } else {
            $defaultPassword = password_hash($staffNo, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users
                (staff_no, full_name, email, password_hash, department, directorate_id, grade_id, status, onboarded,
                 is_admin, is_hr, is_schedule_officer, is_supervisor, is_director, is_chief_director, is_head_of_service)
                VALUES (?,?,?,?,?,?,?, 'pending', 0, ?,?,?,?,?,?,?)");
            $stmt->bind_param('sssssiiiiiiiii',
                $staffNo, $fullName, $email, $defaultPassword, $department, $directorateId, $gradeId,
                $flags['is_admin'], $flags['is_hr'], $flags['is_schedule_officer'], $flags['is_supervisor'],
                $flags['is_director'], $flags['is_chief_director'], $flags['is_head_of_service']
            );
            if ($stmt->execute()) {
                $newId = $conn->insert_id;
                $conn->query("INSERT INTO employee_approval_chain (user_id) VALUES ($newId)");
                log_audit($conn, $u['id'], 'created user', 'users', $newId, $email);
                flash_set("User created. Default password is their staff number ($staffNo).");
            } else {
                $error = 'Could not create user (email or staff number may already be in use).';
            }
        }
    } elseif ($action === 'update') {
        $id = (int)$_POST['user_id'];
        $fullName = trim($_POST['full_name'] ?? '');
        $directorateId = (int)($_POST['directorate_id'] ?? 0) ?: null;
        $department = null;
        if ($directorateId) {
            $stmt = $conn->prepare("SELECT name FROM directorates WHERE id=?");
            $stmt->bind_param('i', $directorateId);
            $stmt->execute();
            $department = $stmt->get_result()->fetch_assoc()['name'] ?? null;
        }
        $gradeId = (int)($_POST['grade_id'] ?? 0) ?: null;
        $status = $_POST['status'] ?? 'active';
        $flags = [];
        foreach (['is_admin','is_hr','is_schedule_officer','is_supervisor','is_director','is_chief_director','is_head_of_service'] as $f) {
            $flags[$f] = !empty($_POST[$f]) ? 1 : 0;
        }
        $stmt = $conn->prepare("UPDATE users SET full_name=?, department=?, directorate_id=?, grade_id=?, status=?,
            is_admin=?, is_hr=?, is_schedule_officer=?, is_supervisor=?, is_director=?, is_chief_director=?, is_head_of_service=?
            WHERE id=?");
        $stmt->bind_param('ssiisiiiiiiii', $fullName, $department, $directorateId, $gradeId, $status,
            $flags['is_admin'], $flags['is_hr'], $flags['is_schedule_officer'], $flags['is_supervisor'],
            $flags['is_director'], $flags['is_chief_director'], $flags['is_head_of_service'], $id);
        $stmt->execute();
        log_audit($conn, $u['id'], 'updated user', 'users', $id, null);
        flash_set('User updated.');
    } elseif ($action === 'reset_password') {
        $id = (int)$_POST['user_id'];
        $stmt = $conn->prepare("SELECT staff_no FROM users WHERE id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $staffNo = $stmt->get_result()->fetch_assoc()['staff_no'] ?? 'password';
        $newHash = password_hash($staffNo, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password_hash=?, status='pending' WHERE id=?");
        $stmt->bind_param('si', $newHash, $id);
        $stmt->execute();
        log_audit($conn, $u['id'], 'reset password for user', 'users', $id, null);
        flash_set("Password reset to staff number ($staffNo). User must set a new password on next login.");
    }
    redirect('/admin/manageusers.php');
}

$editId = (int)($_GET['edit'] ?? 0);
$editUser = null;
if ($editId) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editUser = $stmt->get_result()->fetch_assoc();
}

$users = $conn->query("SELECT u.*, g.grade_name, d.name AS directorate_name FROM users u
                        LEFT JOIN grades g ON g.id=u.grade_id
                        LEFT JOIN directorates d ON d.id=u.directorate_id
                        ORDER BY u.full_name")->fetch_all(MYSQLI_ASSOC);

$roleFlags = ['is_admin'=>'Admin','is_hr'=>'HR','is_schedule_officer'=>'Schedule Officer','is_supervisor'=>'Supervisor','is_director'=>'Director','is_chief_director'=>'Chief Director','is_head_of_service'=>'Head of Civil Service'];

$pageTitle = 'Manage Users';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Manage Users</h4>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

<div class="row">
  <div class="col-md-4">
    <div class="card p-3 mb-3">
      <h6><?= $editUser ? 'Edit User' : 'Create New User' ?></h6>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editUser ? 'update' : 'create' ?>">
        <?php if ($editUser): ?><input type="hidden" name="user_id" value="<?= $editUser['id'] ?>"><?php endif; ?>

        <div class="mb-2"><label class="form-label">Full Name</label>
          <input type="text" name="full_name" class="form-control" required value="<?= h($editUser['full_name'] ?? '') ?>"></div>

        <?php if (!$editUser): ?>
        <div class="mb-2"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required></div>
        <div class="mb-2"><label class="form-label">Staff Number</label><input type="text" name="staff_no" class="form-control" required></div>
        <?php else: ?>
        <div class="mb-2"><label class="form-label">Email</label><input type="email" class="form-control" value="<?= h($editUser['email']) ?>" disabled></div>
        <div class="mb-2"><label class="form-label">Status</label>
          <select name="status" class="form-select">
            <option value="active" <?= $editUser['status']==='active'?'selected':'' ?>>Active</option>
            <option value="pending" <?= $editUser['status']==='pending'?'selected':'' ?>>Pending</option>
            <option value="disabled" <?= $editUser['status']==='disabled'?'selected':'' ?>>Disabled</option>
          </select>
        </div>
        <?php endif; ?>

        <div class="mb-2"><label class="form-label">Directorate</label>
          <select name="directorate_id" class="form-select">
            <option value="">-- None --</option>
            <?php foreach ($directorates as $d): ?>
              <option value="<?= $d['id'] ?>" <?= (($editUser['directorate_id'] ?? null) == $d['id']) ? 'selected' : '' ?>><?= h($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-2"><label class="form-label">Grade</label>
          <select name="grade_id" class="form-select">
            <option value="">-- None --</option>
            <?php foreach ($grades as $g): ?>
              <option value="<?= $g['id'] ?>" <?= (($editUser['grade_id'] ?? null) == $g['id']) ? 'selected' : '' ?>><?= h($g['grade_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-2">
          <label class="form-label">Role Flags</label>
          <?php foreach ($roleFlags as $flag => $label): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="<?= $flag ?>" id="<?= $flag ?>" <?= !empty($editUser[$flag]) ? 'checked' : '' ?>>
              <label class="form-check-label" for="<?= $flag ?>"><?= h($label) ?></label>
            </div>
          <?php endforeach; ?>
        </div>

        <button class="btn btn-primary btn-sm" type="submit"><?= $editUser ? 'Save Changes' : 'Create User' ?></button>
        <?php if ($editUser): ?><a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/admin/manageusers.php">Cancel</a><?php endif; ?>
      </form>
    </div>
  </div>

  <div class="col-md-8">
    <div class="card p-3">
      <h6>All Users</h6>
      <table class="table table-sm">
        <thead><tr><th>Name</th><th>Grade</th><th>Directorate</th><th>Roles</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $eu): ?>
          <tr>
            <td><?= h($eu['full_name']) ?><div class="text-muted small"><?= h($eu['email']) ?></div></td>
            <td><?= h($eu['grade_name'] ?? '—') ?></td>
            <td><?= h($eu['directorate_name'] ?? '—') ?></td>
            <td>
              <?php foreach ($roleFlags as $flag => $label): if (!empty($eu[$flag])): ?>
                <span class="badge bg-secondary"><?= h($label) ?></span>
              <?php endif; endforeach; ?>
            </td>
            <td><span class="badge bg-<?= $eu['status']==='active'?'success':($eu['status']==='pending'?'warning':'secondary') ?>"><?= h($eu['status']) ?></span></td>
            <td>
              <a class="btn btn-sm btn-outline-primary" href="?edit=<?= $eu['id'] ?>">Edit</a>
              <form method="post" class="d-inline" onsubmit="return confirm('Reset this user\'s password to their staff number?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" value="<?= $eu['id'] ?>">
                <button class="btn btn-sm btn-outline-warning" type="submit">Reset PW</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
