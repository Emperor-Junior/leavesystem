<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_hr');
$u = current_user();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $type = $_POST['template_type'] ?? '';
    $title = trim($_POST['title'] ?? '');
    $body = $_POST['body'] ?? '';

    if (!in_array($type, ['approved','rejected'], true) || trim($body) === '') {
        $error = 'Please fill in all fields.';
    } else {
        $conn->begin_transaction();
        // Deactivate old templates of this type, insert the new active one (keeps history)
        $stmt = $conn->prepare("UPDATE letter_templates SET is_active = 0 WHERE template_type = ?");
        $stmt->bind_param('s', $type);
        $stmt->execute();

        $stmt = $conn->prepare("INSERT INTO letter_templates (template_type, title, body, is_active, updated_by) VALUES (?,?,?,1,?)");
        $stmt->bind_param('sssi', $type, $title, $body, $u['id']);
        $stmt->execute();
        $conn->commit();

        log_audit($conn, $u['id'], "updated $type letter template", 'letter_templates', $conn->insert_id, null);
        flash_set(ucfirst($type) . ' letter template saved.');
        redirect('/hr/letterconfig.php');
    }
}

$approved = get_active_letter_template($conn, 'approved');
$rejected = get_active_letter_template($conn, 'rejected');

$pageTitle = 'Letter Templates';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Letter Templates</h4>
<p class="text-muted small">Available placeholders: <code>{{employee_name}}</code> <code>{{staff_no}}</code> <code>{{department}}</code> <code>{{leave_type}}</code> <code>{{start_date}}</code> <code>{{end_date}}</code> <code>{{total_days}}</code> <code>{{relief_officer_name}}</code> <code>{{issue_date}}</code> <code>{{hr_officer_name}}</code></p>
<?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

<div class="row">
  <div class="col-md-6">
    <div class="card p-3 mb-3">
      <h6>Approved Letter Template</h6>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="template_type" value="approved">
        <div class="mb-2"><label class="form-label">Title</label><input type="text" name="title" class="form-control" value="<?= h($approved['title'] ?? 'Leave Approval Letter') ?>"></div>
        <div class="mb-2"><label class="form-label">Body</label><textarea name="body" class="form-control" rows="14" required><?= h($approved['body'] ?? "TO WHOM IT MAY CONCERN\n\nThis is to certify that {{employee_name}} ({{staff_no}}), {{department}} department, has been granted {{leave_type}} from {{start_date}} to {{end_date}} ({{total_days}} working days).\n\n{{relief_officer_name}} will act in this capacity during the period of leave.\n\nThis letter is issued for official/record purposes.\n\n_______________________\n{{hr_officer_name}}\nHuman Resources") ?></textarea></div>
        <button class="btn btn-primary btn-sm" type="submit">Save Approved Template</button>
      </form>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card p-3 mb-3">
      <h6>Rejected Letter Template</h6>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="template_type" value="rejected">
        <div class="mb-2"><label class="form-label">Title</label><input type="text" name="title" class="form-control" value="<?= h($rejected['title'] ?? 'Leave Denial Letter') ?>"></div>
        <div class="mb-2"><label class="form-label">Body</label><textarea name="body" class="form-control" rows="14" required><?= h($rejected['body'] ?? "TO WHOM IT MAY CONCERN\n\nThis is to inform {{employee_name}} ({{staff_no}}), {{department}} department, that the application for {{leave_type}} from {{start_date}} to {{end_date}} ({{total_days}} working days) has not been approved.\n\nPlease liaise with your supervisor for further information.\n\n_______________________\n{{hr_officer_name}}\nHuman Resources") ?></textarea></div>
        <button class="btn btn-primary btn-sm" type="submit">Save Rejected Template</button>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
