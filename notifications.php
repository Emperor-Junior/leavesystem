<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
$u = current_user();

$stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
$stmt->bind_param('i', $u['id']);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
$stmt->bind_param('i', $u['id']);
$stmt->execute();

$pageTitle = 'Notifications';
require_once __DIR__ . '/includes/header.php';
?>
<h4 class="mb-3">Notifications</h4>
<div class="card p-3">
<?php if (!$notifications): ?>
  <p class="text-muted mb-0">No notifications yet.</p>
<?php endif; ?>
<ul class="list-group list-group-flush">
<?php foreach ($notifications as $n): ?>
  <li class="list-group-item d-flex justify-content-between align-items-center">
    <span><?= h($n['message']) ?></span>
    <span class="d-flex align-items-center gap-2">
      <small class="text-muted"><?= h(date('d M Y H:i', strtotime($n['created_at']))) ?></small>
      <?php if ($n['link']): ?><a class="btn btn-sm btn-outline-primary" href="<?= h($n['link']) ?>">Open</a><?php endif; ?>
    </span>
  </li>
<?php endforeach; ?>
</ul>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
