<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
require_onboarded();
$u = current_user();
$year = date('Y');
$error = null;

$leaveTypes = $conn->query("SELECT * FROM leave_types ORDER BY name")->fetch_all(MYSQLI_ASSOC);

if (empty($u['stage1_role']) || $u['stage1_role'] === 'none') {
    $error = 'Your grade has no approval chain configured. Contact HR/Admin before applying.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    verify_csrf();
    $leaveTypeId = (int)($_POST['leave_type_id'] ?? 0);
    $startDate = $_POST['start_date'] ?? '';
    $endDate = $_POST['end_date'] ?? '';
    $reason = trim($_POST['reason'] ?? '');

    $totalDays = calculate_working_days($startDate, $endDate);

    if (!$leaveTypeId || !$startDate || !$endDate || $totalDays <= 0) {
        $error = 'Please provide a valid leave type and date range.';
    } else {
        // Ensure a balance row exists for this year/type, seeded from entitlements if missing
        $stmt = $conn->prepare("SELECT * FROM leave_balances WHERE user_id=? AND leave_type_id=? AND year=?");
        $stmt->bind_param('iii', $u['id'], $leaveTypeId, $year);
        $stmt->execute();
        $balance = $stmt->get_result()->fetch_assoc();

        if (!$balance) {
            $stmt = $conn->prepare("SELECT days_per_year FROM leave_entitlements WHERE staff_category=? AND leave_type_id=?");
            $cat = $u['staff_category'] ?? 'professional';
            $stmt->bind_param('si', $cat, $leaveTypeId);
            $stmt->execute();
            $ent = $stmt->get_result()->fetch_assoc();
            $allocated = $ent['days_per_year'] ?? 0;

            $stmt = $conn->prepare("INSERT INTO leave_balances (user_id, leave_type_id, year, brought_forward_days, days_allocated, days_used) VALUES (?,?,?,0,?,0)");
            $stmt->bind_param('iiid', $u['id'], $leaveTypeId, $year, $allocated);
            $stmt->execute();

            $balance = ['brought_forward_days' => 0, 'days_allocated' => $allocated, 'days_used' => 0];
        }

        $remaining = $balance['brought_forward_days'] + $balance['days_allocated'] - $balance['days_used'];

        if ($totalDays > $remaining) {
            $error = "Insufficient balance. You have $remaining day(s) remaining for this leave type.";
        } else {
            // Handle attachment
            $attachmentPath = null;
            if (!empty($_FILES['attachment']['name'])) {
                $uploadDir = __DIR__ . '/../uploads/attachments/';
                $ext = pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION);
                $safeName = 'att_' . $u['id'] . '_' . time() . '.' . preg_replace('/[^a-zA-Z0-9]/', '', $ext);
                if (move_uploaded_file($_FILES['attachment']['tmp_name'], $uploadDir . $safeName)) {
                    $attachmentPath = 'uploads/attachments/' . $safeName;
                }
            }

            $stage1 = $u['stage1_role'];
            $stage2 = $u['stage2_role'] ?? 'none';

            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare("INSERT INTO leave_requests
                    (user_id, leave_type_id, stage1_role, stage2_role, start_date, end_date, total_days, reason, attachment_path, current_stage, status)
                    VALUES (?,?,?,?,?,?,?,?,?, 'stage1', 'pending')");
                $stmt->bind_param('iisssdsss', $u['id'], $leaveTypeId, $stage1, $stage2, $startDate, $endDate, $totalDays, $reason, $attachmentPath);
                $stmt->execute();
                $requestId = $conn->insert_id;

                // Look up the actual stage-1 approver from the employee's approval chain
                $stmt = $conn->prepare("SELECT supervisor_id, director_id, chief_director_id, head_of_service_id FROM employee_approval_chain WHERE user_id=?");
                $stmt->bind_param('i', $u['id']);
                $stmt->execute();
                $chain = $stmt->get_result()->fetch_assoc();

                $chainCol = $stage1 . '_id';
                $approverId = $chain[$chainCol] ?? null;

                if (!$approverId) {
                    throw new Exception('No approver assigned for stage 1 (' . $stage1 . '). Please complete onboarding or contact HR.');
                }

                $stmt = $conn->prepare("INSERT INTO leave_approvals (leave_request_id, approver_id, stage, approver_role, decision) VALUES (?,?, 'stage1', ?, 'pending')");
                $stmt->bind_param('iis', $requestId, $approverId, $stage1);
                $stmt->execute();

                $conn->commit();

                notify_user($conn, $approverId, "New leave request from {$u['full_name']} awaiting your approval.", BASE_URL . '/approvals/pendingapprovals.php');
                log_audit($conn, $u['id'], 'submitted leave request', 'leave_requests', $requestId, "Type: $leaveTypeId, $startDate to $endDate");

                flash_set('Leave request submitted successfully.');
                redirect('/employee/myrequests.php');
            } catch (Exception $e) {
                $conn->rollback();
                $error = $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Apply for Leave';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-7">
    <div class="card p-4">
      <h4 class="mb-3">Apply for Leave</h4>
      <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label">Leave Type</label>
          <select name="leave_type_id" class="form-select" required>
            <option value="">-- Select --</option>
            <?php foreach ($leaveTypes as $lt): ?>
              <option value="<?= $lt['id'] ?>"><?= h($lt['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="row">
          <div class="col-md-6 mb-3">
            <label class="form-label">Start Date</label>
            <input type="date" name="start_date" class="form-control" required>
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label">End Date</label>
            <input type="date" name="end_date" class="form-control" required>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label">Reason</label>
          <textarea name="reason" class="form-control" rows="3" required></textarea>
        </div>
        <div class="mb-3">
          <label class="form-label">Attachment (optional)</label>
          <input type="file" name="attachment" class="form-control">
        </div>
        <button class="btn btn-primary" type="submit" <?= $error ? 'disabled' : '' ?>>Submit Request</button>
      </form>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
