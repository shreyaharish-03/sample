<?php
$usn = $_SESSION['usn'] ?? null;
if (!$usn) {
    $usn = 'Unknown';
}

// Fetch student name for prefilling
$student_name = "";
$stmt = $mysqli->prepare("SELECT name FROM student WHERE usn=?");
$stmt->bind_param("s", $usn);
$stmt->execute();
$stmt->bind_result($student_name);
$stmt->fetch();
$stmt->close();

include_once __DIR__ . "/config/dbconfig.php";
$message = "";
$message_type = "";

/* -------------------- ADD GATEPASS -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_gatepass'])) {
    $reason = trim($_POST['reason'] ?? '');
    $other_reason = trim($_POST['other_reason'] ?? '');
    $mentor = trim($_POST['mentor'] ?? '');
    $date = $_POST['date'] ?? '';
    $parent_mobile = trim($_POST['parent_mobile'] ?? '');

    // If "Other" reason is selected, use the custom reason
    if ($reason === 'Other' && !empty($other_reason)) {
        $reason = $other_reason;
    }

    if ($reason !== '' && $mentor !== '' && $date !== '' && $parent_mobile !== '') {
        // Check if a gatepass already exists for the same date
        $check = $mysqli->prepare("SELECT gatepass_id FROM gatepass WHERE usn=? AND date=?");
        $check->bind_param("ss", $usn, $date);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $message = "⚠️ You already have a gatepass for this date!";
            $message_type = "danger";
        } else {
            // FIRST GET STUDENT'S DEPARTMENT
            $dept_stmt = $mysqli->prepare("SELECT department FROM student WHERE usn=?");
            $dept_stmt->bind_param("s", $usn);
            $dept_stmt->execute();
            $dept_result = $dept_stmt->get_result();
            $student_dept = $dept_result->fetch_assoc()['department'] ?? '';
            $dept_stmt->close();
            
            // NOW INSERT WITH DEPARTMENT
            $stmt = $mysqli->prepare("INSERT INTO gatepass (usn, name, reason, mentor, date, parent_mobile, department) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssss", $usn, $student_name, $reason, $mentor, $date, $parent_mobile, $student_dept);
            
            if ($stmt->execute()) {
                $message = "✅ Gatepass submitted successfully!";
                $message_type = "success";
            } else {
                $message = "⚠️ Error: " . $stmt->error;
                $message_type = "danger";
            }
            $stmt->close();
        }
        $check->close();
    } else {
        $message = "⚠️ Please fill all required fields.";
        $message_type = "danger";
    }
}

/* -------------------- UPDATE GATEPASS -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_gatepass'])) {
    $id = intval($_POST['id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');
    $other_reason = trim($_POST['other_reason'] ?? '');
    $mentor = trim($_POST['mentor'] ?? '');
    $date = $_POST['date'] ?? '';
    $parent_mobile = trim($_POST['parent_mobile'] ?? '');

    // If "Other" reason is selected, use the custom reason
    if ($reason === 'Other' && !empty($other_reason)) {
        $reason = $other_reason;
    }

    if ($id > 0) {
        // Get department for this student (though we don't update it)
        $dept_stmt = $mysqli->prepare("SELECT department FROM student WHERE usn=?");
        $dept_stmt->bind_param("s", $usn);
        $dept_stmt->execute();
        $dept_result = $dept_stmt->get_result();
        $student_dept = $dept_result->fetch_assoc()['department'] ?? '';
        $dept_stmt->close();
        
        // Update with department (to ensure it's set)
        $stmt = $mysqli->prepare("UPDATE gatepass SET reason=?, mentor=?, date=?, parent_mobile=?, department=? WHERE gatepass_id=? AND usn=?");
        $stmt->bind_param("sssssis", $reason, $mentor, $date, $parent_mobile, $student_dept, $id, $usn);
        if ($stmt->execute()) {
            $message = "💾 Gatepass updated successfully!";
            $message_type = "success";
        } else {
            $message = "⚠️ Update failed: " . $stmt->error;
            $message_type = "danger";
        }
        $stmt->close();
    }
}

/* -------------------- DELETE GATEPASS -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_gatepass'], $_POST['delete_id'])) {
    $id = intval($_POST['delete_id']);
    if ($id > 0) {
        $stmt = $mysqli->prepare("DELETE FROM gatepass WHERE gatepass_id=? AND usn=?");
        $stmt->bind_param("is", $id, $usn);
        if ($stmt->execute()) {
            $message = "🗑️ Gatepass deleted successfully!";
            $message_type = "success";
        } else {
            $message = "⚠️ Failed to delete gatepass.";
            $message_type = "danger";
        }
        $stmt->close();
    }
}

/* -------------------- FETCH GATEPASSES -------------------- */
$stmtCount = $mysqli->prepare("SELECT COUNT(*) FROM gatepass WHERE usn=?");
$stmtCount->bind_param("s", $usn);
$stmtCount->execute();
$stmtCount->bind_result($total_gatepasses);
$stmtCount->fetch();
$stmtCount->close();

$stmtLatest = $mysqli->prepare("SELECT date, reason FROM gatepass WHERE usn=? ORDER BY gatepass_id DESC LIMIT 1");
$stmtLatest->bind_param("s", $usn);
$stmtLatest->execute();
$stmtLatest->bind_result($latest_gatepass_date, $latest_gatepass_reason);
$stmtLatest->fetch();
$stmtLatest->close();

$stmtList = $mysqli->prepare("SELECT gatepass_id, reason, mentor, date, parent_mobile, status FROM gatepass WHERE usn=? ORDER BY gatepass_id DESC");
$stmtList->bind_param("s", $usn);
$stmtList->execute();
$gatepasses = $stmtList->get_result();
$sn = 1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Gatepass</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
  <link href="common-styles.css" rel="stylesheet">
  <style>
    /* Only page-specific styles remain here */
  </style>
</head>
<body>
<div class="container-fluid py-4">
  <?php if(!empty($message)): ?>
    <div class="alert alert-<?= htmlspecialchars($message_type) ?> fade-away d-flex align-items-center justify-content-between" id="msgBox" role="alert">
      <span><?= htmlspecialchars($message) ?></span>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endif; ?>

  <div class="row g-4">
    <!-- Overview -->
    <div class="col-12">
      <div class="card card-sweet p-4">
        <h6 class="mb-2"><i class="bi bi-bar-chart-line-fill"></i> Overview</h6>
        <p class="mb-1"><strong><?= (int)$total_gatepasses ?></strong> total gatepass requests</p>
        <?php if (!empty($latest_gatepass_date)): ?>
          <p class="mb-0"><strong><?= htmlspecialchars($latest_gatepass_reason) ?></strong><br>Latest (<?= htmlspecialchars($latest_gatepass_date) ?>)</p>
        <?php else: ?>
          <p class="mb-0 text-muted">No gatepass requests yet.</p>
        <?php endif; ?>
      </div>
    </div>
    
    <!-- Add Gatepass -->
    <div class="col-12">
      <div class="card card-sweet p-4">
        <h5 class="mb-3"><i class="bi bi-door-open"></i> Request Gatepass</h5>
        <form method="POST">
          <div class="row g-2 mb-3">
            <div class="col-md-6">
              <label class="form-label">Name</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($student_name) ?>" readonly>
            </div>
            <div class="col-md-6">
              <label class="form-label">USN</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($usn) ?>" readonly>
            </div>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Reason</label>
            <select name="reason" id="reason" class="form-select" required>
              <option value="">Select a reason</option>
              <option value="Not feeling well">Not feeling well</option>
              <option value="Bank work">Bank work</option>
              <option value="Scholarship work">Scholarship work</option>
              <option value="Going to temple">Going to temple</option>
              <option value="Pooja at home">Pooja at home</option>
              <option value="Function">Function</option>
              <option value="Placement">Placement</option>
              <option value="Internship">Internship</option>
              <option value="NSS activities">NSS activities</option>
              <option value="Sports">Sports</option>
              <option value="AICTE activity point event participation">AICTE activity point event participation</option>
              <option value="Personal emergency">Personal emergency</option>
              <option value="Other">Other</option>
            </select>
          </div>
          
          <div class="mb-3 other-reason-container" id="otherReasonContainer">
            <label class="form-label">Specify Reason</label>
            <input type="text" name="other_reason" class="form-control" placeholder="Please specify your reason">
          </div>
          
          <div class="mb-3">
            <label class="form-label">Choose Mentor</label>
            <select name="mentor" class="form-select" required>
              <option value="">Select a mentor</option>
              <option value="Dr. Manjuprasad B">Dr. Manjuprasad B</option>
              <option value="Padmapriya HN">Padmapriya HN</option>
              <option value="Geetha AL">Geetha AL</option>
              <option value="Jeevitha HM">Jeevitha HM</option>
              <option value="Dr. Arpitha Shankar SI">Dr. Arpitha Shankar SI</option>
            </select>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Date</label>
            <input type="date" name="date" class="form-control" required>
          </div>
          
          <div class="mb-3">
            <label class="form-label">Parent's Mobile Number</label>
            <input type="tel" name="parent_mobile" class="form-control" pattern="[0-9]{10}" placeholder="10-digit mobile number" required>
          </div>
          
          <button type="submit" name="add_gatepass" class="btn btn-gradient btn-add w-100">
            <i class="bi bi-send-check"></i> Submit Gatepass Request
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- Gatepass History -->
  <div class="card card-sweet p-4 mt-4">
    <h5 class="mb-3"><i class="bi bi-clock-history"></i> Gatepass History</h5>

    <?php while($row = $gatepasses->fetch_assoc()): ?>
      <div class="card card-sweet mb-3 p-3">
        <form method="POST">
          <input type="hidden" name="id" value="<?= (int)$row['gatepass_id'] ?>">
          
          <div class="row g-2 mb-2">
            <div class="col-md-6">
              <label class="form-label">Name</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($student_name) ?>" readonly>
            </div>
            <div class="col-md-6">
              <label class="form-label">USN</label>
              <input type="text" class="form-control" value="<?= htmlspecialchars($usn) ?>" readonly>
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label">Reason</label>
            <select name="reason" class="form-select">
              <option value="Not feeling well" <?= $row['reason'] == 'Not feeling well' ? 'selected' : '' ?>>Not feeling well</option>
              <option value="Bank work" <?= $row['reason'] == 'Bank work' ? 'selected' : '' ?>>Bank work</option>
              <option value="Scholarship work" <?= $row['reason'] == 'Scholarship work' ? 'selected' : '' ?>>Scholarship work</option>
              <option value="Going to temple" <?= $row['reason'] == 'Going to temple' ? 'selected' : '' ?>>Going to temple</option>
              <option value="Pooja at home" <?= $row['reason'] == 'Pooja at home' ? 'selected' : '' ?>>Pooja at home</option>
              <option value="Function" <?= $row['reason'] == 'Function' ? 'selected' : '' ?>>Function</option>
              <option value="Placement" <?= $row['reason'] == 'Placement' ? 'selected' : '' ?>>Placement</option>
              <option value="Internship" <?= $row['reason'] == 'Internship' ? 'selected' : '' ?>>Internship</option>
              <option value="NSS activities" <?= $row['reason'] == 'NSS activities' ? 'selected' : '' ?>>NSS activities</option>
              <option value="Sports" <?= $row['reason'] == 'Sports' ? 'selected' : '' ?>>Sports</option>
              <option value="AICTE activity point event participation" <?= $row['reason'] == 'AICTE activity point event participation' ? 'selected' : '' ?>>AICTE activity point event participation</option>
              <option value="Personal emergency" <?= $row['reason'] == 'Personal emergency' ? 'selected' : '' ?>>Personal emergency</option>
              <option value="Other" <?= strpos($row['reason'], 'Other') !== false ? 'selected' : '' ?>>Other</option>
            </select>
          </div>

          <div class="mb-2">
            <label class="form-label">Mentor</label>
            <select name="mentor" class="form-select">
              <option value="Dr. Manjuprasad B" <?= $row['mentor'] == 'Dr. Manjuprasad B' ? 'selected' : '' ?>>Dr. Manjuprasad B</option>
              <option value="Padmapriya HN" <?= $row['mentor'] == 'Padmapriya HN' ? 'selected' : '' ?>>Padmapriya HN</option>
              <option value="Geetha AL" <?= $row['mentor'] == 'Geetha AL' ? 'selected' : '' ?>>Geetha AL</option>
              <option value="Jeevitha HM" <?= $row['mentor'] == 'Jeevitha HM' ? 'selected' : '' ?>>Jeevitha HM</option>
              <option value="Dr. Arpitha Shankar SI" <?= $row['mentor'] == 'Dr. Arpitha Shankar SI' ? 'selected' : '' ?>>Dr. Arpitha Shankar SI</option>
            </select>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-md-6">
              <label class="form-label">Date</label>
              <input type="date" name="date" value="<?= htmlspecialchars($row['date']) ?>" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Parent's Mobile</label>
              <input type="tel" name="parent_mobile" value="<?= htmlspecialchars($row['parent_mobile']) ?>" class="form-control" pattern="[0-9]{10}">
            </div>
          </div>
          
          <div class="mb-2">
            <label class="form-label">Status</label>
            <div class="form-control-plaintext">
              <?php 
                $status_class = '';
                switch($row['status']) {
                  case 'Approved': $status_class = 'status-approved'; break;
                  case 'Pending': $status_class = 'status-pending'; break;
                  case 'Rejected': $status_class = 'status-rejected'; break;
                  default: $status_class = 'status-pending';
                }
              ?>
              <span class="<?= $status_class ?>"><?= htmlspecialchars($row['status'] ?? 'Pending') ?></span>
            </div>
          </div>

          <div class="d-flex flex-wrap gap-2 mt-2">
            <button type="submit" name="update_gatepass" class="btn btn-sm btn-gradient btn-save">
              <i class="bi bi-save"></i> Update
            </button>

            <input type="hidden" name="delete_id" value="<?= (int)$row['gatepass_id'] ?>">
            <button type="submit" name="delete_gatepass" class="btn btn-sm btn-gradient btn-del" onclick="return confirm('Delete this gatepass request?');">
              <i class="bi bi-trash"></i> Delete
            </button>
          </div>
        </form>
      </div>
    <?php endwhile; $stmtList->close(); ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // Show/hide other reason field
  document.getElementById('reason').addEventListener('change', function() {
    const otherReasonContainer = document.getElementById('otherReasonContainer');
    if (this.value === 'Other') {
      otherReasonContainer.style.display = 'block';
    } else {
      otherReasonContainer.style.display = 'none';
    }
  });
</script>
</body>
</html>