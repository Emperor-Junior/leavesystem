<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) {
    redirect('/index.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT u.*, g.grade_name, g.staff_category, g.stage1_role, g.stage2_role
                             FROM users u LEFT JOIN grades g ON g.id = u.grade_id
                             WHERE u.email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $error = 'Invalid email or password.';
    } elseif ($user['status'] === 'disabled') {
        $error = 'This account has been disabled. Contact HR/Admin.';
    } else {
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        log_audit($conn, $user['id'], 'login', 'users', $user['id'], null);

        if ($user['status'] === 'pending') {
            redirect('/auth/changepassword.php');
        }
        if (empty($user['onboarded']) && empty($user['is_admin'])) {
            redirect('/onboarding/completeprofile.php');
        }
        redirect('/index.php');
    }
}

$pageTitle = 'Login';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center mt-5">
  <div class="col-md-5">
    <div class="card p-4">
      <h4 class="mb-3">Sign in</h4>
      <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" required autofocus>
        </div>
        <div class="mb-3">
          <label class="form-label">Password</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <button class="btn btn-primary w-100" type="submit">Login</button>
      </form>
      <p class="text-muted small mt-3 mb-0">New staff: your account is created by HR/Admin. Your default password is your Staff Number, and you'll be asked to change it on first login.</p>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
