<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (!is_logged_in()) {
    redirect('/auth/login.php');
}

$u = current_user();

if ($u['status'] === 'pending') {
    redirect('/auth/changepassword.php');
}
if (empty($u['onboarded']) && empty($u['is_admin'])) {
    redirect('/onboarding/completeprofile.php');
}

if (!empty($u['is_admin'])) {
    redirect('/admin/dashboard.php');
}
if (!empty($u['is_hr']) || !empty($u['is_schedule_officer'])) {
    redirect('/hr/dashboard.php');
}
if (!empty($u['is_supervisor']) || !empty($u['is_director']) || !empty($u['is_chief_director']) || !empty($u['is_head_of_service'])) {
    redirect('/approvals/pendingapprovals.php');
}

redirect('/employee/dashboard.php');
