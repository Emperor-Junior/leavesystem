<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_admin');
$u = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('/admin/overrideapproval.php'); }
verify_csrf();

$approvalId = (int)($_POST['approval_id'] ?? 0);
$decision = $_POST['decision'] ?? '';
$note = trim($_POST['decision_note'] ?? '');

if (!in_array($decision, ['approved', 'rejected'], true)) {
    flash_set('Invalid decision.', 'error');
    redirect('/admin/overrideapproval.php');
}

$stmt = $conn->prepare("SELECT la.*, lr.user_id AS employee_id, lr.stage2_role
                         FROM leave_approvals la
                         JOIN leave_requests lr ON lr.id = la.leave_request_id
                         WHERE la.id = ? AND la.decision = 'pending'");
$stmt->bind_param('i', $approvalId);
$stmt->execute();
$approval = $stmt->get_result()->fetch_assoc();

if (!$approval) {
    flash_set('That request is no longer pending.', 'error');
    redirect('/admin/overrideapproval.php');
}

$requestId = $approval['leave_request_id'];

$reliefOfficerName = null;
if ($approval['stage'] === 'stage1' && $decision === 'approved') {
    $reliefOfficerName = trim($_POST['relief_officer_name'] ?? '');
    if ($reliefOfficerName === '') {
        flash_set('A Relief Officer name is required for stage-1 approval.', 'error');
        redirect('/admin/overrideapproval.php');
    }
}

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("UPDATE leave_approvals SET decision=?, decision_note=?, decided_at=NOW() WHERE id=?");
    $noteWithFlag = '[ADMIN OVERRIDE] ' . $note;
    $stmt->bind_param('ssi', $decision, $noteWithFlag, $approvalId);
    $stmt->execute();

    if ($decision === 'rejected') {
        $stmt = $conn->prepare("UPDATE leave_requests SET status='rejected', current_stage='hr_processing' WHERE id=?");
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        notify_user($conn, $approval['employee_id'], "Your leave request was rejected (admin override) at the {$approval['stage']} stage.", BASE_URL . '/employee/myrequests.php');
        notify_role($conn, 'is_schedule_officer', "A rejected leave request is ready for processing.", BASE_URL . '/hr/scheduleofficerqueue.php');

    } elseif ($approval['stage'] === 'stage1') {
        $stmt = $conn->prepare("UPDATE leave_requests SET relief_officer_name=?, relief_assigned_by=?, relief_assigned_at=NOW() WHERE id=?");
        $stmt->bind_param('sii', $reliefOfficerName, $u['id'], $requestId);
        $stmt->execute();

        if ($approval['stage2_role'] !== 'none') {
            $stmt = $conn->prepare("SELECT supervisor_id, director_id, chief_director_id, head_of_service_id FROM employee_approval_chain WHERE user_id=?");
            $stmt->bind_param('i', $approval['employee_id']);
            $stmt->execute();
            $chain = $stmt->get_result()->fetch_assoc();
            $chainCol = $approval['stage2_role'] . '_id';
            $stage2ApproverId = $chain[$chainCol] ?? null;
            if (!$stage2ApproverId) { throw new Exception('No stage-2 approver assigned for this employee.'); }

            $stmt = $conn->prepare("INSERT INTO leave_approvals (leave_request_id, approver_id, stage, approver_role, decision) VALUES (?,?, 'stage2', ?, 'pending')");
            $stmt->bind_param('iis', $requestId, $stage2ApproverId, $approval['stage2_role']);
            $stmt->execute();

            $stmt = $conn->prepare("UPDATE leave_requests SET current_stage='stage2' WHERE id=?");
            $stmt->bind_param('i', $requestId);
            $stmt->execute();
            notify_user($conn, $stage2ApproverId, "A leave request needs your final approval.", BASE_URL . '/approvals/pendingapprovals.php');
        } else {
            $stmt = $conn->prepare("UPDATE leave_requests SET status='approved', current_stage='hr_processing' WHERE id=?");
            $stmt->bind_param('i', $requestId);
            $stmt->execute();
            notify_role($conn, 'is_schedule_officer', "An approved leave request is ready for letter processing.", BASE_URL . '/hr/scheduleofficerqueue.php');
        }
        notify_user($conn, $approval['employee_id'], "Your leave request was approved (admin override) at the {$approval['stage']} stage.", BASE_URL . '/employee/myrequests.php');

    } else {
        $stmt = $conn->prepare("UPDATE leave_requests SET status='approved', current_stage='hr_processing' WHERE id=?");
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        notify_user($conn, $approval['employee_id'], "Your leave request has been fully approved (admin override).", BASE_URL . '/employee/myrequests.php');
        notify_role($conn, 'is_schedule_officer', "An approved leave request is ready for letter processing.", BASE_URL . '/hr/scheduleofficerqueue.php');
    }

    log_audit($conn, $u['id'], "ADMIN OVERRIDE decided leave approval ($decision, {$approval['stage']})", 'leave_requests', $requestId, $note);
    $conn->commit();
    flash_set('Override decision recorded.');
} catch (Exception $e) {
    $conn->rollback();
    flash_set('Error: ' . $e->getMessage(), 'error');
}

redirect('/admin/overrideapproval.php');
