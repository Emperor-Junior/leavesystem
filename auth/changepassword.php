<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();

$error = null;
$u = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $newPass = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($newPass) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($newPass !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password_hash = ?, status = 'active' WHERE id = ?");
        $stmt->bind_param('si', $hash, $u['id']);
        $stmt->execute();

        refresh_session_user($conn);
        log_audit($conn, $u['id'], 'changed password', 'users', $u['id'], null);
        flash_set('Password updated successfully.');

        if (empty($_SESSION['user']['onboarded']) && empty($_SESSION['user']['is_admin'])) {
            redirect('/onboarding/completeprofile.php');
        }
        redirect('/index.php');
    }
}

$pageTitle = 'Change Password';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center mt-4">
  <div class="col-md-5">
    <div class="card p-4">
      <h4 class="mb-3">Set a new password</h4>
      <p class="text-muted small">This is your first login. Please choose a new password before continuing.</p>
      <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label">New Password</label>
          <input type="password" name="new_password" class="form-control" required minlength="8">
        </div>
        <div class="mb-3">
          <label class="form-label">Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control" required minlength="8">
        </div>
        <button class="btn btn-primary w-100" type="submit">Save Password</button>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
