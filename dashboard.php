<?php
ob_start();
session_start();

// Redirect if not logged in
if(!isset($_SESSION['usn'])) {
    header("Location: index.php");
    exit(); 
}

// ---------------- DB CONNECTION ----------------
include_once __DIR__ . "/config/dbconfig.php";
$message = "";
$message_type = "";

// ---------------- CHECK IF PROFILE NEEDS TO BE COMPLETED ----------------
$showProfilePopup = false;
if($_SESSION['role'] == 'student') {
    // First check if the new columns exist, if not add them
    $checkColumns = $mysqli->query("SHOW COLUMNS FROM student LIKE 'google_skillsboost'");
    if($checkColumns->num_rows == 0) {
        $mysqli->query("ALTER TABLE student ADD COLUMN google_skillsboost VARCHAR(500) NULL AFTER linkedin");
    }
    
    $checkColumns = $mysqli->query("SHOW COLUMNS FROM student LIKE 'hobby_category'");
    if($checkColumns->num_rows == 0) {
        $mysqli->query("ALTER TABLE student ADD COLUMN hobby_category VARCHAR(100) NULL AFTER abc");
    }
    
    $checkColumns = $mysqli->query("SHOW COLUMNS FROM student LIKE 'achievements'");
    if($checkColumns->num_rows == 0) {
        $mysqli->query("ALTER TABLE student ADD COLUMN achievements TEXT NULL AFTER hobby_category");
    }
    
    // Add liked_by columns to project tables if they don't exist
    $checkLikedBy = $mysqli->query("SHOW COLUMNS FROM projects LIKE 'liked_by'");
    if($checkLikedBy->num_rows == 0) {
        $mysqli->query("ALTER TABLE projects ADD COLUMN liked_by JSON DEFAULT '[]'");
    }
    
    $checkLikedBy = $mysqli->query("SHOW COLUMNS FROM mini_projects LIKE 'liked_by'");
    if($checkLikedBy->num_rows == 0) {
        $mysqli->query("ALTER TABLE mini_projects ADD COLUMN liked_by JSON DEFAULT '[]'");
    }
    
    $checkLikedBy = $mysqli->query("SHOW COLUMNS FROM hobby_projects LIKE 'liked_by'");
    if($checkLikedBy->num_rows == 0) {
        $mysqli->query("ALTER TABLE hobby_projects ADD COLUMN liked_by JSON DEFAULT '[]'");
    }
    
    $checkStmt = $mysqli->prepare("SELECT profile_completed FROM student WHERE usn = ?");
    $checkStmt->bind_param("s", $_SESSION['usn']);
    $checkStmt->execute();
    $result = $checkStmt->get_result();
    $userData = $result->fetch_assoc();
    $checkStmt->close();
    
    if($userData['profile_completed'] == 0) {
        $showProfilePopup = true;
    }
}

// ---------------- HANDLE PROFILE UPDATE ----------------
if(isset($_POST['update_profile'])) {
    $usn = $_SESSION['usn'];
    $mobile = $_POST['mobile'] ?? '';
    $dob = $_POST['dob'] ?? '';
    $pemail = $_POST['pemail'] ?? '';
    $fmobile = $_POST['fmobile'] ?? '';
    $mmobile = $_POST['mmobile'] ?? '';
    $hobbies = $_POST['hobbies'] ?? '';
    $hobby_category = $_POST['hobby_category'] ?? '';
    $achievements = $_POST['achievements'] ?? '';
    $linkedin = $_POST['linkedin'] ?? '';
    $github = $_POST['github'] ?? '';
    $google_skillsboost = $_POST['google_skillsboost'] ?? '';
    
    // Handle file upload
    $profile_pic = '';
    if(isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] == 0) {
        $target_dir = "uploads/profile_pics/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        $extension = pathinfo($_FILES["profile_pic"]["name"], PATHINFO_EXTENSION);
        $profile_pic = $target_dir . $usn . "_" . time() . "." . $extension;
        move_uploaded_file($_FILES["profile_pic"]["tmp_name"], $profile_pic);
        
        // Update with profile pic
        $updateQuery = "UPDATE student SET 
                        mobile = ?,
                        dob = ?,
                        pemail = ?,
                        fmobile = ?,
                        mmobile = ?,
                        abc = ?,
                        hobby_category = ?,
                        achievements = ?,
                        linkedin = ?,
                        google_skillsboost = ?,
                        github = ?,
                        profile_pic = ?,
                        profile_completed = 1
                        WHERE usn = ?";
        $stmt = $mysqli->prepare($updateQuery);
        $stmt->bind_param("sssssssssssss", $mobile, $dob, $pemail, $fmobile, $mmobile, $hobbies, $hobby_category, $achievements, $linkedin, $google_skillsboost, $github, $profile_pic, $usn);
    } else {
        // Update without profile pic
        $updateQuery = "UPDATE student SET 
                        mobile = ?,
                        dob = ?,
                        pemail = ?,
                        fmobile = ?,
                        mmobile = ?,
                        abc = ?,
                        hobby_category = ?,
                        achievements = ?,
                        linkedin = ?,
                        google_skillsboost = ?,
                        github = ?,
                        profile_completed = 1
                        WHERE usn = ?";
        $stmt = $mysqli->prepare($updateQuery);
        $stmt->bind_param("ssssssssssss", $mobile, $dob, $pemail, $fmobile, $mmobile, $hobbies, $hobby_category, $achievements, $linkedin, $google_skillsboost, $github, $usn);
    }
    
    if($stmt->execute()) {
        $_SESSION['profile_completed'] = 1;
        $message = "Profile updated successfully!";
        $message_type = "success";
        $showProfilePopup = false;
        
        // Redirect to refresh the page and remove modal
        header("Location: dashboard.php?page=dashboard&updated=1");
        exit();
    } else {
        $message = "Error updating profile: " . $stmt->error;
        $message_type = "danger";
    }
    $stmt->close();
}

// ---------------- FETCH STUDENT DATA FOR PROFILE ----------------
$studentData = [];
if($_SESSION['role'] == 'student') {
    $stmt = $mysqli->prepare("SELECT * FROM student WHERE usn = ?");
    $stmt->bind_param("s", $_SESSION['usn']);
    $stmt->execute();
    $result = $stmt->get_result();
    $studentData = $result->fetch_assoc();
    $stmt->close();
}

// ---------------- FETCH TOTAL MOOC COURSES ----------------
$usn = $_SESSION['usn'];
$stmt = $mysqli->prepare("SELECT COUNT(*) AS total FROM mooc WHERE usn=?");
$stmt->bind_param("s", $usn);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$totalMoocCourses = $result['total'] ?? 0;
$stmt->close();

// Extra curricular
$stmt = $mysqli->prepare("SELECT COUNT(*) AS total FROM participation WHERE usn=?");
$stmt->bind_param("s", $usn);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$extraCurricular = $result['total'] ?? 0;
$stmt->close();

// --- GET TOTAL LOGINS FROM userlogintable (All time) ---
$totalLogins = 0;
$stmt = $mysqli->prepare("SELECT COUNT(*) AS total FROM userlogintable WHERE user = ?");
$stmt->bind_param("s", $usn);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$totalLogins = $result['total'] ?? 0;
$stmt->close();

// --- GET LATEST LOGIN INFO ---
$latestLogin = null;
$stmt = $mysqli->prepare("SELECT * FROM userlogintable WHERE user = ? ORDER BY logintime DESC LIMIT 1");
$stmt->bind_param("s", $usn);
$stmt->execute();
$result = $stmt->get_result();
if($row = $result->fetch_assoc()) {
    $latestLogin = $row;
}
$stmt->close();

// --- GET LATE COMING COUNT FROM `late` table ---
$lateCount = 0;
$stmt = $mysqli->prepare("SELECT COUNT(*) AS total FROM `late` WHERE usn = ?");
$stmt->bind_param("s", $usn);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$lateCount = $result['total'] ?? 0;
$stmt->close();

// Count logins (session-based)
$_SESSION['loginCount'] = ($_SESSION['loginCount'] ?? 0) + 1;
$loginCount = $_SESSION['loginCount'];

// Get active page
$page = $_GET['page'] ?? 'dashboard';

// ---------------- HANDLE LIKE/UNLIKE FUNCTIONALITY ----------------
if(isset($_POST['toggle_like'])) {
    $project_id = $_POST['project_id'];
    $project_type = $_POST['project_type'];
    $usn = $_SESSION['usn'];
    
    // Determine which table to update
    $table = '';
    if($project_type == 'main') {
        $table = 'projects';
    } elseif($project_type == 'mini') {
        $table = 'mini_projects';
    } elseif($project_type == 'hobby') {
        $table = 'hobby_projects';
    }
    
    if($table) {
        // Get current liked_by and likes
        $stmt = $mysqli->prepare("SELECT liked_by, likes FROM $table WHERE tid = ?");
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $project = $result->fetch_assoc();
        $stmt->close();
        
        $liked_by = $project['liked_by'] ?? '[]';
        $likes = $project['likes'] ?? 0;
        
        // Decode JSON array
        $liked_users = json_decode($liked_by, true);
        if (!is_array($liked_users)) {
            $liked_users = [];
        }
        
        // Check if user already liked
        $user_index = array_search($usn, $liked_users);
        
        if ($user_index === false) {
            // User hasn't liked - ADD LIKE
            $liked_users[] = $usn;
            $likes++;
            $_SESSION['like_message'] = "Project liked successfully!";
        } else {
            // User already liked - REMOVE LIKE
            array_splice($liked_users, $user_index, 1);
            $likes--;
            $_SESSION['like_message'] = "Like removed successfully!";
        }
        
        // Encode back to JSON
        $liked_by_json = json_encode($liked_users);
        
        // Update the project
        $updateStmt = $mysqli->prepare("UPDATE $table SET likes = ?, liked_by = ? WHERE tid = ?");
        $updateStmt->bind_param("isi", $likes, $liked_by_json, $project_id);
        $updateStmt->execute();
        $updateStmt->close();
        
        $_SESSION['like_message_type'] = 'success';
    }
    
    // Redirect back to the same page with all parameters preserved
    $redirect_url = "dashboard.php?page=" . $page;
    if(isset($_GET['p'])) $redirect_url .= "&p=" . $_GET['p'];
    if(isset($_GET['search'])) $redirect_url .= "&search=" . urlencode($_GET['search']);
    if(isset($_GET['dept'])) $redirect_url .= "&dept=" . urlencode($_GET['dept']);
    if(isset($_GET['sort'])) $redirect_url .= "&sort=" . urlencode($_GET['sort']);
    
    header("Location: " . $redirect_url);
    exit();
}

// ---------------- HANDLE VIEW INCREMENT ----------------
if(isset($_GET['view_project'])) {
    $project_id = $_GET['view_project'];
    $project_type = $_GET['view_type'];
    $file = $_GET['file'] ?? '';
    
    // Determine which table to update
    $table = '';
    if($project_type == 'main') {
        $table = 'projects';
    } elseif($project_type == 'mini') {
        $table = 'mini_projects';
    } elseif($project_type == 'hobby') {
        $table = 'hobby_projects';
    }
    
    if($table) {
        // Increment views
        $stmt = $mysqli->prepare("UPDATE $table SET views = views + 1 WHERE tid = ?");
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
        $stmt->close();
        
        // Redirect to the file if it exists
        if(!empty($file) && file_exists($file)) {
            header("Location: " . $file);
            exit();
        }
    }
    
    // If no file or error, redirect back
    header("Location: dashboard.php?page=" . $page);
    exit();
}

// Pagination settings
$projectsPerPage = 5;
$currentPage = isset($_GET['p']) ? max(1, intval($_GET['p'])) : 1;
$offset = ($currentPage - 1) * $projectsPerPage;

// Search and filter parameters
$searchTerm = isset($_GET['search']) ? $_GET['search'] : '';
$deptFilter = isset($_GET['dept']) ? $_GET['dept'] : '';
$sortBy = isset($_GET['sort']) ? $_GET['sort'] : 'views DESC';

// Build WHERE clause for filtering
$whereClause = "1=1";
$searchParams = [];
$searchTypes = "";

if (!empty($searchTerm)) {
    $whereClause .= " AND (title LIKE ? OR name LIKE ? OR guide LIKE ? OR subject LIKE ?)";
    $searchParam = "%$searchTerm%";
    $searchParams = array_merge($searchParams, [$searchParam, $searchParam, $searchParam, $searchParam]);
    $searchTypes .= "ssss";
}

if (!empty($deptFilter)) {
    $whereClause .= " AND dept = ?";
    $searchParams[] = $deptFilter;
    $searchTypes .= "s";
}

$orderBy = "ORDER BY ";
switch($sortBy) {
    case 'likes':
        $orderBy .= "likes DESC";
        break;
    case 'newest':
        $orderBy .= "tid DESC";
        break;
    case 'oldest':
        $orderBy .= "tid ASC";
        break;
    default:
        $orderBy .= "views DESC";
}

// Fetch main projects
$main_projects = [];
$main_total = 0;

$countQuery = "SELECT COUNT(*) AS total FROM projects WHERE $whereClause";
$stmt = $mysqli->prepare($countQuery);
if (!empty($searchParams)) {
    $stmt->bind_param($searchTypes, ...$searchParams);
}
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$main_total = $result['total'];
$stmt->close();

$query = "SELECT tid, bid, usn, name, guide, type, title, subject, file, views, dept, year, log, likes, liked_by 
          FROM projects 
          WHERE $whereClause 
          $orderBy 
          LIMIT ? OFFSET ?";

$stmt = $mysqli->prepare($query);
$mainParams = $searchParams;
$mainTypes = $searchTypes;
$mainParams[] = $projectsPerPage;
$mainParams[] = $offset;
$mainTypes .= "ii";

if (!empty($mainParams)) {
    $stmt->bind_param($mainTypes, ...$mainParams);
}
$stmt->execute();
$result = $stmt->get_result();
while($row = $result->fetch_assoc()) {
    $main_projects[] = $row;
}
$stmt->close();

// Fetch mini projects
$mini_projects = [];
$mini_total = 0;

$countQuery = "SELECT COUNT(*) AS total FROM mini_projects WHERE $whereClause";
$stmt = $mysqli->prepare($countQuery);
if (!empty($searchParams)) {
    $stmt->bind_param($searchTypes, ...$searchParams);
}
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$mini_total = $result['total'];
$stmt->close();

$query = "SELECT tid, bid, usn, name, guide, type, title, subject, file, views, year, dept, likes, liked_by 
          FROM mini_projects 
          WHERE $whereClause 
          $orderBy 
          LIMIT ? OFFSET ?";

$stmt = $mysqli->prepare($query);
$miniParams = $searchParams;
$miniTypes = $searchTypes;
$miniParams[] = $projectsPerPage;
$miniParams[] = $offset;
$miniTypes .= "ii";

if (!empty($miniParams)) {
    $stmt->bind_param($miniTypes, ...$miniParams);
}
$stmt->execute();
$result = $stmt->get_result();
while($row = $result->fetch_assoc()) {
    $mini_projects[] = $row;
}
$stmt->close();

// Fetch hobby projects
$hobby_projects = [];
$hobby_total = 0;

$countQuery = "SELECT COUNT(*) AS total FROM hobby_projects WHERE $whereClause";
$stmt = $mysqli->prepare($countQuery);
if (!empty($searchParams)) {
    $stmt->bind_param($searchTypes, ...$searchParams);
}
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$hobby_total = $result['total'];
$stmt->close();

$query = "SELECT tid, bid, usn, name, guide, type, title, subject, file, views, year, dept, likes, liked_by 
          FROM hobby_projects 
          WHERE $whereClause 
          $orderBy 
          LIMIT ? OFFSET ?";

$stmt = $mysqli->prepare($query);
$hobbyParams = $searchParams;
$hobbyTypes = $searchTypes;
$hobbyParams[] = $projectsPerPage;
$hobbyParams[] = $offset;
$hobbyTypes .= "ii";

if (!empty($hobbyParams)) {
    $stmt->bind_param($hobbyTypes, ...$hobbyParams);
}
$stmt->execute();
$result = $stmt->get_result();
while($row = $result->fetch_assoc()) {
    $hobby_projects[] = $row;
}
$stmt->close();

// Fetch AICTE activities
$aicte_data = [];
$aicte_total = 0;

$aicte_where = "1=1";
$aicte_params = [];
$aicte_types = "";

if(!empty($searchTerm)) {
    $aicte_where .= " AND usn LIKE ?";
    $aicte_params[] = "%$searchTerm%";
    $aicte_types .= "s";
}

$count_query = "SELECT COUNT(*) AS total FROM activity WHERE $aicte_where";
$stmt = $mysqli->prepare($count_query);
if($stmt) {
    if(!empty($aicte_params)) {
        $stmt->bind_param($aicte_types, ...$aicte_params);
    }
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $aicte_total = $result['total'];
    $stmt->close();
}

$aicte_query = "SELECT id, usn, a1t, a2t, a3t, a4t, a5t, file, created_at 
               FROM activity 
               WHERE $aicte_where
               ORDER BY created_at DESC 
               LIMIT ? OFFSET ?";
$stmt = $mysqli->prepare($aicte_query);
if($stmt) {
    if(!empty($aicte_params)) {
        $aicte_params[] = $projectsPerPage;
        $aicte_params[] = $offset;
        $aicte_types .= "ii";
        $stmt->bind_param($aicte_types, ...$aicte_params);
    } else {
        $stmt->bind_param("ii", $projectsPerPage, $offset);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) {
        $aicte_data[] = $row;
    }
    $stmt->close();
}

$main_total_pages = ceil($main_total / $projectsPerPage);
$mini_total_pages = ceil($mini_total / $projectsPerPage);
$hobby_total_pages = ceil($hobby_total / $projectsPerPage);
$aicte_total_pages = ceil($aicte_total / $projectsPerPage);

$main_start = ($currentPage - 1) * $projectsPerPage + 1;
$main_end = min($currentPage * $projectsPerPage, $main_total);
$mini_start = ($currentPage - 1) * $projectsPerPage + 1;
$mini_end = min($currentPage * $projectsPerPage, $mini_total);
$hobby_start = ($currentPage - 1) * $projectsPerPage + 1;
$hobby_end = min($currentPage * $projectsPerPage, $hobby_total);
$aicte_start = ($currentPage - 1) * $projectsPerPage + 1;
$aicte_end = min($currentPage * $projectsPerPage, $aicte_total);

// Get AI Insights Data
$usn = $_SESSION['usn'];

// 1. Predict gatepass for tomorrow
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$day_of_week = date('l', strtotime($tomorrow));

$stmt = $mysqli->prepare("SELECT COUNT(*) as count FROM gatepass WHERE usn = ? AND DAYNAME(date) = ?");
$stmt->bind_param("ss", $usn, $day_of_week);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$history_on_this_day = $result['count'] ?? 0;
$stmt->close();

if($history_on_this_day > 2) {
    $prediction = "HIGH (you often apply on $day_of_week)";
} elseif($history_on_this_day > 0) {
    $prediction = "MEDIUM (you've applied on $day_of_week before)";
} else {
    $prediction = "LOW (no history on $day_of_week)";
}

// 2. Trending MOOC
$trending_mooc = "Introduction to AI";
try {
    $stmt = $mysqli->prepare("SELECT title, COUNT(*) as count FROM mooc GROUP BY title ORDER BY count DESC LIMIT 1");
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $trending_mooc = $result['title'] ?? 'Introduction to AI';
    $stmt->close();
} catch(Exception $e) {
    $trending_mooc = "Introduction to AI";
}

// 3. Your MOOC count
$total_mooc = 0;
try {
    $stmt = $mysqli->prepare("SELECT COUNT(*) as total FROM mooc WHERE usn = ?");
    $stmt->bind_param("s", $usn);
    $stmt->execute();
    $total_mooc = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
    $stmt->close();
} catch(Exception $e) {
    $total_mooc = 0;
}

// 4. Participation stats
$total_participation = 0;
try {
    $stmt = $mysqli->prepare("SELECT COUNT(*) as total FROM participation WHERE usn = ?");
    $stmt->bind_param("s", $usn);
    $stmt->execute();
    $total_participation = $stmt->get_result()->fetch_assoc()['total'] ?? 0;
    $stmt->close();
} catch(Exception $e) {
    $total_participation = 0;
}

// Hobby categories dropdown options
$hobby_categories = [
    'Sports',
    'Music',
    'Dance',
    'Drawing/Painting',
    'Photography',
    'Coding/Programming',
    'Reading/Writing',
    'Gaming',
    'Cooking',
    'Gardening',
    'Traveling',
    'Yoga/Meditation',
    'Volunteering',
    'Debating',
    'Theater/Drama',
    'Film Making',
    'Robotics',
    'Astronomy',
    'Chess',
    'Others'
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>GENESIS Dashboard</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <style>
    :root {
      --primary: #7c3aed;
      --secondary: #3b82f6;
      --success: #10b981;
      --warning: #f59e0b;
      --danger: #ef4444;
      --info: #06b6d4;
      --light: #f8fafc;
      --dark: #1e293b;
    }
    
    body {
      background: linear-gradient(-45deg, #f3f4f6, #e8ebf0, #fefefe, #e6e6fa);
      background-size: 400% 400%;
      animation: gradientBG 15s ease infinite;
      min-height: 100vh;
      overflow-x: hidden;
      font-family: 'Segoe UI', sans-serif;
    }
    
    @keyframes gradientBG {
      0% {background-position: 0% 50%;}
      50% {background-position: 100% 50%;}
      100% {background-position: 0% 50%;}
    }
    
    .wrapper { display: flex; min-height: 100vh; }

    /* Sidebar */
    .sidebar {
      width: 260px;
      background: linear-gradient(180deg, var(--primary), var(--secondary));
      color: #fff;
      transition: transform 0.3s ease-in-out;
      flex-shrink: 0;
      box-shadow: 5px 0 15px rgba(0,0,0,0.2);
      z-index: 1051;
      position: relative;
      overflow-y: auto;
    }

    .sidebar::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" preserveAspectRatio="none"><path d="M0,0 L100,0 L100,100 Z" fill="rgba(255,255,255,0.05)"/></svg>');
      background-size: cover;
      pointer-events: none;
    }

    .sidebar h4 {
      text-align: center;
      padding: 20px;
      margin: 0;
      font-weight: bold;
      letter-spacing: 1px;
      color: #fff;
      position: relative;
      z-index: 1;
    }

    .sidebar a {
      display: flex;
      align-items: center;
      color: #e0e7ff;
      padding: 15px 20px;
      text-decoration: none;
      font-weight: 500;
      transition: all 0.3s ease;
      border-left: 4px solid transparent;
      border-radius: 12px;
      margin: 4px 8px;
      position: relative;
      z-index: 1;
    }

    .sidebar a i {
      margin-right: 10px;
      width: 20px;
      text-align: center;
    }

    .sidebar a:hover,
    .sidebar a.active {
      background: rgba(255, 255, 255, 0.15);
      color: #fff;
      border-left: 4px solid #3b82f6;
      box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
      padding-left: 16px;
      transition: all 0.3s ease;
    }

    @media (max-width: 991px) {
      .sidebar {
        position: fixed;
        top: 0;
        left: 0;
        height: 100%;
        transform: translateX(-100%);
      }
      .sidebar.active {
        transform: translateX(0);
      }
    }

    .overlay {
      display: none;
      position: fixed;
      top: 0; left: 0;
      width: 100%; height: 100%;
      background: rgba(0,0,0,0.4);
      z-index: 1050;
    }
    .overlay.active {
      display: block;
    }

    .content {
      flex-grow: 1;
      padding: 20px;
      overflow-y: auto;
    }

    .navbar-custom {
      background: linear-gradient(90deg, var(--secondary), #1e3a8a);
      color: #fff;
      border-radius: 15px;
      margin-bottom: 20px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.2);
      display: flex;
      align-items: center;
      padding: 15px 20px;
    }
    
    .navbar-custom .navbar-brand {
      color: #fff;
      font-weight: bold;
      letter-spacing: 1px;
      font-size: 1.2rem;
    }
    
    .navbar-custom .btn {
      background-color: rgba(255, 255, 255, 0.2);
      border: 1px solid rgba(255, 255, 255, 0.3);
      color: #fff;
      transition: all 0.3s ease;
    }
    
    .navbar-custom .btn:hover {
      background-color: rgba(255, 255, 255, 0.3);
      transform: translateY(-2px);
    }

    .card-custom {
      border-radius: 20px;
      padding: 20px;
      color: #fff;
      box-shadow: 0 5px 20px rgba(0,0,0,0.1);
      transition: transform 0.3s ease, box-shadow 0.3s ease;
      position: relative;
      overflow: hidden;
      height: 100%;
    }
    
    .card-custom::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: linear-gradient(135deg, rgba(255,255,255,0.1), rgba(255,255,255,0));
      z-index: 0;
    }
    
    .card-custom > * {
      position: relative;
      z-index: 1;
    }
    
    .card-custom:hover {
      transform: translateY(-8px) scale(1.03);
      box-shadow: 0 12px 30px rgba(0,0,0,0.2);
    }
    
    .gradient-1 { background: linear-gradient(135deg, #c084fc, #e9d5ff); color: #222; }
    .gradient-2 { background: linear-gradient(135deg, #a5f3fc, #38bdf8); color: #222; }
    .gradient-3 { background: linear-gradient(135deg, #fdba74, #f97316); color: #222; }
    .gradient-4 { background: linear-gradient(135deg, #bbf7d0, #22c55e); color: #222; }
    .gradient-5 { background: linear-gradient(135deg, #fef08a, #facc15); color: #222; }
    .gradient-6 { background: linear-gradient(135deg, #bae6fd, #60a5fa); color: #222; }
    
    .card-icon {
      font-size: 2.5rem;
      margin-bottom: 15px;
      opacity: 0.8;
    }
    
    .card-title {
      font-weight: 600;
      margin-bottom: 10px;
    }
    
    .card-value {
      font-size: 1.8rem;
      font-weight: 700;
      margin-bottom: 5px;
    }
    
    .card-description {
      font-size: 0.9rem;
      opacity: 0.8;
    }
    
    .card-btn {
      margin-top: 15px;
      border-radius: 50px;
      font-weight: 600;
      padding: 8px 20px;
      transition: all 0.3s ease;
    }
    
    .project-buttons {
      display: flex;
      flex-direction: column;
      gap: 10px;
      margin-top: 15px;
    }
    
    .project-btn {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 12px 15px;
      border-radius: 10px;
      background: rgba(255, 255, 255, 0.2);
      color: #fff;
      text-decoration: none;
      transition: all 0.3s ease;
      border: none;
      width: 100%;
      text-align: left;
    }
    
    .project-btn:hover {
      background: rgba(255, 255, 255, 0.3);
      transform: translateX(5px);
    }
    
    .project-btn i {
      font-size: 1.2rem;
    }
    
    .project-table-container {
      background: #fff;
      border-radius: 15px;
      overflow: hidden;
      box-shadow: 0 5px 15px rgba(0,0,0,0.1);
      width: 100%;
      max-height: calc(100vh - 250px);
      display: flex;
      flex-direction: column;
    }
    
    .project-table-wrapper {
      flex: 1;
      overflow: auto;
    }
    
    .project-table {
      width: 100%;
      min-width: 100%;
      margin-bottom: 0;
    }
    
    .project-table th {
      background: linear-gradient(90deg, var(--primary), var(--secondary));
      color: white;
      border: none;
      padding: 12px 15px;
      white-space: nowrap;
      position: sticky;
      top: 0;
      z-index: 10;
    }
    
    .project-table td {
      padding: 12px 15px;
      vertical-align: middle;
      white-space: nowrap;
      border-bottom: 1px solid #dee2e6;
    }
    
    .project-table tbody tr:last-child td {
      border-bottom: none;
    }
    
    .like-btn {
      background: none;
      border: none;
      color: #999;
      font-size: 1.2rem;
      transition: all 0.3s ease;
      cursor: pointer;
      padding: 5px 10px;
    }
    
    .like-btn:hover {
      transform: scale(1.2);
      color: var(--danger);
    }
    
    .like-btn.liked {
      color: var(--danger);
    }
    
    .like-btn i {
      pointer-events: none;
    }
    
    .view-btn {
      background: none;
      border: 1px solid var(--primary);
      color: var(--primary);
      font-size: 0.9rem;
      padding: 5px 10px;
      border-radius: 5px;
      transition: all 0.3s ease;
      text-decoration: none;
      display: inline-block;
    }
    
    .view-btn:hover {
      background: var(--primary);
      color: white;
    }
    
    .search-filter {
      background: #fff;
      border-radius: 15px;
      padding: 20px;
      margin-bottom: 20px;
      box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    }
    
    .page-title {
      color: var(--dark);
      margin-bottom: 20px;
      font-weight: 700;
      position: relative;
      padding-bottom: 10px;
    }
    
    .page-title::after {
      content: '';
      position: absolute;
      bottom: 0;
      left: 0;
      width: 60px;
      height: 4px;
      background: linear-gradient(90deg, var(--primary), var(--secondary));
      border-radius: 2px;
    }

    .pagination-container {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 15px 20px;
      background: #f8f9fa;
      border-top: 1px solid #dee2e6;
    }
    
    .pagination-info {
      color: #6c757d;
      font-size: 0.9rem;
    }
    
    .pagination-buttons {
      display: flex;
      gap: 10px;
    }
    
    .pagination-buttons .btn {
      border-radius: 8px;
      padding: 8px 16px;
      font-weight: 500;
    }

    .compact-table th,
    .compact-table td {
        padding: 8px 10px;
        font-size: 0.875rem;
        white-space: normal;
        word-wrap: break-word;
    }

    .compact-table th {
        background: linear-gradient(90deg, var(--primary), var(--secondary));
        color: white;
        font-weight: 600;
    }

    .activity-cell {
        max-width: 150px;
        min-width: 120px;
    }

    .custom-dropdown {
      position: relative;
      display: inline-block;
    }

    .custom-dropdown-menu {
      display: none;
      position: absolute;
      top: 100%;
      right: 0;
      min-width: 200px;
      padding: 0.5rem 0;
      margin-top: 0.5rem;
      background-color: #fff;
      border: 1px solid rgba(0,0,0,0.15);
      border-radius: 0.5rem;
      box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.175);
      z-index: 9999;
    }

    .custom-dropdown-menu.show {
      display: block;
    }

    .custom-dropdown-menu .dropdown-item {
      display: block;
      width: 100%;
      padding: 0.5rem 1.5rem;
      clear: both;
      font-weight: 400;
      color: #212529;
      text-align: inherit;
      text-decoration: none;
      white-space: nowrap;
      background-color: transparent;
      border: 0;
    }

    .custom-dropdown-menu .dropdown-item:hover {
      background-color: #f8f9fa;
    }

    .custom-dropdown-menu .dropdown-divider {
      height: 0;
      margin: 0.5rem 0;
      overflow: hidden;
      border-top: 1px solid #e9ecef;
    }

    .custom-dropdown-menu .text-danger:hover {
      background-color: #fee2e2;
    }

    .btn-custom-dropdown {
      background-color: rgba(255, 255, 255, 0.2);
      border: 1px solid rgba(255, 255, 255, 0.3);
      color: #fff;
      transition: all 0.3s ease;
      display: flex;
      align-items: center;
      gap: 5px;
    }

    .btn-custom-dropdown:hover {
      background-color: rgba(255, 255, 255, 0.3);
      transform: translateY(-2px);
    }

    .btn-custom-dropdown i {
      margin-right: 5px;
    }

    /* Profile Modal Styles */
    .modal-content-enhanced {
        border-radius: 20px;
        border: none;
        overflow: hidden;
    }

    .modal-header-enhanced {
        background: linear-gradient(135deg, var(--primary), var(--secondary));
        color: white;
        padding: 20px 25px;
        border: none;
    }

    .modal-header-enhanced h5 {
        font-size: 1.3rem;
        font-weight: 600;
    }

    .modal-body-enhanced {
        padding: 25px;
        background: #f8fafc;
    }

    .profile-pic-wrapper {
        position: relative;
        width: 120px;
        height: 120px;
        margin: 0 auto 20px;
        cursor: pointer;
    }

    .profile-pic-preview {
        width: 120px;
        height: 120px;
        border-radius: 50%;
        border: 4px solid var(--primary);
        overflow: hidden;
        box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        background: #f0f0f0;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 3rem;
        color: #999;
    }

    .profile-pic-preview img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .profile-pic-upload {
        position: absolute;
        bottom: 5px;
        right: 5px;
        background: var(--primary);
        color: white;
        width: 35px;
        height: 35px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.3s ease;
        border: 2px solid white;
    }

    .profile-pic-upload:hover {
        background: var(--secondary);
        transform: scale(1.1);
    }

    .form-label-enhanced {
        font-weight: 600;
        color: var(--dark);
        margin-bottom: 5px;
        font-size: 0.9rem;
    }

    .form-label-enhanced i {
        color: var(--primary);
        margin-right: 5px;
    }

    .form-control-enhanced {
        border: 2px solid #e2e8f0;
        border-radius: 10px;
        padding: 10px 15px;
        transition: all 0.3s ease;
    }

    .form-control-enhanced:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(124, 58, 237, 0.1);
        outline: none;
    }

    .section-title {
        color: var(--primary);
        font-size: 1.1rem;
        font-weight: 600;
        margin: 20px 0 15px;
        padding-bottom: 8px;
        border-bottom: 2px dashed #e2e8f0;
    }

    .btn-save-profile {
        background: linear-gradient(135deg, var(--primary), var(--secondary));
        color: white;
        border: none;
        border-radius: 10px;
        padding: 12px 25px;
        font-weight: 600;
        transition: all 0.3s ease;
        width: 100%;
    }

    .btn-save-profile:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(124, 58, 237, 0.3);
    }
    
    /* Profile page styles */
    .profile-card {
        background: white;
        border-radius: 20px;
        padding: 30px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    }
    
    .profile-header {
        text-align: center;
        margin-bottom: 30px;
    }
    
    .profile-avatar {
        width: 150px;
        height: 150px;
        border-radius: 50%;
        border: 5px solid var(--primary);
        margin: 0 auto 20px;
        overflow: hidden;
    }
    
    .profile-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    
    .profile-info-item {
        padding: 15px;
        border-bottom: 1px solid #e2e8f0;
    }
    
    .profile-info-item:last-child {
        border-bottom: none;
    }
    
    .profile-info-label {
        font-weight: 600;
        color: var(--primary);
        margin-bottom: 5px;
    }
    
    .profile-info-value {
        color: var(--dark);
        font-size: 1.1rem;
    }
    
    /* New styles for achievements */
    .achievement-badge {
        display: inline-block;
        background: linear-gradient(135deg, #fbbf24, #f59e0b);
        color: white;
        padding: 3px 10px;
        border-radius: 20px;
        font-size: 0.8rem;
        margin-right: 5px;
        margin-bottom: 5px;
    }
    
    /* Login History Modal Styles */
    .login-history-table {
        min-width: 500px;
    }
    
    .login-history-table th {
        background: linear-gradient(90deg, var(--primary), var(--secondary));
        color: white;
        padding: 12px;
        position: sticky;
        top: 0;
    }
    
    .login-history-table td {
        padding: 10px 12px;
        vertical-align: middle;
    }
  </style>
</head>
<body>
  <div class="wrapper">
    <!-- Sidebar -->
    <div class="sidebar">
      <h4>GENESIS</h4>
      <a href="?page=dashboard" class="<?= $page=='dashboard'?'active':'' ?>"><i class="fas fa-home"></i> Dashboard</a>
      <a href="dashboard.php?page=gatepass" class="<?= $page=='gatepass'?'active':'' ?>"><i class="fas fa-id-card"></i> Gate Pass</a>
      <a href="dashboard.php?page=mooc" class="<?= $page=='mooc'?'active':'' ?>"><i class="fas fa-book"></i> MOOC Courses</a>
      <a href="dashboard.php?page=participation" class="<?= $page=='participation'?'active':'' ?>"><i class="fas fa-users"></i> Participation</a>
      <a href="dashboard.php?page=materials" class="<?= $page=='materials'?'active':'' ?>"><i class="fas fa-file-alt"></i> Course Materials</a>
      <a href="dashboard.php?page=aicte" class="<?= $page=='aicte'?'active':'' ?>"><i class="fas fa-star"></i> AICTE Activity</a>
      <a href="dashboard.php?page=project-participation" class="<?= $page=='project-participation'?'active':'' ?>"><i class="fas fa-clipboard-list"></i> Project Participation</a>
      <a href="dashboard.php?page=internship" class="<?= $page=='internship'?'active':'' ?>"><i class="fas fa-chalkboard-teacher"></i> Internship</a>
      <a href="dashboard.php?page=results" class="<?= $page=='results'?'active':'' ?>"><i class="fas fa-graduation-cap"></i> VTU Results</a>
      <a href="dashboard.php?page=feedback" class="<?= $page=='certificates'?'active':'' ?>"><i class="fas fa-certificate"></i> Certificates</a>
      <a href="dashboard.php?page=assignment" class="<?= $page=='assignment'?'active':'' ?>"><i class="fas fa-book"></i> Assignment Tracker</a>
      <a href="dashboard.php?page=copyrights" class="<?= $page=='copyrights'?'active':'' ?>"><i class="fas fa-clipboard-list"></i> Copyrights</a>
      <a href="dashboard.php?page=about" class="<?= $page=='about'?'active':'' ?>"><i class="fas fa-info-circle"></i> About GENESIS</a>
    </div>

    <div class="overlay" id="overlay"></div>

    <div class="content">
      <nav class="navbar navbar-custom px-3">
        <button class="btn d-lg-none me-2" id="menu-toggle"><i class="fas fa-bars"></i></button>
        <a class="navbar-brand" href="#">
          <i class="fas fa-gem me-2"></i>Welcome to GENESIS<br>
          <small><?= htmlspecialchars($_SESSION['name']); ?></small>
        </a>

        <div class="custom-dropdown ms-auto">
          <button class="btn btn-custom-dropdown" id="profileDropdownBtn">
            <i class="fas fa-user-circle"></i> <?= htmlspecialchars($_SESSION['name']); ?>
            <i class="fas fa-chevron-down" style="font-size: 0.8rem; margin-left: 5px;"></i>
          </button>
          <div class="custom-dropdown-menu" id="profileDropdownMenu">
            <a class="dropdown-item" href="?page=profile">
              <i class="fas fa-user-circle me-2"></i>View Profile
            </a>
            <a class="dropdown-item" href="?page=edit-profile">
              <i class="fas fa-edit me-2"></i>Edit Profile
            </a>
            <div class="dropdown-divider"></div>
            <a class="dropdown-item text-danger" href="logout.php">
              <i class="fas fa-sign-out-alt me-2"></i>Logout
            </a>
          </div>
        </div>
      </nav>

      <?php if(isset($_SESSION['like_message'])): ?>
        <div class="alert alert-<?= $_SESSION['like_message_type'] ?> alert-dismissible fade show" role="alert">
          <?= $_SESSION['like_message'] ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php 
        unset($_SESSION['like_message']);
        unset($_SESSION['like_message_type']);
        ?>
      <?php endif; ?>

      <?php if($message): ?>
        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
          <?= $message ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <?php if(isset($_GET['updated'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
          <i class="fas fa-check-circle me-2"></i>Profile updated successfully! Welcome to GENESIS.
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>

      <!-- Page Content -->
      <?php if($page=='dashboard'): ?>
        <div class="row g-4">
          <div class="col-md-4">
            <div class="card-custom gradient-1">
              <i class="fas fa-book card-icon"></i>
              <div class="card-title">Total MOOC Courses</div>
              <div class="card-value"><?= $totalMoocCourses ?></div>
              <div class="card-description">Enrolled in current semester</div>
              <a href="dashboard.php?page=mooc" class="btn card-btn" style="background: rgba(0,0,0,0.1); color: #222; text-decoration: none;">View Details</a>
            </div>
          </div>
          
          <div class="col-md-4">
            <div class="card-custom gradient-2">
              <i class="fas fa-running card-icon"></i>
              <div class="card-title">Extra Curricular</div>
              <div class="card-value"><?= $extraCurricular ?></div>
              <div class="card-description">Activities participated</div>
              <a href="dashboard.php?page=participation" class="btn card-btn" style="background: rgba(0,0,0,0.1); color: #222; text-decoration: none;">View Activities</a>
            </div>
          </div>
 
          <!-- Total Logins Count Card -->
          <div class="col-md-4">
            <div class="card-custom" style="background: linear-gradient(135deg, #f43f5e, #ec4899);">
              <i class="fas fa-chart-line card-icon"></i>
              <div class="card-title">Your Login Count To GENESIS</div>
              <div class="card-value"><?= $totalLogins ?></div>
              <div class="card-description">Your last login to GENESIS!! </div>
              <?php if($latestLogin): ?>
                  <i class="fas fa-clock me-1"></i> <?= date('h:i A', strtotime($latestLogin['logintime'])) ?><br>
                <?php else: ?>
                  <i class="fas fa-info-circle"></i> This is Your First login !!!
                <?php endif; ?>
                 <div class="card-description"><?= $latestLogin ? date('d M Y', strtotime($latestLogin['logintime'])) : 'No previous login records' ?></div>
            </div>
          </div>

          <!-- Late Coming Card -->
          <div class="col-md-4">
            <div class="card-custom" style="background: linear-gradient(135deg, #f97316, #facc15);">
              <i class="fas fa-clock card-icon"></i>
              <div class="card-title">Late Coming</div>
              <div class="card-value"><?= $lateCount ?></div>
              <div class="card-description">Late entries recorded</div>
            </div>
          </div>
          
          <!-- AI Insights Card -->
          <div class="col-md-4">
            <div class="card-custom" style="background: linear-gradient(135deg, #f67ba4, #e62083, #9e1140);">
                <i class="fas fa-robot card-icon"></i>
                <div class="card-title">GENEI ASSISTANT!!!🤖💖</div>
                <div class="card-description" style="font-size: 0.9rem;">
                    <div class="mb-2">
                        <strong>🔮 Tomorrow's Gatepass:</strong> <?= $prediction ?>
                    </div>
                    <div class="mb-2">
                        <strong>📚 Trending MOOC:</strong> <?= htmlspecialchars($trending_mooc) ?>
                    </div>
                    <div class="mb-2">
                        <strong>✅ Your MOOCs:</strong> <?= $total_mooc ?> enrolled
                    </div>
                    <div class="mb-2">
                        <strong>🎯 Participation:</strong> <?= $total_participation ?> events
                    </div>
                </div>
                <button class="btn card-btn" onclick="toggleChatbot()" style="background: rgba(255,255,255,0.2); color: white; border: 1px solid white;">
                    <i class="fas fa-comment me-2"></i>Ask AI Assistant
                </button>
            </div>
          </div>
          
          <div class="col-md-4">
            <div class="card-custom gradient-4">
              <i class="fas fa-star card-icon"></i>
              <div class="card-title">AICTE Reports</div>
              <div class="card-description">Updated reports available</div>
              <a href="?page=aicte_reports" class="btn card-btn" style="background: rgba(0,0,0,0.1); color: #222; text-decoration: none;">Check Reports</a>
            </div>
          </div>
          
          <div class="col-md-4">
            <div class="card-custom gradient-5">
              <i class="fas fa-file-alt card-icon"></i>
              <div class="card-title">Course Materials</div>
              <div class="card-value">Resources</div>
              <div class="card-description">Download notes and resources</div>
              <a href="?page=materials" class="btn card-btn" style="background: rgba(0,0,0,0.1); color: #222; text-decoration: none;">Access Materials</a>
            </div>
          </div>
          
          <div class="col-md-4">
            <div class="card-custom gradient-6">
              <i class="fas fa-project-diagram card-icon"></i>
              <div class="card-title">View Projects</div>
              <div class="card-value">Explore</div>
              <div class="card-description">Browse all student projects</div>
              <div class="project-buttons">
                <a href="?page=main-projects" class="project-btn">
                  <span>Main Projects</span>
                  <i class="fas fa-arrow-right"></i>
                </a>
                <a href="?page=mini-projects" class="project-btn">
                  <span>Mini Projects</span>
                  <i class="fas fa-arrow-right"></i>
                </a>  
                <a href="?page=hobby-projects" class="project-btn">
                  <span>Hobby Projects</span>
                  <i class="fas fa-arrow-right"></i>
                </a>
              </div>
            </div>
          </div>
        </div>
        
      <?php elseif($page=='profile'): ?>
        <div class="profile-card">
          <div class="profile-header">
            <div class="profile-avatar">
              <?php if(!empty($studentData['profile_pic']) && file_exists($studentData['profile_pic'])): ?>
                <img src="<?= htmlspecialchars($studentData['profile_pic']) ?>" alt="Profile Picture">
              <?php else: ?>
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['name']) ?>&background=7c3aed&color=fff&size=150" alt="Profile Picture">
              <?php endif; ?>
            </div>
            <h2><?= htmlspecialchars($studentData['name'] ?? $_SESSION['name']) ?></h2>
            <p class="text-muted"><?= htmlspecialchars($studentData['usn'] ?? $_SESSION['usn']) ?></p>
          </div>
          
          <div class="row">
            <div class="col-md-6">
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fas fa-phone me-2"></i>Mobile Number</div>
                <div class="profile-info-value"><?= !empty($studentData['mobile']) ? htmlspecialchars($studentData['mobile']) : '<span class="text-danger">Not provided</span>' ?></div>
              </div>
              
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fas fa-calendar me-2"></i>Date of Birth</div>
                <div class="profile-info-value"><?= !empty($studentData['dob']) ? htmlspecialchars($studentData['dob']) : '<span class="text-danger">Not provided</span>' ?></div>
              </div>
              
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fas fa-envelope me-2"></i>Personal Email</div>
                <div class="profile-info-value"><?= !empty($studentData['pemail']) ? htmlspecialchars($studentData['pemail']) : '<span class="text-danger">Not provided</span>' ?></div>
              </div>
              
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fas fa-envelope me-2"></i>College Email</div>
                <div class="profile-info-value"><?= !empty($studentData['email']) ? htmlspecialchars($studentData['email']) : 'Not provided' ?></div>
              </div>
              
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fab fa-github me-2"></i>GitHub Profile</div>
                <div class="profile-info-value">
                    <?php if(!empty($studentData['github'])): ?>
                        <a href="<?= htmlspecialchars($studentData['github']) ?>" target="_blank">View Profile</a>
                    <?php else: ?>
                        <span class="text-muted">Not provided</span>
                    <?php endif; ?>
                </div>
            </div>

              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fab fa-google me-2"></i>Google SkillsBoost</div>
                <div class="profile-info-value">
                  <?php if(!empty($studentData['google_skillsboost'])): ?>
                    <a href="<?= htmlspecialchars($studentData['google_skillsboost']) ?>" target="_blank">View Profile</a>
                  <?php else: ?>
                    <span class="text-muted">Not provided</span>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            
            <div class="col-md-6">
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fas fa-male me-2"></i>Father's Mobile</div>
                <div class="profile-info-value"><?= !empty($studentData['fmobile']) ? htmlspecialchars($studentData['fmobile']) : '<span class="text-danger">Not provided</span>' ?></div>
              </div>
              
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fas fa-female me-2"></i>Mother's Mobile</div>
                <div class="profile-info-value"><?= !empty($studentData['mmobile']) ? htmlspecialchars($studentData['mmobile']) : '<span class="text-danger">Not provided</span>' ?></div>
              </div>
              
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fas fa-heart me-2"></i>Hobbies</div>
                <div class="profile-info-value"><?= !empty($studentData['abc']) ? htmlspecialchars($studentData['abc']) : '<span class="text-danger">Not provided</span>' ?></div>
              </div>
              
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fas fa-tag me-2"></i>Hobby Category</div>
                <div class="profile-info-value"><?= !empty($studentData['hobby_category']) ? htmlspecialchars($studentData['hobby_category']) : '<span class="text-muted">Not specified</span>' ?></div>
              </div>
              
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fas fa-trophy me-2"></i>Achievements</div>
                <div class="profile-info-value">
                  <?php if(!empty($studentData['achievements'])): ?>
                    <?php 
                    $achievements = explode("\n", $studentData['achievements']);
                    foreach($achievements as $achievement) {
                        if(trim($achievement)) {
                            echo '<span class="achievement-badge">' . htmlspecialchars(trim($achievement)) . '</span>';
                        }
                    }
                    ?>
                  <?php else: ?>
                    <span class="text-muted">No achievements listed</span>
                  <?php endif; ?>
                </div>
              </div>
              
              <div class="profile-info-item">
                <div class="profile-info-label"><i class="fab fa-linkedin me-2"></i>LinkedIn</div>
                <div class="profile-info-value">
                  <?php if(!empty($studentData['linkedin'])): ?>
                    <a href="<?= htmlspecialchars($studentData['linkedin']) ?>" target="_blank">View Profile</a>
                  <?php else: ?>
                    <span class="text-muted">Not provided</span>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
        </div>
        
      <?php elseif($page=='edit-profile'): ?>
        <div class="profile-card">
          <h3 class="mb-4">Edit Profile</h3>
          <form method="POST" enctype="multipart/form-data">
            <div class="row">
              <div class="col-md-12 text-center mb-4">
                <div class="profile-avatar" style="width: 150px; height: 150px; margin: 0 auto;">
                  <?php if(!empty($studentData['profile_pic']) && file_exists($studentData['profile_pic'])): ?>
                    <img src="<?= htmlspecialchars($studentData['profile_pic']) ?>" id="editProfilePreview" style="width:100%; height:100%; object-fit:cover;">
                  <?php else: ?>
                    <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['name']) ?>&background=7c3aed&color=fff&size=150" id="editProfilePreview" style="width:100%; height:100%; object-fit:cover;">
                  <?php endif; ?>
                </div>
                <div class="mt-2">
                  <label for="edit_profile_pic" class="btn btn-sm btn-primary">
                    <i class="fas fa-camera me-2"></i>Change Photo
                  </label>
                  <input type="file" class="d-none" id="edit_profile_pic" name="profile_pic" accept="image/*" onchange="previewEditImage(this)">
                </div>
              </div>
              
              <div class="col-md-6 mb-3">
                <label class="form-label">Mobile Number</label>
                <input type="tel" class="form-control" name="mobile" value="<?= htmlspecialchars($studentData['mobile'] ?? '') ?>" pattern="[0-9]{10}" maxlength="10">
              </div>
              
              <div class="col-md-6 mb-3">
                <label class="form-label">Date of Birth</label>
                <input type="date" class="form-control" name="dob" value="<?= htmlspecialchars($studentData['dob'] ?? '') ?>">
              </div>
              
              <div class="col-md-6 mb-3">
                <label class="form-label">Personal Email</label>
                <input type="email" class="form-control" name="pemail" value="<?= htmlspecialchars($studentData['pemail'] ?? '') ?>">
              </div>
              
              <div class="col-md-6 mb-3">
                <label class="form-label">Father's Mobile</label>
                <input type="tel" class="form-control" name="fmobile" value="<?= htmlspecialchars($studentData['fmobile'] ?? '') ?>" pattern="[0-9]{10}" maxlength="10">
              </div>
              
              <div class="col-md-6 mb-3">
                <label class="form-label">Mother's Mobile</label>
                <input type="tel" class="form-control" name="mmobile" value="<?= htmlspecialchars($studentData['mmobile'] ?? '') ?>" pattern="[0-9]{10}" maxlength="10">
              </div>
              
              <div class="col-md-6 mb-3">
                <label class="form-label">LinkedIn Profile</label>
                <input type="url" class="form-control" name="linkedin" value="<?= htmlspecialchars($studentData['linkedin'] ?? '') ?>" placeholder="https://linkedin.com/in/username">
              </div>
              
              <div class="col-md-6 mb-3">
                <label class="form-label"><i class="fab fa-github me-2"></i>GitHub Profile</label>
                <input type="url" class="form-control" name="github" value="<?= htmlspecialchars($studentData['github'] ?? '') ?>" placeholder="https://github.com/username">
                <small class="text-muted">Optional: Add your GitHub profile link</small>
            </div>

              <div class="col-md-6 mb-3">
                <label class="form-label">Google SkillsBoost</label>
                <input type="url" class="form-control" name="google_skillsboost" value="<?= htmlspecialchars($studentData['google_skillsboost'] ?? '') ?>" placeholder="https://google.com/skillsboost/profile">
              </div>
              
              <div class="col-md-6 mb-3">
                <label class="form-label">Hobbies</label>
                <input type="text" class="form-control" name="hobbies" value="<?= htmlspecialchars($studentData['abc'] ?? '') ?>" placeholder="e.g., Reading, Coding, Sports">
              </div>
              
              <div class="col-md-6 mb-3">
                <label class="form-label">Hobby Category</label>
                <select class="form-control" name="hobby_category">
                    <option value="">-- Select Category (Optional) --</option>
                    <?php foreach($hobby_categories as $category): ?>
                        <option value="<?= htmlspecialchars($category) ?>" <?= ($studentData['hobby_category'] ?? '') == $category ? 'selected' : '' ?>><?= htmlspecialchars($category) ?></option>
                    <?php endforeach; ?>
                </select>
              </div>
              
              <div class="col-md-12 mb-3">
                <label class="form-label">Achievements (One per line)</label>
                <textarea class="form-control" name="achievements" rows="4" placeholder="e.g., Won first prize in Coding Competition 2023&#10;State level Chess Champion&#10;Published research paper in IEEE"><?= htmlspecialchars($studentData['achievements'] ?? '') ?></textarea>
                <small class="text-muted">Enter each achievement on a new line</small>
              </div>
              
              <div class="col-md-12">
                <button type="submit" name="update_profile" class="btn btn-primary">Update Profile</button>
                <a href="?page=profile" class="btn btn-secondary">Cancel</a>
              </div>
            </div>
          </form>
        </div>
        
      <?php elseif($page=='aicte_reports'): ?>
        <h3 class="page-title">AICTE Activity Reports</h3>
        
        <div class="search-filter">
            <form method="GET" action="dashboard.php">
                <input type="hidden" name="page" value="aicte_reports">
                <div class="row">
                    <div class="col-md-6">
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                            <input type="text" class="form-control" name="search" placeholder="Search by USN..." value="<?= htmlspecialchars($searchTerm) ?>">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Search</button>
                            <a href="dashboard.php?page=aicte_reports" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        
        <div class="project-table-container">
            <div class="project-table-wrapper table-responsive">
                <table class="table table-hover project-table compact-table">
                    <thead>
                        <tr>
                            <th>SI</th>
                            <th>USN</th>
                            <th>Activity 1</th>
                            <th>Activity 2</th>
                            <th>Activity 3</th>
                            <th>Activity 4</th>
                            <th>Activity 5</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(!empty($aicte_data)): ?>
                            <?php $serial = $aicte_start; ?>
                            <?php foreach($aicte_data as $activity): ?>
                                <tr>
                                    <td><?= $serial++ ?></td>
                                    <td><?= htmlspecialchars($activity['usn']) ?></td>
                                    <td><?= !empty($activity['a1t']) ? htmlspecialchars($activity['a1t']) : '-' ?></td>
                                    <td><?= !empty($activity['a2t']) ? htmlspecialchars($activity['a2t']) : '-' ?></td>
                                    <td><?= !empty($activity['a3t']) ? htmlspecialchars($activity['a3t']) : '-' ?></td>
                                    <td><?= !empty($activity['a4t']) ? htmlspecialchars($activity['a4t']) : '-' ?></td>
                                    <td><?= !empty($activity['a5t']) ? htmlspecialchars($activity['a5t']) : '-' ?></td>
                                    <td>
                                        <?php if(!empty($activity['file'])): ?>
                                            <a href="/genesis/activity/<?= htmlspecialchars($activity['file']) ?>" class="btn btn-sm btn-outline-primary" target="_blank">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center">No AICTE activity reports found</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
      
            <div class="pagination-container">
                <div class="pagination-info">
                    Showing <?= $aicte_start ?> to <?= $aicte_end ?> of <?= $aicte_total ?> entries
                </div>
                <div class="pagination-buttons">
                    <?php if($currentPage > 1): ?>
                        <a href="dashboard.php?page=aicte_reports&p=<?= $currentPage-1 ?>" class="btn btn-outline-primary">
                            <i class="fas fa-chevron-left me-1"></i> Previous
                        </a>
                    <?php endif; ?>
                    
                    <?php if($currentPage < $aicte_total_pages): ?>
                        <a href="dashboard.php?page=aicte_reports&p=<?= $currentPage+1 ?>" class="btn btn-outline-primary">
                            Next <i class="fas fa-chevron-right ms-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

      <?php elseif($page=='main-projects'): ?>
        <h3 class="page-title">Main Projects</h3>
        
        <div class="search-filter">
          <form method="GET" action="dashboard.php">
            <input type="hidden" name="page" value="main-projects">
            <div class="row">
              <div class="col-md-6">
                <div class="input-group">
                  <span class="input-group-text"><i class="fas fa-search"></i></span>
                  <input type="text" class="form-control" name="search" placeholder="Search projects..." value="<?= htmlspecialchars($searchTerm) ?>">
                </div>
              </div>
              <div class="col-md-3">
                <select class="form-select" name="dept">
                  <option value="">All Departments</option>
                  <option value="AIML" <?= $deptFilter == 'AIML' ? 'selected' : '' ?>>AIML</option>
                  <option value="AIDS" <?= $deptFilter == 'AIDS' ? 'selected' : '' ?>>AIDS</option>
                  <option value="CSE" <?= $deptFilter == 'CSE' ? 'selected' : '' ?>>CSE</option>
                  <option value="ISE" <?= $deptFilter == 'ISE' ? 'selected' : '' ?>>ISE</option>
                  <option value="EEE" <?= $deptFilter == 'EEE' ? 'selected' : '' ?>>EEE</option>
                  <option value="ECE" <?= $deptFilter == 'ECE' ? 'selected' : '' ?>>ECE</option>
                </select>
              </div>
              <div class="col-md-3">
                <select class="form-select" name="sort">
                  <option value="views" <?= $sortBy == 'views' ? 'selected' : '' ?>>Most Viewed</option>
                  <option value="likes" <?= $sortBy == 'likes' ? 'selected' : '' ?>>Most Liked</option>
                  <option value="newest" <?= $sortBy == 'newest' ? 'selected' : '' ?>>Newest First</option>
                  <option value="oldest" <?= $sortBy == 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                </select>
              </div>
            </div>
            <div class="mt-3">
              <button type="submit" class="btn btn-primary">Apply Filters</button>
              <a href="dashboard.php?page=main-projects" class="btn btn-secondary">Reset</a>
            </div>
          </form>
        </div>
        
        <div class="project-table-container">
          <div class="project-table-wrapper">
            <table class="table table-hover project-table" id="mainTable">
              <thead>
                <tr>
                  <th>Project Title</th>
                  <th>Student Name</th>
                  <th>Guide</th>
                  <th>Type</th>
                  <th>Subject</th>
                  <th>Department</th>
                  <th>Year</th>
                  <th>Views</th>
                  <th>Likes</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if(!empty($main_projects)): ?>
                  <?php foreach($main_projects as $project): ?>
                    <?php 
                    $liked_by = json_decode($project['liked_by'] ?? '[]', true);
                    $user_liked = in_array($_SESSION['usn'], $liked_by);
                    ?>
                    <tr>
                      <td><?= htmlspecialchars($project['title']) ?></td>
                      <td><?= htmlspecialchars($project['name']) ?></td>
                      <td><?= htmlspecialchars($project['guide']) ?></td>
                      <td><?= htmlspecialchars($project['type']) ?></td>
                      <td><?= htmlspecialchars($project['subject']) ?></td>
                      <td><?= htmlspecialchars($project['dept']) ?></td>
                      <td><?= htmlspecialchars($project['year']) ?></td>
                      <td><?= htmlspecialchars($project['views']) ?></td>
                      <td><?= htmlspecialchars($project['likes']) ?></td>
                      <td>
                        <form method="POST" style="display: inline-block;">
                          <input type="hidden" name="project_id" value="<?= $project['tid'] ?>">
                          <input type="hidden" name="project_type" value="main">
                          <button type="submit" name="toggle_like" class="like-btn" style="color: <?= $user_liked ? '#ef4444' : '#999' ?>;">
                            <i class="<?= $user_liked ? 'fas' : 'far' ?> fa-heart"></i>
                          </button>
                        </form>
                        <?php if(!empty($project['file'])): ?>
                          <a href="/genesis/projects/uploads/<?= strtolower(htmlspecialchars($project['dept'])) ?>/<?= htmlspecialchars($project['file']) ?>" class="view-btn" target="_blank">
                            <i class="fas fa-eye"></i> View
                          </a>
                        <?php else: ?>
                          <button class="view-btn" disabled>
                            <i class="fas fa-eye-slash"></i> No File
                          </button>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="10" class="text-center">No main projects found</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
          
          <div class="pagination-container">
            <div class="pagination-info">
              Showing <?= $main_start ?> to <?= $main_end ?> of <?= $main_total ?> entries
            </div>
            <div class="pagination-buttons">
              <?php if($currentPage > 1): ?>
                <a href="dashboard.php?page=main-projects&p=<?= $currentPage-1 ?>&search=<?= urlencode($searchTerm) ?>&dept=<?= urlencode($deptFilter) ?>&sort=<?= urlencode($sortBy) ?>" class="btn btn-outline-primary">
                  <i class="fas fa-chevron-left me-1"></i> Previous
                </a>
              <?php endif; ?>
              
              <?php if($currentPage < $main_total_pages): ?>
                <a href="dashboard.php?page=main-projects&p=<?= $currentPage+1 ?>&search=<?= urlencode($searchTerm) ?>&dept=<?= urlencode($deptFilter) ?>&sort=<?= urlencode($sortBy) ?>" class="btn btn-outline-primary">
                  Next <i class="fas fa-chevron-right ms-1"></i>
                </a>
              <?php endif; ?>
            </div>
          </div>
        </div>
        
      <?php elseif($page=='mini-projects'): ?>
        <h3 class="page-title">Mini Projects</h3>
        
        <div class="search-filter">
          <form method="GET" action="dashboard.php">
            <input type="hidden" name="page" value="mini-projects">
            <div class="row">
              <div class="col-md-6">
                <div class="input-group">
                  <span class="input-group-text"><i class="fas fa-search"></i></span>
                  <input type="text" class="form-control" name="search" placeholder="Search projects..." value="<?= htmlspecialchars($searchTerm) ?>">
                </div>
              </div>
              <div class="col-md-3">
                <select class="form-select" name="dept">
                  <option value="">All Departments</option>
                  <option value="AIML" <?= $deptFilter == 'AIML' ? 'selected' : '' ?>>AIML</option>
                  <option value="AIDS" <?= $deptFilter == 'AIDS' ? 'selected' : '' ?>>AIDS</option>
                  <option value="CSE" <?= $deptFilter == 'CSE' ? 'selected' : '' ?>>CSE</option>
                  <option value="ISE" <?= $deptFilter == 'ISE' ? 'selected' : '' ?>>ISE</option>
                  <option value="EEE" <?= $deptFilter == 'EEE' ? 'selected' : '' ?>>EEE</option>
                  <option value="ECE" <?= $deptFilter == 'ECE' ? 'selected' : '' ?>>ECE</option>
                </select>
              </div>
              <div class="col-md-3">
                <select class="form-select" name="sort">
                  <option value="views" <?= $sortBy == 'views' ? 'selected' : '' ?>>Most Viewed</option>
                  <option value="likes" <?= $sortBy == 'likes' ? 'selected' : '' ?>>Most Liked</option>
                  <option value="newest" <?= $sortBy == 'newest' ? 'selected' : '' ?>>Newest First</option>
                  <option value="oldest" <?= $sortBy == 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                </select>
              </div>
            </div>
            <div class="mt-3">
              <button type="submit" class="btn btn-primary">Apply Filters</button>
              <a href="dashboard.php?page=mini-projects" class="btn btn-secondary">Reset</a>
            </div>
          </form>
        </div>
        
        <div class="project-table-container">
          <div class="project-table-wrapper">
            <table class="table table-hover project-table" id="miniTable">
              <thead>
                <tr>
                  <th>Project Title</th>
                  <th>Student Name</th>
                  <th>Guide</th>
                  <th>Type</th>
                  <th>Subject</th>
                  <th>Department</th>
                  <th>Year</th>
                  <th>Views</th>
                  <th>Likes</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if(!empty($mini_projects)): ?>
                  <?php foreach($mini_projects as $project): ?>
                    <?php 
                    $liked_by = json_decode($project['liked_by'] ?? '[]', true);
                    $user_liked = in_array($_SESSION['usn'], $liked_by);
                    ?>
                    <tr>
                      <td><?= htmlspecialchars($project['title']) ?></td>
                      <td><?= htmlspecialchars($project['name']) ?></td>
                      <td><?= htmlspecialchars($project['guide']) ?></td>
                      <td><?= htmlspecialchars($project['type']) ?></td>
                      <td><?= htmlspecialchars($project['subject']) ?></td>
                      <td><?= htmlspecialchars($project['dept']) ?></td>
                      <td><?= htmlspecialchars($project['year']) ?></td>
                      <td><?= htmlspecialchars($project['views']) ?></td>
                      <td><?= htmlspecialchars($project['likes']) ?></td>
                      <td>
                        <form method="POST" style="display: inline-block;">
                          <input type="hidden" name="project_id" value="<?= $project['tid'] ?>">
                          <input type="hidden" name="project_type" value="mini">
                          <button type="submit" name="toggle_like" class="like-btn" style="color: <?= $user_liked ? '#ef4444' : '#999' ?>;">
                            <i class="<?= $user_liked ? 'fas' : 'far' ?> fa-heart"></i>
                          </button>
                        </form>
                        <?php if(!empty($project['file'])): ?>
                          <a href="/genesis/projects/uploads/<?= strtolower(htmlspecialchars($project['dept'])) ?>/<?= htmlspecialchars($project['file']) ?>" class="view-btn" target="_blank">
                            <i class="fas fa-eye"></i> View
                          </a>
                        <?php else: ?>
                          <button class="view-btn" disabled>
                            <i class="fas fa-eye-slash"></i> No File
                          </button>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="10" class="text-center">No mini projects found</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
          
          <div class="pagination-container">
            <div class="pagination-info">
              Showing <?= $mini_start ?> to <?= $mini_end ?> of <?= $mini_total ?> entries
            </div>
            <div class="pagination-buttons">
              <?php if($currentPage > 1): ?>
                <a href="dashboard.php?page=mini-projects&p=<?= $currentPage-1 ?>&search=<?= urlencode($searchTerm) ?>&dept=<?= urlencode($deptFilter) ?>&sort=<?= urlencode($sortBy) ?>" class="btn btn-outline-primary">
                  <i class="fas fa-chevron-left me-1"></i> Previous
                </a>
              <?php endif; ?>
              
              <?php if($currentPage < $mini_total_pages): ?>
                <a href="dashboard.php?page=mini-projects&p=<?= $currentPage+1 ?>&search=<?= urlencode($searchTerm) ?>&dept=<?= urlencode($deptFilter) ?>&sort=<?= urlencode($sortBy) ?>" class="btn btn-outline-primary">
                  Next <i class="fas fa-chevron-right ms-1"></i>
                </a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      
      <?php elseif($page=='hobby-projects'): ?>
        <h3 class="page-title">Hobby Projects</h3>
        
        <div class="search-filter">
          <form method="GET" action="dashboard.php">
            <input type="hidden" name="page" value="hobby-projects">
            <div class="row">
              <div class="col-md-6">
                <div class="input-group">
                  <span class="input-group-text"><i class="fas fa-search"></i></span>
                  <input type="text" class="form-control" name="search" placeholder="Search projects..." value="<?= htmlspecialchars($searchTerm) ?>">
                </div>
              </div>
              <div class="col-md-3">
                <select class="form-select" name="dept">
                  <option value="">All Departments</option>
                  <option value="AIML" <?= $deptFilter == 'AIML' ? 'selected' : '' ?>>AIML</option>
                  <option value="AIDS" <?= $deptFilter == 'AIDS' ? 'selected' : '' ?>>AIDS</option>
                  <option value="CSE" <?= $deptFilter == 'CSE' ? 'selected' : '' ?>>CSE</option>
                  <option value="ISE" <?= $deptFilter == 'ISE' ? 'selected' : '' ?>>ISE</option>
                  <option value="EEE" <?= $deptFilter == 'EEE' ? 'selected' : '' ?>>EEE</option>
                  <option value="ECE" <?= $deptFilter == 'ECE' ? 'selected' : '' ?>>ECE</option>
                </select>
              </div>
              <div class="col-md-3">
                <select class="form-select" name="sort">
                  <option value="views" <?= $sortBy == 'views' ? 'selected' : '' ?>>Most Viewed</option>
                  <option value="likes" <?= $sortBy == 'likes' ? 'selected' : '' ?>>Most Liked</option>
                  <option value="newest" <?= $sortBy == 'newest' ? 'selected' : '' ?>>Newest First</option>
                  <option value="oldest" <?= $sortBy == 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                </select>
              </div>
            </div>
            <div class="mt-3">
              <button type="submit" class="btn btn-primary">Apply Filters</button>
              <a href="dashboard.php?page=hobby-projects" class="btn btn-secondary">Reset</a>
            </div>
          </form>
        </div>
        
        <div class="project-table-container">
          <div class="project-table-wrapper">
            <table class="table table-hover project-table" id="hobbyTable">
              <thead>
                <tr>
                  <th>Project Title</th>
                  <th>Student Name</th>
                  <th>Guide</th>
                  <th>Type</th>
                  <th>Subject</th>
                  <th>Department</th>
                  <th>Year</th>
                  <th>Views</th>
                  <th>Likes</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if(!empty($hobby_projects)): ?>
                  <?php foreach($hobby_projects as $project): ?>
                    <?php 
                    $liked_by = json_decode($project['liked_by'] ?? '[]', true);
                    $user_liked = in_array($_SESSION['usn'], $liked_by);
                    ?>
                    <tr>
                      <td><?= htmlspecialchars($project['title']) ?></td>
                      <td><?= htmlspecialchars($project['name']) ?></td>
                      <td><?= htmlspecialchars($project['guide']) ?></td>
                      <td><?= htmlspecialchars($project['type']) ?></td>
                      <td><?= htmlspecialchars($project['subject']) ?></td>
                      <td><?= htmlspecialchars($project['dept']) ?></td>
                      <td><?= htmlspecialchars($project['year']) ?></td>
                      <td><?= htmlspecialchars($project['views']) ?></td>
                      <td><?= htmlspecialchars($project['likes']) ?></td>
                      <td>
                        <form method="POST" style="display: inline-block;">
                          <input type="hidden" name="project_id" value="<?= $project['tid'] ?>">
                          <input type="hidden" name="project_type" value="hobby">
                          <button type="submit" name="toggle_like" class="like-btn" style="color: <?= $user_liked ? '#ef4444' : '#999' ?>;">
                            <i class="<?= $user_liked ? 'fas' : 'far' ?> fa-heart"></i>
                          </button>
                        </form>
                        <?php if(!empty($project['file'])): ?>
                          <a href="/genesis/projects/uploads/<?= strtolower(htmlspecialchars($project['dept'])) ?>/<?= htmlspecialchars($project['file']) ?>" class="view-btn" target="_blank">
                            <i class="fas fa-eye"></i> View
                          </a>
                        <?php else: ?>
                          <button class="view-btn" disabled>
                            <i class="fas fa-eye-slash"></i> No File
                          </button>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="10" class="text-center">No hobby projects found</td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
          
          <div class="pagination-container">
            <div class="pagination-info">
              Showing <?= $hobby_start ?> to <?= $hobby_end ?> of <?= $hobby_total ?> entries
            </div>
            <div class="pagination-buttons">
              <?php if($currentPage > 1): ?>
                <a href="dashboard.php?page=hobby-projects&p=<?= $currentPage-1 ?>&search=<?= urlencode($searchTerm) ?>&dept=<?= urlencode($deptFilter) ?>&sort=<?= urlencode($sortBy) ?>" class="btn btn-outline-primary">
                  <i class="fas fa-chevron-left me-1"></i> Previous
                </a>
              <?php endif; ?>
              
              <?php if($currentPage < $hobby_total_pages): ?>
                <a href="dashboard.php?page=hobby-projects&p=<?= $currentPage+1 ?>&search=<?= urlencode($searchTerm) ?>&dept=<?= urlencode($deptFilter) ?>&sort=<?= urlencode($sortBy) ?>" class="btn btn-outline-primary">
                  Next <i class="fas fa-chevron-right ms-1"></i>
                </a>
              <?php endif; ?>
            </div>
          </div>
        </div>
        
      <?php else: ?>
        <?php
        // Include other pages
        if($page=='gatepass') include "gatepass.php";
        elseif($page=='mooc') include "mooc/mooc.php";
        elseif($page=='participation') include "participation/participation.php";
        elseif($page=='materials') echo "<h3>Course Materials</h3><p>Coming soon...</p>";
        elseif($page=='aicte') include "activity/activity.php";
        elseif($page=='project-participation') include "Projects/projects.php";
        elseif($page=='internship') include "internship/internship.php";
        elseif($page=='results') include "vturesults/vturesults.php";
        elseif($page=='assignment') include "assignment/assignment.php";
        elseif($page=='feedback') include "event_dashboard/feedback_form.php";
        elseif($page=='participants') include "event_dashboard/add_participant.php";
        elseif($page=='copyrights') include "copyrights/copyrights.php";
        elseif($page=='about') include "about.php";
        ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- PROFILE UPDATE MODAL - Appears only on first index -->
  <?php if($showProfilePopup): ?>
  <style>
    .modal-backdrop {
      z-index: 1040 !important;
    }
    #profileUpdateModal {
      z-index: 1050 !important;
      display: block !important;
      background: rgba(0,0,0,0.5) !important;
    }
    #profileUpdateModal .modal-dialog {
      transform: none !important;
      margin-top: 50px !important;
    }
    body.modal-open {
      overflow: hidden !important;
      padding-right: 0 !important;
    }
  </style>
  
  <div class="modal show" id="profileUpdateModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-modal="true" role="dialog" style="display: block; background: rgba(0,0,0,0.5);">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content" style="border-radius: 20px; border: none; overflow: hidden;">
        <div class="modal-header" style="background: linear-gradient(135deg, #7c3aed, #3b82f6); color: white; padding: 20px 25px; border: none;">
          <h5 class="modal-title">
            <i class="fas fa-user-edit me-2"></i> Complete Your Profile - First Time Setup
          </h5>
          <div class="text-white-50 small">
            Please fill in your details to continue
          </div>
        </div>
        <div class="modal-body" style="padding: 25px; background: #f8fafc;">
          <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i> 
            Welcome to GENESIS! This is a one-time profile setup. Please complete your information.
          </div>
          
          <form id="profileUpdateForm" method="POST" enctype="multipart/form-data" action="">
            <!-- Profile Picture -->
            <div class="text-center mb-4">
              <div class="position-relative" style="width: 120px; height: 120px; margin: 0 auto; cursor: pointer;" onclick="document.getElementById('profile_pic').click()">
                <div style="width: 120px; height: 120px; border-radius: 50%; border: 4px solid #7c3aed; overflow: hidden; box-shadow: 0 5px 15px rgba(0,0,0,0.2); background: #f0f0f0;">
                  <img id="profilePreview" src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['name']) ?>&background=7c3aed&color=fff&size=120" style="width: 100%; height: 100%; object-fit: cover;" alt="Profile Preview">
                </div>
                <div style="position: absolute; bottom: 5px; right: 5px; background: #7c3aed; color: white; width: 35px; height: 35px; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; border: 2px solid white;">
                  <i class="fas fa-camera"></i>
                </div>
              </div>
              <input type="file" class="d-none" id="profile_pic" name="profile_pic" accept="image/*" onchange="previewImage(this)">
              <small class="text-muted d-block mt-2">Click to upload profile picture (optional)</small>
            </div>

            <!-- Personal Details -->
            <h6 style="color: #7c3aed; font-size: 1.1rem; font-weight: 600; margin: 20px 0 15px; padding-bottom: 8px; border-bottom: 2px dashed #e2e8f0;">
              <i class="fas fa-user me-2"></i>Personal Information
            </h6>
            <div class="row">
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-user text-primary me-2"></i>Full Name</label>
                <input type="text" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" value="<?= htmlspecialchars($_SESSION['name']) ?>" readonly disabled>
              </div>
              
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-id-card text-primary me-2"></i>USN</label>
                <input type="text" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" value="<?= htmlspecialchars($_SESSION['usn']) ?>" readonly disabled>
              </div>
              
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-calendar text-primary me-2"></i>Date of Birth *</label>
                <input type="date" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="dob" id="dob" required>
              </div>
              
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-phone text-primary me-2"></i>Mobile Number *</label>
                <input type="tel" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="mobile" id="mobile" pattern="[0-9]{10}" maxlength="10" placeholder="10-digit mobile number" required>
              </div>
              
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-envelope text-primary me-2"></i>Personal Email *</label>
                <input type="email" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="pemail" id="pemail" placeholder="your.personal@email.com" required>
              </div>
              
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fab fa-linkedin text-primary me-2"></i>LinkedIn Profile</label>
                <input type="url" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="linkedin" id="linkedin" placeholder="https://linkedin.com/in/username">
              </div>
              
              <div class="col-md-6 mb-3">
                  <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fab fa-github text-primary me-2"></i>GitHub Profile (Optional)</label>
                  <input type="url" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="github" id="github" placeholder="https://github.com/username">
              </div>

              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fab fa-google text-primary me-2"></i>Google SkillsBoost</label>
                <input type="url" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="google_skillsboost" id="google_skillsboost" placeholder="https://google.com/skillsboost/profile">
              </div>
            </div>

            <!-- Parent Details -->
            <h6 style="color: #7c3aed; font-size: 1.1rem; font-weight: 600; margin: 20px 0 15px; padding-bottom: 8px; border-bottom: 2px dashed #e2e8f0;">
              <i class="fas fa-users me-2"></i>Parent / Guardian Details
            </h6>
            <div class="row">
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-male text-primary me-2"></i>Father's Mobile *</label>
                <input type="tel" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="fmobile" id="fmobile" pattern="[0-9]{10}" maxlength="10" placeholder="10-digit mobile" required>
              </div>
              
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-female text-primary me-2"></i>Mother's Mobile *</label>
                <input type="tel" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="mmobile" id="mmobile" pattern="[0-9]{10}" maxlength="10" placeholder="10-digit mobile" required>
              </div>
            </div>

            <!-- Hobbies & Interests -->
            <h6 style="color: #7c3aed; font-size: 1.1rem; font-weight: 600; margin: 20px 0 15px; padding-bottom: 8px; border-bottom: 2px dashed #e2e8f0;">
              <i class="fas fa-heart me-2"></i>Hobbies & Achievements
            </h6>
            <div class="row">
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-pen text-primary me-2"></i>Hobbies *</label>
                <input type="text" class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="hobbies" id="hobbies" placeholder="e.g., Reading, Coding, Sports, Music" required>
              </div>
              
              <div class="col-md-6 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-tag text-primary me-2"></i>Hobby Category</label>
                <select class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="hobby_category" id="hobby_category">
                    <option value="">-- Select Category (Optional) --</option>
                    <?php foreach($hobby_categories as $category): ?>
                        <option value="<?= htmlspecialchars($category) ?>"><?= htmlspecialchars($category) ?></option>
                    <?php endforeach; ?>
                </select>
              </div>
              
              <div class="col-md-12 mb-3">
                <label style="font-weight: 600; color: #1e293b; margin-bottom: 5px;"><i class="fas fa-trophy text-primary me-2"></i>Achievements (Optional)</label>
                <textarea class="form-control" style="border: 2px solid #e2e8f0; border-radius: 10px; padding: 10px 15px;" name="achievements" id="achievements" rows="3" placeholder="e.g., Won first prize in Coding Competition 2023&#10;State level Chess Champion"></textarea>
                <small class="text-muted">Enter each achievement on a new line</small>
              </div>
            </div>

            <input type="hidden" name="update_profile" value="1">
          </form>
        </div>
        <div class="modal-footer bg-light" style="padding: 15px 25px;">
          <button type="button" class="btn btn-secondary" disabled>
            <i class="fas fa-lock me-2"></i>Complete profile to continue
          </button>
          <button type="button" class="btn" style="background: linear-gradient(135deg, #7c3aed, #3b82f6); color: white; border: none; border-radius: 10px; padding: 12px 25px; font-weight: 600;" id="saveProfileBtn" onclick="submitProfileForm()">
            <i class="fas fa-save me-2"></i>Save & Continue
          </button>
        </div>
      </div>
    </div>
  </div>
  
  <script>
    // Force modal to show and prevent closing
    document.addEventListener('DOMContentLoaded', function() {
      document.body.classList.add('modal-open');
      
      // Create backdrop if needed
      if (!document.querySelector('.modal-backdrop')) {
        var backdrop = document.createElement('div');
        backdrop.className = 'modal-backdrop fade show';
        document.body.appendChild(backdrop);
      }
      
      // Prevent clicking outside
      document.getElementById('profileUpdateModal').addEventListener('click', function(e) {
        e.stopPropagation();
      });
    });
  </script>
  <?php endif; ?>

  <!-- Login History Modal -->
  <div class="modal fade" id="loginHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content" style="border-radius: 20px;">
        <div class="modal-header" style="background: linear-gradient(135deg, #7c3aed, #3b82f6); color: white;">
          <h5 class="modal-title">
            <i class="fas fa-history me-2"></i>Login History
          </h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" style="padding: 0;">
          <div class="table-responsive">
            <table class="table table-hover mb-0 login-history-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Date & Time</th>
                  <th>IP Address</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody id="loginHistoryBody">
                <tr>
                  <td colspan="4" class="text-center">Loading...</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      <?php if($showProfilePopup): ?>
        // Disable scrolling when modal is open
        document.body.style.overflow = 'hidden';
      <?php endif; ?>

      // Custom Dropdown Toggle
      const dropdownBtn = document.getElementById('profileDropdownBtn');
      const dropdownMenu = document.getElementById('profileDropdownMenu');
      
      if (dropdownBtn && dropdownMenu) {
        dropdownBtn.addEventListener('click', function(e) {
          e.preventDefault();
          e.stopPropagation();
          dropdownMenu.classList.toggle('show');
        });
        
        document.addEventListener('click', function(e) {
          if (!dropdownBtn.contains(e.target) && !dropdownMenu.contains(e.target)) {
            dropdownMenu.classList.remove('show');
          }
        });
      }
      
      // Sidebar toggle
      const menuToggle = document.getElementById("menu-toggle");
      const sidebar = document.querySelector(".sidebar");
      const overlay = document.getElementById("overlay");

      if (menuToggle && sidebar && overlay) {
        menuToggle.addEventListener("click", function(e) {
          e.preventDefault();
          sidebar.classList.toggle("active");
          overlay.classList.toggle("active");
        });

        overlay.addEventListener("click", function() {
          sidebar.classList.remove("active");
          overlay.classList.remove("active");
        });
      }
    });

    // Image preview for modal
    function previewImage(input) {
      if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
          document.getElementById('profilePreview').src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
      }
    }

    // Image preview for edit profile
    function previewEditImage(input) {
      if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
          document.getElementById('editProfilePreview').src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
      }
    }

    // Submit profile form
    function submitProfileForm() {
      // Validation - only required fields
      let isValid = true;
      const requiredFields = ['dob', 'mobile', 'pemail', 'fmobile', 'mmobile', 'hobbies'];
      
      requiredFields.forEach(field => {
        const input = document.getElementById(field);
        if (!input || !input.value) {
          if(input) {
            input.classList.add('is-invalid');
          }
          isValid = false;
        } else {
          input.classList.remove('is-invalid');
        }
      });
      
      if (!isValid) {
        alert('Please fill in all required fields (marked with *)');
        return;
      }
      
      // Mobile number validation
      const mobile = document.getElementById('mobile').value;
      if (mobile && !/^[0-9]{10}$/.test(mobile)) {
        alert('Please enter a valid 10-digit mobile number');
        document.getElementById('mobile').classList.add('is-invalid');
        return;
      }
      
      const fmobile = document.getElementById('fmobile').value;
      if (fmobile && !/^[0-9]{10}$/.test(fmobile)) {
        alert('Please enter a valid 10-digit father mobile number');
        document.getElementById('fmobile').classList.add('is-invalid');
        return;
      }
      
      const mmobile = document.getElementById('mmobile').value;
      if (mmobile && !/^[0-9]{10}$/.test(mmobile)) {
        alert('Please enter a valid 10-digit mother mobile number');
        document.getElementById('mmobile').classList.add('is-invalid');
        return;
      }
      
      // Submit
      document.getElementById('profileUpdateForm').submit();
    }

    // Show login history
    function showLoginHistory() {
      const modal = new bootstrap.Modal(document.getElementById('loginHistoryModal'));
      modal.show();
      
      // Fetch login history via AJAX
      fetch('get_login_history.php')
        .then(response => response.json())
        .then(data => {
          const tbody = document.getElementById('loginHistoryBody');
          tbody.innerHTML = '';
          
          if (data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center">No login records found</td></tr>';
          } else {
            data.forEach((login, index) => {
              const row = tbody.insertRow();
              const logoutStatus = login.logout ? 'Logged out' : 'Active Session';
              row.innerHTML = `
                <td>${index + 1}</td>
                <td>${new Date(login.logintime).toLocaleString()}</td>
                <td>${login.ipaddr || 'Unknown'}</td>
                <td><span class="badge ${login.logout ? 'bg-secondary' : 'bg-success'}">${logoutStatus}</span></td>
              `;
            });
          }
        })
        .catch(error => {
          console.error('Error:', error);
          document.getElementById('loginHistoryBody').innerHTML = '<tr><td colspan="4" class="text-center text-danger">Error loading history</td></tr>';
        });
    }

    window.addEventListener('resize', function() {
      const sidebar = document.querySelector(".sidebar");
      const overlay = document.getElementById("overlay");
      
      if (window.innerWidth > 991) {
        if (sidebar) sidebar.classList.remove("active");
        if (overlay) overlay.classList.remove("active");
      }
      
      const dropdownMenu = document.getElementById('profileDropdownMenu');
      if (dropdownMenu) {
        dropdownMenu.classList.remove('show');
      }
    });

    // Chatbot toggle function
    function toggleChatbot() {
        const panel = document.getElementById('chatbotPanel');
        if (panel) {
            panel.classList.toggle('open');
        } else {
            // If chatbot panel doesn't exist yet, reload to load it
            location.reload();
        }
    }
  </script>

  <!-- Include AI Chatbot -->
  <?php include_once "ai_chatbot.php"; ?>

</body>
</html>

<?php
ob_end_flush();
?>