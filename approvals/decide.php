<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_any_role(['is_supervisor','is_director','is_chief_director','is_head_of_service']);
$u = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('/approvals/pendingapprovals.php'); }
verify_csrf();

$approvalId = (int)($_POST['approval_id'] ?? 0);
$decision = $_POST['decision'] ?? '';
$note = trim($_POST['decision_note'] ?? '');

if (!in_array($decision, ['approved', 'rejected'], true)) {
    flash_set('Invalid decision.', 'error');
    redirect('/approvals/pendingapprovals.php');
}

// Fetch and verify ownership of this approval
$stmt = $conn->prepare("SELECT la.*, lr.user_id AS employee_id, lr.stage2_role, lr.total_days, lr.start_date, lr.end_date
                         FROM leave_approvals la
                         JOIN leave_requests lr ON lr.id = la.leave_request_id
                         WHERE la.id = ? AND la.approver_id = ? AND la.decision = 'pending'");
$stmt->bind_param('ii', $approvalId, $u['id']);
$stmt->execute();
$approval = $stmt->get_result()->fetch_assoc();

if (!$approval) {
    flash_set('That request is no longer pending your decision.', 'error');
    redirect('/approvals/pendingapprovals.php');
}

$requestId = $approval['leave_request_id'];

// Relief officer is mandatory on a stage-1 approval
$reliefOfficerId = null;
$reliefOfficerName = null;
if ($approval['stage'] === 'stage1' && $decision === 'approved') {
    $reliefOfficerId = !empty($_POST['relief_officer_id']) ? (int)$_POST['relief_officer_id'] : null;
    $reliefOfficerName = trim($_POST['relief_officer_name'] ?? '');
    if (!$reliefOfficerId && $reliefOfficerName === '') {
        flash_set('You must nominate a Relief Officer before approving.', 'error');
        redirect('/approvals/pendingapprovals.php');
    }
}

$conn->begin_transaction();
try {
    // Record this decision
    $stmt = $conn->prepare("UPDATE leave_approvals SET decision=?, decision_note=?, decided_at=NOW() WHERE id=?");
    $stmt->bind_param('ssi', $decision, $note, $approvalId);
    $stmt->execute();

    if ($decision === 'rejected') {
        $stmt = $conn->prepare("UPDATE leave_requests SET status='rejected', current_stage='hr_processing' WHERE id=?");
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        notify_user($conn, $approval['employee_id'], "Your leave request was rejected at the {$approval['stage']} stage.", BASE_URL . '/employee/myrequests.php');
        notify_role($conn, 'is_schedule_officer', "A rejected leave request is ready for processing.", BASE_URL . '/hr/scheduleofficerqueue.php');

    } elseif ($approval['stage'] === 'stage1') {
        // Save relief officer nomination
        $stmt = $conn->prepare("UPDATE leave_requests SET relief_officer_id=?, relief_officer_name=?, relief_assigned_by=?, relief_assigned_at=NOW() WHERE id=?");
        $stmt->bind_param('isii', $reliefOfficerId, $reliefOfficerName, $u['id'], $requestId);
        $stmt->execute();

        if ($approval['stage2_role'] !== 'none') {
            // Advance to stage 2 - find the actual stage-2 approver from the employee's chain
            $stmt = $conn->prepare("SELECT supervisor_id, director_id, chief_director_id, head_of_service_id FROM employee_approval_chain WHERE user_id=?");
            $stmt->bind_param('i', $approval['employee_id']);
            $stmt->execute();
            $chain = $stmt->get_result()->fetch_assoc();
            $chainCol = $approval['stage2_role'] . '_id';
            $stage2ApproverId = $chain[$chainCol] ?? null;

            if (!$stage2ApproverId) {
                throw new Exception('No stage-2 approver (' . $approval['stage2_role'] . ') is assigned for this employee.');
            }

            $stmt = $conn->prepare("INSERT INTO leave_approvals (leave_request_id, approver_id, stage, approver_role, decision) VALUES (?,?, 'stage2', ?, 'pending')");
            $stmt->bind_param('iis', $requestId, $stage2ApproverId, $approval['stage2_role']);
            $stmt->execute();

            $stmt = $conn->prepare("UPDATE leave_requests SET current_stage='stage2' WHERE id=?");
            $stmt->bind_param('i', $requestId);
            $stmt->execute();

            notify_user($conn, $stage2ApproverId, "A leave request needs your final approval.", BASE_URL . '/approvals/pendingapprovals.php');
        } else {
            // Grade has only one stage - straight to Schedule Officer
            $stmt = $conn->prepare("UPDATE leave_requests SET status='approved', current_stage='hr_processing' WHERE id=?");
            $stmt->bind_param('i', $requestId);
            $stmt->execute();
            notify_role($conn, 'is_schedule_officer', "An approved leave request is ready for letter processing.", BASE_URL . '/hr/scheduleofficerqueue.php');
        }

        notify_user($conn, $approval['employee_id'], "Your leave request was approved at the {$approval['stage']} stage.", BASE_URL . '/employee/myrequests.php');

    } else { // stage2 approved => final
        $stmt = $conn->prepare("UPDATE leave_requests SET status='approved', current_stage='hr_processing' WHERE id=?");
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        notify_user($conn, $approval['employee_id'], "Your leave request has been fully approved.", BASE_URL . '/employee/myrequests.php');
        notify_role($conn, 'is_schedule_officer', "An approved leave request is ready for letter processing.", BASE_URL . '/hr/scheduleofficerqueue.php');
    }

    log_audit($conn, $u['id'], "decided leave approval ($decision, {$approval['stage']})", 'leave_requests', $requestId, $note);
    $conn->commit();
    flash_set('Decision recorded.');
} catch (Exception $e) {
    $conn->rollback();
    flash_set('Error: ' . $e->getMessage(), 'error');
}

redirect('/approvals/pendingapprovals.php');
