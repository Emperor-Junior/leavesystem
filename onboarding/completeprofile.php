<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$u = current_user();

if (!empty($u['onboarded'])) {
    redirect('/index.php');
}
if (empty($u['grade_id'])) {
    $error0 = 'Your grade has not been set yet. Please contact HR/Admin before completing onboarding.';
}

// Determine which approver roles are actually required for this employee's grade
$requiredRoles = [];
if (!empty($u['stage1_role']) && $u['stage1_role'] !== 'none') $requiredRoles[] = $u['stage1_role'];
if (!empty($u['stage2_role']) && $u['stage2_role'] !== 'none') $requiredRoles[] = $u['stage2_role'];
$requiredRoles = array_unique($requiredRoles);

$directorates = $conn->query("SELECT * FROM directorates ORDER BY name")->fetch_all(MYSQLI_ASSOC);

// Fetch candidate approvers for each required role
$candidates = [];
foreach ($requiredRoles as $role) {
    $col = role_flag_column($role);
    if (!$col) continue;
    $stmt = $conn->prepare("SELECT id, full_name, email, department FROM users WHERE $col = 1 AND status = 'active' AND id != ? ORDER BY full_name");
    $stmt->bind_param('i', $u['id']);
    $stmt->execute();
    $candidates[$role] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$error = $error0 ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($error0)) {
    verify_csrf();
    $phone = trim($_POST['phone'] ?? '');
    $directorateId = (int)($_POST['directorate_id'] ?? 0);

    $selected = [
        'supervisor_id' => null, 'director_id' => null,
        'chief_director_id' => null, 'head_of_service_id' => null,
    ];
    $missing = false;
    foreach ($requiredRoles as $role) {
        $field = $role . '_id';
        $val = $_POST[$field] ?? '';
        if ($val === '') { $missing = true; }
        $selected[$field] = $val !== '' ? (int)$val : null;
    }

    if ($missing) {
        $error = 'Please select all required approvers for your grade.';
    } elseif ($phone === '') {
        $error = 'Phone number is required.';
    } elseif (!$directorateId) {
        $error = 'Please select your directorate.';
    } else {
        $stmt = $conn->prepare("SELECT name FROM directorates WHERE id=?");
        $stmt->bind_param('i', $directorateId);
        $stmt->execute();
        $dirRow = $stmt->get_result()->fetch_assoc();
        $department = $dirRow['name'] ?? '';

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("UPDATE users SET phone = ?, department = ?, directorate_id = ?, onboarded = 1 WHERE id = ?");
            $stmt->bind_param('ssii', $phone, $department, $directorateId, $u['id']);
            $stmt->execute();

            $stmt = $conn->prepare("SELECT id FROM employee_approval_chain WHERE user_id = ?");
            $stmt->bind_param('i', $u['id']);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();

            if ($exists) {
                $stmt = $conn->prepare("UPDATE employee_approval_chain SET supervisor_id=?, director_id=?, chief_director_id=?, head_of_service_id=? WHERE user_id=?");
                $stmt->bind_param('iiiii', $selected['supervisor_id'], $selected['director_id'], $selected['chief_director_id'], $selected['head_of_service_id'], $u['id']);
            } else {
                $stmt = $conn->prepare("INSERT INTO employee_approval_chain (user_id, supervisor_id, director_id, chief_director_id, head_of_service_id) VALUES (?,?,?,?,?)");
                $stmt->bind_param('iiiii', $u['id'], $selected['supervisor_id'], $selected['director_id'], $selected['chief_director_id'], $selected['head_of_service_id']);
            }
            $stmt->execute();

            $conn->commit();
            refresh_session_user($conn);
            log_audit($conn, $u['id'], 'completed onboarding', 'users', $u['id'], null);
            flash_set('Onboarding complete. Welcome!');
            redirect('/index.php');
        } catch (Exception $e) {
            $conn->rollback();
            $error = 'Something went wrong saving your profile. Please try again.';
        }
    }
}

$pageTitle = 'Complete Your Profile';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-7">
    <div class="card p-4">
      <h4 class="mb-1">Complete Your Onboarding</h4>
      <p class="text-muted">Grade: <strong><?= h($u['grade_name'] ?? 'Not set') ?></strong></p>
      <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

      <?php if (empty($error0)): ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label">Phone Number</label>
          <input type="text" name="phone" class="form-control" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Directorate</label>
          <select name="directorate_id" class="form-select" required>
            <option value="">-- Select --</option>
            <?php foreach ($directorates as $d): ?>
              <option value="<?= $d['id'] ?>" <?= (($u['directorate_id'] ?? null) == $d['id']) ? 'selected' : '' ?>><?= h($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (empty($directorates)): ?>
            <div class="form-text text-danger">No directorates exist yet. Ask Admin to create one under Manage Directorates before you can finish onboarding.</div>
          <?php endif; ?>
        </div>

        <?php if (empty($requiredRoles)): ?>
          <p class="text-muted">No approver selection is needed for your grade.</p>
        <?php endif; ?>

        <?php foreach ($requiredRoles as $role): ?>
        <div class="mb-3">
          <label class="form-label">Select your <?= h(role_label($role)) ?></label>
          <select name="<?= h($role) ?>_id" class="form-select" required>
            <option value="">-- Select --</option>
            <?php foreach ($candidates[$role] as $c): ?>
              <option value="<?= $c['id'] ?>"><?= h($c['full_name']) ?> (<?= h($c['email']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <?php if (empty($candidates[$role])): ?>
            <div class="form-text text-danger">No active users are flagged as <?= h(role_label($role)) ?> yet. Ask Admin to create one before you can finish onboarding.</div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>

        <button class="btn btn-primary" type="submit">Save & Continue</button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
