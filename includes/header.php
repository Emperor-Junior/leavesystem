<?php
// Expects $conn and current_user() to already be available (bootstrap.php loaded).
$u = current_user();
$unread = ($u) ? unread_notification_count($conn, $u['id']) : 0;
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= isset($pageTitle) ? h($pageTitle) . ' — ' : '' ?>Leave Management System</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>
<?php if ($u): ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4 no-print">
  <div class="container-fluid">
    <a class="navbar-brand" href="<?= BASE_URL ?>/index.php">Leave System</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/employee/dashboard.php">My Dashboard</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/employee/applyleave.php">Apply for Leave</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/employee/myrequests.php">My Requests</a></li>
        <?php if (has_role('is_supervisor') || has_role('is_director') || has_role('is_chief_director') || has_role('is_head_of_service')): ?>
        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/approvals/pendingapprovals.php">Approvals</a></li>
        <?php endif; ?>
        <?php if (has_role('is_hr') || has_role('is_schedule_officer')): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">HR</a>
          <ul class="dropdown-menu">
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/hr/dashboard.php">HR Dashboard</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/hr/scheduleofficerqueue.php">Letter Processing Queue</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/hr/letterconfig.php">Letter Templates</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/hr/entitlements.php">Leave Entitlements</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/hr/carryforward.php">Carry-Forward Days</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/hr/bulkupload.php">Bulk Upload Staff</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/hr/employeelist.php">Employee List</a></li>
          </ul>
        </li>
        <?php endif; ?>
        <?php if (has_role('is_admin')): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">Admin</a>
          <ul class="dropdown-menu">
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/dashboard.php">Admin Dashboard</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/manageusers.php">Manage Users</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/managegrades.php">Manage Grades</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/managedirectorates.php">Manage Directorates</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/manageleavetypes.php">Manage Leave Types</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/overrideapproval.php">Override Approvals</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/auditlog.php">Audit Log</a></li>
            <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/reports.php">Reports</a></li>
          </ul>
        </li>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav">
        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/notifications.php">Notifications <?php if ($unread): ?><span class="badge bg-danger"><?= $unread ?></span><?php endif; ?></a></li>
        <li class="nav-item"><span class="nav-link disabled"><?= h($u['full_name']) ?></span></li>
        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/auth/logout.php">Logout</a></li>
      </ul>
    </div>
  </div>
</nav>
<?php endif; ?>
<div class="container pb-5">
<?php if ($flash): ?>
  <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : h($flash['type']) ?> no-print"><?= h($flash['message']) ?></div>
<?php endif; ?>
