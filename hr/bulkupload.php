<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('is_hr');
$u = current_user();
$report = null;

$grades = $conn->query("SELECT * FROM grades ORDER BY rank_order")->fetch_all(MYSQLI_ASSOC);
$gradeByName = [];
foreach ($grades as $g) { $gradeByName[strtolower($g['grade_name'])] = $g; }

$directorates = $conn->query("SELECT * FROM directorates ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$directorateByName = [];
foreach ($directorates as $d) { $directorateByName[strtolower($d['name'])] = $d; }

$roleFlagCols = ['is_supervisor','is_director','is_chief_director','is_head_of_service'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (empty($_FILES['csv_file']['tmp_name'])) {
        $report = ['error' => 'Please choose a CSV file to upload.'];
    } else {
        $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
        $header = fgetcsv($handle);
        $header = array_map(fn($h) => strtolower(trim($h)), $header);

        $required = ['full_name','email','staff_no','directorate_name','grade_name','staff_category'];
        $missingCols = array_diff($required, $header);

        if ($missingCols) {
            $report = ['error' => 'CSV is missing required columns: ' . implode(', ', $missingCols)];
        } else {
            $total = 0; $success = 0; $failed = 0; $errors = [];

            while (($row = fgetcsv($handle)) !== false) {
                $total++;
                $data = array_combine($header, $row);
                $rowNum = $total + 1; // account for header row

                $fullName = trim($data['full_name'] ?? '');
                $email = trim($data['email'] ?? '');
                $staffNo = trim($data['staff_no'] ?? '');
                $directorateName = trim($data['directorate_name'] ?? '');
                $gradeName = trim($data['grade_name'] ?? '');
                $category = strtolower(trim($data['staff_category'] ?? ''));
                $phone = trim($data['phone'] ?? '');
                $dateJoined = trim($data['date_joined'] ?? '') ?: null;

                if ($fullName === '' || $email === '' || $staffNo === '') {
                    $errors[] = "Row $rowNum: missing full_name, email, or staff_no.";
                    $failed++; continue;
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "Row $rowNum ($email): invalid email format.";
                    $failed++; continue;
                }
                $gradeKey = strtolower($gradeName);
                if (!isset($gradeByName[$gradeKey])) {
                    $errors[] = "Row $rowNum ($email): grade '$gradeName' not found in system.";
                    $failed++; continue;
                }
                $grade = $gradeByName[$gradeKey];

                $directorateKey = strtolower($directorateName);
                if (!isset($directorateByName[$directorateKey])) {
                    $errors[] = "Row $rowNum ($email): directorate '$directorateName' not found. Create it under Admin > Manage Directorates first.";
                    $failed++; continue;
                }
                $directorate = $directorateByName[$directorateKey];
                $department = $directorate['name'];

                // Check duplicates
                $stmt = $conn->prepare("SELECT id FROM users WHERE email=? OR staff_no=?");
                $stmt->bind_param('ss', $email, $staffNo);
                $stmt->execute();
                if ($stmt->get_result()->fetch_assoc()) {
                    $errors[] = "Row $rowNum ($email): a user with this email or staff number already exists.";
                    $failed++; continue;
                }

                // Resolve approver emails to user ids (if provided)
                $approverIds = [];
                foreach (['supervisor_email','director_email','chief_director_email','head_of_service_email'] as $col) {
                    $val = trim($data[$col] ?? '');
                    $approverIds[$col] = null;
                    if ($val !== '') {
                        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
                        $stmt->bind_param('s', $val);
                        $stmt->execute();
                        $match = $stmt->get_result()->fetch_assoc();
                        if (!$match) {
                            $errors[] = "Row $rowNum ($email): approver email '$val' ($col) not found.";
                        } else {
                            $approverIds[$col] = $match['id'];
                        }
                    }
                }

                $defaultPassword = password_hash($staffNo, PASSWORD_DEFAULT);

                $conn->begin_transaction();
                try {
                    $stmt = $conn->prepare("INSERT INTO users (staff_no, full_name, email, password_hash, phone, department, directorate_id, grade_id, date_joined, status, onboarded)
                                             VALUES (?,?,?,?,?,?,?,?,?, 'pending', 0)");
                    $stmt->bind_param('ssssssiis', $staffNo, $fullName, $email, $defaultPassword, $phone, $department, $directorate['id'], $grade['id'], $dateJoined);
                    $stmt->execute();
                    $newUserId = $conn->insert_id;

                    $stmt = $conn->prepare("INSERT INTO employee_approval_chain (user_id, supervisor_id, director_id, chief_director_id, head_of_service_id) VALUES (?,?,?,?,?)");
                    $stmt->bind_param('iiiii', $newUserId, $approverIds['supervisor_email'], $approverIds['director_email'], $approverIds['chief_director_email'], $approverIds['head_of_service_email']);
                    $stmt->execute();

                    $conn->commit();
                    $success++;
                } catch (Exception $e) {
                    $conn->rollback();
                    $errors[] = "Row $rowNum ($email): database error — " . $e->getMessage();
                    $failed++;
                }
            }
            fclose($handle);

            $stmt = $conn->prepare("INSERT INTO staff_bulk_uploads (uploaded_by, filename, total_rows, successful_rows, failed_rows) VALUES (?,?,?,?,?)");
            $fname = $_FILES['csv_file']['name'];
            $stmt->bind_param('isiii', $u['id'], $fname, $total, $success, $failed);
            $stmt->execute();

            log_audit($conn, $u['id'], 'bulk uploaded staff', 'staff_bulk_uploads', $conn->insert_id, "$success ok, $failed failed of $total");
            $report = ['total' => $total, 'success' => $success, 'failed' => $failed, 'errors' => $errors];
        }
    }
}

$pageTitle = 'Bulk Upload Staff';
require_once __DIR__ . '/../includes/header.php';
?>
<h4 class="mb-3">Bulk Upload Staff</h4>
<div class="card p-3 mb-3">
  <p>Download the CSV template, fill it in, then upload it below. Grade names must already exist under <a href="<?= BASE_URL ?>/admin/managegrades.php">Manage Grades</a>, and directorate names must already exist under <a href="<?= BASE_URL ?>/admin/managedirectorates.php">Manage Directorates</a>. Approver-email columns are optional and only needed for the roles relevant to each grade's approval chain.</p>
  <a class="btn btn-outline-secondary btn-sm" href="<?= BASE_URL ?>/templates/staffuploadtemplate.csv" download>Download CSV Template</a>
</div>

<div class="card p-3 mb-3">
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="mb-2">
      <label class="form-label">CSV File</label>
      <input type="file" name="csv_file" accept=".csv" class="form-control" required>
    </div>
    <button class="btn btn-primary btn-sm" type="submit">Upload & Process</button>
  </form>
</div>

<?php if ($report): ?>
<div class="card p-3">
  <?php if (!empty($report['error'])): ?>
    <div class="alert alert-danger mb-0"><?= h($report['error']) ?></div>
  <?php else: ?>
    <h6>Upload Report</h6>
    <p>Total rows: <?= $report['total'] ?> &nbsp;|&nbsp; <span class="text-success">Created: <?= $report['success'] ?></span> &nbsp;|&nbsp; <span class="text-danger">Failed: <?= $report['failed'] ?></span></p>
    <?php if ($report['errors']): ?>
      <div class="alert alert-warning">
        <ul class="mb-0">
          <?php foreach ($report['errors'] as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
