<?php
session_start();
include_once __DIR__ . "/config/dbconfig.php";

$error = $success = "";

// Function to detect device type
function getDeviceType() {
    $user_agent = $_SERVER['HTTP_USER_AGENT'];
    
    $mobile_keywords = ['Mobile', 'Android', 'iPhone', 'iPad', 'iPod', 'BlackBerry', 'Windows Phone', 'Opera Mini', 'IEMobile'];
    $tablet_keywords = ['iPad', 'Tablet', 'Kindle', 'Silk', 'PlayBook'];
    
    foreach ($tablet_keywords as $keyword) {
        if (stripos($user_agent, $keyword) !== false) {
            return 'Tablet';
        }
    }
    
    foreach ($mobile_keywords as $keyword) {
        if (stripos($user_agent, $keyword) !== false) {
            return 'Mobile';
        }
    }
    
    return 'Desktop';
}

// LOGIN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $identifier = trim($_POST['identifier'] ?? '');
    $password = trim($_POST['password'] ?? '');
    
    if (!empty($identifier) && !empty($password)) {
        // Check student table
        $stmt = $mysqli->prepare("SELECT usn, name, password, department, profile_completed FROM student WHERE usn = ?");
        $stmt->bind_param("s", $identifier);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $db_password = $user['password'];
            
            // Check both hashed and plain text passwords
            if (password_verify($password, $db_password) || $password === $db_password) {
                $_SESSION['usn'] = $user['usn'];
                $_SESSION['name'] = $user['name'];
                $_SESSION['role'] = 'student';
                $_SESSION['department'] = $user['department'];
                $_SESSION['profile_completed'] = $user['profile_completed'] ?? 0;
                
                // Get device type and IP address
                $device_type = getDeviceType();
                $ip_address = $_SERVER['REMOTE_ADDR'];
                
                // Insert login record into userlogintable
                $log_stmt = $mysqli->prepare("INSERT INTO userlogintable (user, ipaddr, logout, logintime) VALUES (?, ?, NULL, NOW())");
                $log_stmt->bind_param("ss", $user['usn'], $ip_address);
                $log_stmt->execute();
                $log_stmt->close();
                
                header("Location: dashboard.php");
                exit();
            } else {
                $error = "Invalid password!";
            }
        } else {
            // Check HOD table
            $stmt = $mysqli->prepare("SELECT id, username, name, password, department FROM hod WHERE username = ?");
            $stmt->bind_param("s", $identifier);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                $db_password = $user['password'];
                
                if (password_verify($password, $db_password) || $password === $db_password) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['name'] = $user['name'];
                    $_SESSION['role'] = 'hod';
                    $_SESSION['department'] = $user['department'];
                    
                    // Get device type and IP address for HOD
                    $device_type = getDeviceType();
                    $ip_address = $_SERVER['REMOTE_ADDR'];
                    
                    // Insert login record for HOD into userlogintable
                    $log_stmt = $mysqli->prepare("INSERT INTO userlogintable (user, ipaddr, logout, logintime) VALUES (?, ?, NULL, NOW())");
                    $log_stmt->bind_param("ss", $user['username'], $ip_address);
                    $log_stmt->execute();
                    $log_stmt->close();
                    
                    header("Location: hod/hod-dashboard.php");
                    exit();
                } else {
                    $error = "Invalid password!";
                }
            } else {
                $error = "Invalid USN or username!";
            }
        }
        $stmt->close();
    } else {
        $error = "Please enter all fields!";
    }
}

// FORGOT PASSWORD - WITH FATHER MOBILE VERIFICATION FOR STUDENTS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['forgot_password'])) {
    $identifier = trim($_POST['forgot_identifier'] ?? '');
    $father_mobile = trim($_POST['father_mobile'] ?? '');
    $new_password = trim($_POST['new_password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');
    
    if (!empty($identifier) && !empty($new_password) && !empty($confirm_password)) {
        if ($new_password !== $confirm_password) {
            $error = "Passwords do not match!";
        } elseif (strlen($new_password) < 3) {
            $error = "Password must be at least 3 characters long!";
        } else {
            // First check if it's a student (check both student table and USN format)
            $stmt = $mysqli->prepare("SELECT usn, fmobile FROM student WHERE usn = ?");
            $stmt->bind_param("s", $identifier);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                // It's a student - require father's mobile
                if (empty($father_mobile)) {
                    $error = "Father's mobile number is required for student password reset!";
                } else {
                    $student = $result->fetch_assoc();
                    
                    // Verify father's mobile matches
                    if ($student['fmobile'] == $father_mobile) {
                        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                        $update_stmt = $mysqli->prepare("UPDATE student SET password = ? WHERE usn = ?");
                        $update_stmt->bind_param("ss", $hashed_password, $identifier);
                        
                        if ($update_stmt->execute()) {
                            $success = "✅ Password updated successfully! Please login with your new password.";
                        } else {
                            $error = "Failed to update password!";
                        }
                        $update_stmt->close();
                    } else {
                        $error = "❌ Father's mobile number doesn't match our records!";
                    }
                }
            } else {
                // Check HOD table (no verification needed)
                $stmt = $mysqli->prepare("SELECT username FROM hod WHERE username = ?");
                $stmt->bind_param("s", $identifier);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows === 1) {
                    // HOD - update directly
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $update_stmt = $mysqli->prepare("UPDATE hod SET password = ? WHERE username = ?");
                    $update_stmt->bind_param("ss", $hashed_password, $identifier);
                    
                    if ($update_stmt->execute()) {
                        $success = "✨ HOD password updated successfully! Please login with your new password.";
                    } else {
                        $error = "Failed to update password!";
                    }
                    $update_stmt->close();
                } else {
                    $error = "❌ Invalid USN or Username!";
                }
            }
            $stmt->close();
        }
    } else {
        $error = "Please fill all required fields!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>GSSSIETW · GENESIS PORTAL</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            width: 100%;
            overflow-x: hidden;
            min-height: 100vh;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #fff5f9 0%, #f3e8ff 50%, #fce7f3 100%);
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        .animated-bg {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            background: radial-gradient(circle at 20% 30%, #ffe4fa 0%, transparent 30%),
                        radial-gradient(circle at 80% 70%, #e0d9ff 0%, transparent 35%),
                        radial-gradient(circle at 40% 80%, #ffd6f5 0%, transparent 40%),
                        linear-gradient(145deg, #fdf2f8 0%, #f3e8ff 100%);
            overflow: hidden;
        }

        .bg-grid {
            position: absolute;
            top: 0;
            left: 0;
            width: 200%;
            height: 200%;
            background-image: 
                linear-gradient(rgba(219, 39, 119, 0.03) 1px, transparent 1px),
                linear-gradient(90deg, rgba(139, 92, 246, 0.03) 1px, transparent 1px);
            background-size: 50px 50px;
            transform: rotate(-15deg) translateY(-20%);
            animation: gridMove 30s linear infinite;
        }

        @keyframes gridMove {
            0% { transform: rotate(-15deg) translateY(-20%) translateX(-10%); }
            100% { transform: rotate(-15deg) translateY(-20%) translateX(10%); }
        }

        .floating-shapes {
            position: absolute;
            width: 100%;
            height: 100%;
        }

        .shape {
            position: absolute;
            border-radius: 50%;
            filter: blur(70px);
        }

        .shape-1 {
            width: 400px;
            height: 400px;
            top: -100px;
            right: -100px;
            background: rgba(244, 114, 182, 0.2);
            animation: float1 15s infinite;
        }

        .shape-2 {
            width: 300px;
            height: 300px;
            bottom: -50px;
            left: -50px;
            background: rgba(167, 139, 250, 0.25);
            animation: float2 20s infinite;
        }

        .shape-3 {
            width: 200px;
            height: 200px;
            top: 40%;
            left: 30%;
            background: rgba(251, 113, 133, 0.15);
            filter: blur(80px);
            animation: float3 18s infinite;
        }

        @keyframes float1 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(30px, 30px) scale(1.1); }
        }

        @keyframes float2 {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(-30px, -30px) scale(1.2); }
        }

        @keyframes float3 {
            0%, 100% { transform: translate(0, 0) rotate(0deg); }
            50% { transform: translate(20px, -20px) rotate(10deg); }
        }

        .auth-container {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 40px;
            padding: 35px 30px;
            width: 100%;
            max-width: 500px;
            position: relative;
            z-index: 10;
            border: 2px solid rgba(255, 255, 255, 0.9);
            box-shadow: 
                0 30px 50px -20px rgba(244, 114, 182, 0.3),
                0 0 0 1px rgba(244, 114, 182, 0.2),
                0 0 40px rgba(167, 139, 250, 0.2);
            animation: containerAppear 0.8s ease-out;
        }

        @keyframes containerAppear {
            0% { opacity: 0; transform: translateY(30px) scale(0.95); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }

        .top-credits {
            width: 100%;
            overflow: hidden;
            margin-bottom: 25px;
            padding: 12px 0;
            background: rgba(244, 114, 182, 0.05);
            border-radius: 40px;
            position: relative;
            border: 1px solid rgba(244, 114, 182, 0.2);
        }

        .credit-scroll {
            display: flex;
            white-space: nowrap;
            animation: scrollFull 8s linear infinite;
            font-size: 1rem;
            width: fit-content;
        }

        .credit-scroll:hover {
            animation-play-state: paused;
        }

        @keyframes scrollFull {
            0% { transform: translateX(0); }
            100% { transform: translateX(-50%); }
        }

        .credit-item {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 0 15px;
        }

        .credit-item i {
            color: #ec4899;
            font-size: 0.8rem;
        }

        .gold-text {
            color: #a855f7;
            font-weight: 500;
        }

        .gold-bold {
            color: #ec4899;
            font-weight: 700;
            font-size: 1.1rem;
        }

        .gold-italic {
            color: #a855f7;
            font-style: italic;
            font-weight: 500;
        }

        .gold-badge {
            background: rgba(236, 72, 153, 0.1);
            padding: 4px 12px;
            border-radius: 30px;
            color: #ec4899;
            font-size: 0.95rem;
            border: 1px solid rgba(236, 72, 153, 0.2);
        }

        .separator {
            color: #a855f7;
            opacity: 0.5;
            margin: 0 2px;
        }

        .credit-item i, .gold-bold, .gold-italic, .gold-badge {
            text-shadow: 0 0 4px rgba(236, 72, 153, 0.2);
        }

        .logo-section {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 30px;
            position: relative;
        }

        .logo-wrapper {
            position: relative;
            margin-bottom: 20px;
        }

        .logo-ring {
            position: absolute;
            top: -15px;
            left: -15px;
            right: -15px;
            bottom: -15px;
            border: 3px solid rgba(236, 72, 153, 0.3);
            border-radius: 50%;
            animation: rotate 12s linear infinite;
            border-top-color: #ec4899;
            border-right-color: transparent;
            border-bottom-color: #a855f7;
            border-left-color: transparent;
        }

        .logo-ring-2 {
            position: absolute;
            top: -25px;
            left: -25px;
            right: -25px;
            bottom: -25px;
            border: 2px dashed rgba(168, 85, 247, 0.3);
            border-radius: 50%;
            animation: rotateReverse 15s linear infinite;
        }

        @keyframes rotate {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        @keyframes rotateReverse {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(-360deg); }
        }

        .logo-frame {
            background: linear-gradient(145deg, #FFFFFF, #fdf4ff);
            padding: 20px;
            border-radius: 50%;
            box-shadow: 
                0 20px 30px -10px rgba(236, 72, 153, 0.3),
                0 0 0 5px rgba(244, 114, 182, 0.2),
                0 0 0 10px rgba(255, 255, 255, 0.6);
            position: relative;
            z-index: 2;
            transition: all 0.4s ease;
            width: fit-content;
            margin: 0 auto;
        }

        .logo-frame:hover {
            transform: scale(1.05);
            box-shadow: 
                0 25px 40px -10px #ec4899,
                0 0 0 5px rgba(236, 72, 153, 0.4),
                0 0 0 15px rgba(255, 255, 255, 0.5);
        }

        .logo-frame img {
            width: 140px !important;
            height: auto;
            display: block;
            border-radius: 50%;
            transition: all 0.4s ease;
        }

        .institute-brand {
            text-align: center;
            margin-top: 15px;
        }

        .institute-name {
            font-size: 2.5rem;
            font-weight: 800;
            background: linear-gradient(135deg, #be185d, #7e22ce);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            letter-spacing: -1px;
            margin-bottom: 10px;
            text-transform: uppercase;
            position: relative;
            display: inline-block;
        }

        .institute-name::before,
        .institute-name::after {
            content: '🌸';
            color: #ec4899;
            font-size: 1.5rem;
            margin: 0 15px;
            opacity: 0.7;
            animation: twinkle 2s infinite;
        }

        .institute-name::after {
            content: '✨';
        }

        @keyframes twinkle {
            0%, 100% { opacity: 0.5; transform: scale(1); }
            50% { opacity: 1; transform: scale(1.2); }
        }

        .location-chip {
            background: linear-gradient(145deg, #fdf2f8, #fae8ff);
            color: #831843;
            padding: 8px 25px;
            border-radius: 50px;
            font-size: 1rem;
            font-weight: 500;
            display: inline-block;
            border: 2px solid #f0abfc;
            margin-bottom: 15px;
            box-shadow: 0 5px 15px rgba(236, 72, 153, 0.2);
        }

        .portal-badge-enhanced {
            display: inline-flex;
            align-items: center;
            gap: 15px;
            background: linear-gradient(145deg, #fbcfe8, #f5d0fe);
            padding: 12px 30px;
            border-radius: 50px;
            box-shadow: 
                0 10px 20px rgba(236, 72, 153, 0.3),
                0 0 0 3px white;
            border: 2px solid rgba(255, 255, 255, 0.8);
        }

        .portal-badge-enhanced span {
            font-weight: 800;
            background: linear-gradient(135deg, #be185d, #7e22ce);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            font-size: 1.3rem;
            letter-spacing: 2px;
        }

        .portal-icon {
            width: 30px;
            height: 30px;
            background: linear-gradient(135deg, #f472b6, #c084fc);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1rem;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-label {
            font-weight: 600;
            margin-bottom: 8px;
            background: linear-gradient(135deg, #be185d, #7e22ce);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-label i {
            color: #ec4899;
            font-size: 1.1rem;
            background: rgba(236, 72, 153, 0.1);
            padding: 5px;
            border-radius: 8px;
        }

        .input-wrapper {
            position: relative;
            width: 100%;
        }

        .input-icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #ec4899;
            font-size: 1.2rem;
            z-index: 10;
        }

        .form-control-enhanced {
            width: 100%;
            padding: 16px 20px 16px 50px;
            border: 2px solid rgba(236, 72, 153, 0.2);
            border-radius: 20px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: white;
            color: #831843;
            font-weight: 500;
        }

        .form-control-enhanced:focus {
            border-color: #ec4899;
            box-shadow: 0 0 0 5px rgba(236, 72, 153, 0.15);
            outline: none;
            transform: translateY(-2px);
        }

        .form-control-enhanced::placeholder {
            color: #a78bfa;
            opacity: 0.7;
        }

        .password-toggle-enhanced {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #a855f7;
            cursor: pointer;
            padding: 10px;
            font-size: 1.2rem;
            opacity: 0.7;
            transition: all 0.3s ease;
            z-index: 10;
        }

        .password-toggle-enhanced:hover {
            opacity: 1;
            color: #ec4899;
        }

        .btn-login-enhanced {
            background: linear-gradient(145deg, #f9a8d4, #c084fc);
            border: none;
            border-radius: 20px;
            padding: 18px;
            font-weight: 700;
            font-size: 1.1rem;
            letter-spacing: 1px;
            width: 100%;
            color: white;
            transition: all 0.4s ease;
            margin-top: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            position: relative;
            overflow: hidden;
            border: 2px solid rgba(255, 255, 255, 0.5);
        }

        .btn-login-enhanced::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
            transition: left 0.5s ease;
        }

        .btn-login-enhanced:hover::before {
            left: 100%;
        }

        .btn-login-enhanced:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 30px -10px rgba(236, 72, 153, 0.5);
            border-color: white;
        }

        .forgot-link-enhanced {
            text-align: center;
            margin: 20px 0;
        }

        .forgot-link-enhanced a {
            color: #be185d !important;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: 0.95rem;
            padding: 12px 25px;
            border-radius: 40px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(5px);
            border: 2px solid rgba(236, 72, 153, 0.3);
            transition: all 0.3s ease;
        }

        .forgot-link-enhanced a:hover {
            background: white;
            border-color: #ec4899;
            transform: translateY(-3px);
            box-shadow: 0 10px 20px -5px rgba(236, 72, 153, 0.4);
        }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-top: 25px;
            padding-top: 25px;
            border-top: 2px dashed rgba(236, 72, 153, 0.2);
        }

        .feature-card {
            background: linear-gradient(145deg, #FFFFFF, #fdf2f8);
            padding: 15px 10px;
            border-radius: 20px;
            text-align: center;
            transition: all 0.4s ease;
            border: 1px solid rgba(236, 72, 153, 0.1);
            cursor: default;
        }

        .feature-card:hover {
            transform: translateY(-5px);
            border-color: #ec4899;
            box-shadow: 0 10px 20px -5px rgba(236, 72, 153, 0.3);
        }

        .feature-icon {
            width: 45px;
            height: 45px;
            background: linear-gradient(145deg, #f9a8d4, #c084fc);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            color: white;
            font-size: 1.3rem;
            border: 2px solid white;
            transition: all 0.4s ease;
        }

        .feature-card:hover .feature-icon {
            transform: rotate(10deg) scale(1.1);
        }

        .feature-card span {
            font-weight: 600;
            background: linear-gradient(135deg, #be185d, #7e22ce);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            font-size: 0.85rem;
        }

        .modal-content-enhanced {
            border-radius: 30px;
            border: 3px solid white;
            overflow: hidden;
        }

        .modal-header-enhanced {
            background: linear-gradient(145deg, #f9a8d4, #c084fc);
            padding: 25px;
            border: none;
            position: relative;
            overflow: hidden;
        }

        .modal-header-enhanced::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.4) 0%, transparent 70%);
            animation: rotate 20s linear infinite;
        }

        .modal-header-enhanced h5 {
            font-size: 1.4rem;
            font-weight: 700;
            color: white;
            position: relative;
            z-index: 2;
        }

        .info-alert {
            background: #fae8ff;
            border: 2px solid #d8b4fe;
            border-radius: 15px;
            padding: 15px;
            color: #6b21a8;
            margin-bottom: 20px;
        }

        .info-alert i {
            color: #a855f7;
        }

        .text-muted-custom {
            color: #a855f7 !important;
            font-size: 0.85rem;
            margin-top: 5px;
            display: block;
        }

        .badge-custom {
            background: rgba(236, 72, 153, 0.1);
            border-radius: 20px;
            padding: 5px 12px;
            font-size: 0.8rem;
            color: #be185d;
            border: 1px solid #f9a8d4;
        }

        @media (max-width: 400px) {
            .auth-container {
                padding: 25px 20px;
            }
            
            .logo-frame img {
                width: 100px !important;
            }
            
            .institute-name {
                font-size: 2rem;
            }
            
            .institute-name::before,
            .institute-name::after {
                margin: 0 8px;
            }
            
            .portal-badge-enhanced span {
                font-size: 1rem;
            }
            
            .feature-grid {
                gap: 8px;
            }
            
            .feature-card {
                padding: 12px 5px;
            }

            .credit-scroll {
                font-size: 0.9rem;
            }

            .gold-bold {
                font-size: 1rem;
            }
        }

        @media (min-width: 769px) {
            .auth-container {
                padding: 45px 40px;
            }
        }
    </style>
</head>
<body>
    <div class="animated-bg">
        <div class="bg-grid"></div>
        <div class="floating-shapes">
            <div class="shape shape-1"></div>
            <div class="shape shape-2"></div>
            <div class="shape shape-3"></div>
        </div>
    </div>

    <div class="auth-container">
        <div class="top-credits">
            <div class="credit-scroll">
                <div class="credit-item">
                    <i class="bi bi-diamond-fill"></i>
                    <span class="gold-bold">GENESIS v2.0</span>
                    <i class="bi bi-diamond-fill"></i>
                </div>
                <div class="credit-item">
                    <span class="gold-text">–</span>
                </div>
                <div class="credit-item">
                    <span class="gold-text">A smart ERP system developed by</span>
                </div>
                <div class="credit-item">
                    <i class="bi bi-star-fill"></i>
                    <span class="gold-italic">Shreya Harish</span>
                    <span class="separator">&</span>
                    <span class="gold-italic">Sinchana Mahesh</span>
                    <i class="bi bi-star-fill"></i>
                </div>
                <div class="credit-item">
                    <span class="gold-text">under</span>
                </div>
                <div class="credit-item">
                    <span class="gold-italic">Dr. ManjuPrasad B</span>
                </div>
                <div class="credit-item">
                    <span class="gold-badge">CSE-AIML</span>
                </div>
                
                <!-- Duplicate for seamless loop -->
                <div class="credit-item">
                    <i class="bi bi-diamond-fill"></i>
                    <span class="gold-bold">GENESIS v2.0</span>
                    <i class="bi bi-diamond-fill"></i>
                </div>
                <div class="credit-item">
                    <span class="gold-text">–</span>
                </div>
                <div class="credit-item">
                    <span class="gold-text">A smart ERP system developed by</span>
                </div>
                <div class="credit-item">
                    <i class="bi bi-star-fill"></i>
                    <span class="gold-italic">Shreya Harish</span>
                    <span class="separator">&</span>
                    <span class="gold-italic">Sinchana Mahesh</span>
                    <i class="bi bi-star-fill"></i>
                </div>
                <div class="credit-item">
                    <span class="gold-text">under</span>
                </div>
                <div class="credit-item">
                    <span class="gold-italic">Dr. ManjuPrasad B</span>
                </div>
                <div class="credit-item">
                    <span class="gold-badge">CSE-AIML</span>
                </div>
            </div>
        </div>
        
        <div class="logo-section">
            <div class="logo-wrapper">
                <div class="logo-ring"></div>
                <div class="logo-ring-2"></div>
                <div class="logo-frame">
                    <img src="https://geethashishu.in/admissions/images/logo.png" alt="GSSSIETW Logo">
                </div>
            </div>
            
            <div class="institute-brand">
                <h1 class="institute-name">GSSSIETW</h1>
                <div class="location-chip">
                    <i class="bi bi-geo-alt-fill me-2" style="color: #ec4899;"></i>
                    MYSORE · KARNATAKA
                </div>
                <div class="portal-badge-enhanced">
                    <div class="portal-icon">
                        <i class="bi bi-flower2"></i>
                    </div>
                    <span>GENESIS PORTAL</span>
                    <div class="portal-icon">
                        <i class="bi bi-flower2"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <?php if($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert" style="background: #fff1f2; border: 2px solid #fda4af; border-radius: 20px; color: #9f1239;">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <?= htmlspecialchars($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if($success): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert" style="background: #f0fdf4; border: 2px solid #86efac; border-radius: 20px; color: #166534;">
                <i class="bi bi-check-circle-fill me-2"></i>
                <?= $success ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="login" value="1">
            
            <div class="form-group">
                <label class="form-label">
                    <i class="bi bi-person-badge-fill"></i>
                    USN / Username
                </label>
                <div class="input-wrapper">
                    <i class="bi bi-person input-icon"></i>
                    <input type="text" class="form-control-enhanced" name="identifier" placeholder="e.g., 4GW23CI047" required>
                </div>
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="bi bi-key-fill"></i>
                    Password
                </label>
                <div class="input-wrapper">
                    <i class="bi bi-lock input-icon"></i>
                    <input type="password" class="form-control-enhanced" name="password" placeholder="Enter your password" required id="loginPassword">
                    <button type="button" class="password-toggle-enhanced" onclick="togglePassword('loginPassword', this)">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            
            <button type="submit" class="btn-login-enhanced">
                <i class="bi bi-box-arrow-in-right"></i>
                LOGIN TO DASHBOARD
                <i class="bi bi-arrow-right-short"></i>
            </button>
        </form>
        
        <div class="forgot-link-enhanced">
            <a href="#" data-bs-toggle="modal" data-bs-target="#forgotModal">
                <i class="bi bi-key"></i>
                Forgot Password?
                <i class="bi bi-arrow-right-circle"></i>
            </a>
        </div>
        
        <div class="feature-grid">
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="bi bi-shield-check"></i>
                </div>
                <span>SECURE ACCESS</span>
            </div>
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="bi bi-lightning-charge"></i>
                </div>
                <span>REAL-TIME</span>
            </div>
            <div class="feature-card">
                <div class="feature-icon">
                    <i class="bi bi-graph-up"></i>
                </div>
                <span>ANALYTICS</span>
            </div>
        </div>
    </div>

    <!-- FORGOT PASSWORD MODAL - WITH FATHER MOBILE FOR STUDENTS -->
    <div class="modal fade" id="forgotModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content modal-content-enhanced">
                <div class="modal-header-enhanced">
                    <h5 class="modal-title">
                        <i class="bi bi-key-fill me-2"></i>
                        Reset Your Password
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="info-alert">
                        <i class="bi bi-info-circle-fill me-2"></i>
                        <span id="resetTypeHint">🌸 Students: Verify with father's mobile | 👑 HOD: Direct reset</span>
                    </div>
                    
                    <div class="d-flex gap-2 mb-3 flex-wrap">
                        <span class="badge-custom">
                            <i class="bi bi-person-standing-dress"></i> Student: Need USN + Father's Mobile
                        </span>
                        <span class="badge-custom">
                            <i class="bi bi-person-workspace"></i> HOD: Only Username
                        </span>
                    </div>
                    
                    <form method="POST" id="forgotForm">
                        <input type="hidden" name="forgot_password" value="1">
                        
                        <div class="form-group">
                            <label class="form-label">
                                <i class="bi bi-person-badge"></i>
                                USN / Username
                            </label>
                            <div class="input-wrapper">
                                <i class="bi bi-person input-icon"></i>
                                <input type="text" class="form-control-enhanced" name="forgot_identifier" id="forgotIdentifier" required placeholder="Enter your USN or username" onkeyup="detectUserType(this.value)">
                            </div>
                        </div>
                        
                        <!-- Father's Mobile Field - Only shown for students -->
                        <div class="form-group" id="fatherMobileGroup">
                            <label class="form-label">
                                <i class="bi bi-phone-fill"></i>
                                Father's Mobile Number
                            </label>
                            <div class="input-wrapper">
                                <i class="bi bi-phone input-icon"></i>
                                <input type="tel" class="form-control-enhanced" name="father_mobile" id="fatherMobile" placeholder="10-digit mobile number" pattern="[0-9]{10}" maxlength="10">
                            </div>
                            <small class="text-muted-custom">
                                <i class="bi bi-shield-check me-1"></i>
                                Enter the mobile number registered in your profile
                            </small>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <i class="bi bi-lock"></i>
                                New Password
                            </label>
                            <div class="input-wrapper">
                                <i class="bi bi-key input-icon"></i>
                                <input type="password" class="form-control-enhanced" name="new_password" placeholder="Enter new password" required id="newPassword">
                                <button type="button" class="password-toggle-enhanced" onclick="togglePassword('newPassword', this)">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <i class="bi bi-lock-fill"></i>
                                Confirm Password
                            </label>
                            <div class="input-wrapper">
                                <i class="bi bi-key-fill input-icon"></i>
                                <input type="password" class="form-control-enhanced" name="confirm_password" placeholder="Confirm new password" required id="confirmPassword">
                                <button type="button" class="password-toggle-enhanced" onclick="togglePassword('confirmPassword', this)">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn-login-enhanced w-100 mt-4">
                            <i class="bi bi-arrow-clockwise"></i>
                            VERIFY & UPDATE PASSWORD
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword(inputId, button) {
            const passwordInput = document.getElementById(inputId);
            const icon = button.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.className = 'bi bi-eye-slash';
            } else {
                passwordInput.type = 'password';
                icon.className = 'bi bi-eye';
            }
        }
        
        function detectUserType(identifier) {
            const fatherMobileGroup = document.getElementById('fatherMobileGroup');
            const resetTypeHint = document.getElementById('resetTypeHint');
            const fatherMobileInput = document.getElementById('fatherMobile');
            
            // Check if it looks like a USN (typical format: 4GW23CI047)
            const isUSN = /^\d{1}[A-Z]{2}\d{2}[A-Z]{2}\d{3}$/.test(identifier.toUpperCase());
            
            if (isUSN) {
                // Student - show father's mobile field
                fatherMobileGroup.style.display = 'block';
                fatherMobileInput.required = true;
                resetTypeHint.innerHTML = '🌸 Student: Please enter your father\'s mobile number for verification';
                fatherMobileGroup.style.opacity = '1';
            } else if (identifier.length > 0) {
                // Likely HOD - hide father's mobile field
                fatherMobileGroup.style.display = 'none';
                fatherMobileInput.required = false;
                resetTypeHint.innerHTML = '👑 HOD: Enter new password directly';
            } else {
                // Empty - show default
                fatherMobileGroup.style.display = 'block';
                fatherMobileInput.required = true;
                resetTypeHint.innerHTML = '🌸 Students: Verify with father\'s mobile | 👑 HOD: Direct reset';
                fatherMobileGroup.style.opacity = '1';
            }
        }
        
        document.getElementById('forgotForm')?.addEventListener('submit', function(e) {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const identifier = document.getElementById('forgotIdentifier').value;
            const fatherMobile = document.getElementById('fatherMobile').value;
            const fatherMobileGroup = document.getElementById('fatherMobileGroup');
            
            // Password match check
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('❌ Passwords do not match!');
                return false;
            }
            
            // Password length check
            if (newPassword.length < 3) {
                e.preventDefault();
                alert('❌ Password must be at least 3 characters long!');
                return false;
            }
            
            // Check if it's a student (USN format)
            const isUSN = /^\d{1}[A-Z]{2}\d{2}[A-Z]{2}\d{3}$/.test(identifier.toUpperCase());
            
            // If it's a student, father's mobile is required
            if (isUSN) {
                if (!fatherMobile) {
                    e.preventDefault();
                    alert('🌸 Please enter your father\'s mobile number for verification!');
                    return false;
                }
                
                // Validate mobile number format
                if (!/^[0-9]{10}$/.test(fatherMobile)) {
                    e.preventDefault();
                    alert('❌ Please enter a valid 10-digit mobile number!');
                    return false;
                }
            }
            
            return true;
        });
        
        // Initialize on modal show
        document.getElementById('forgotModal').addEventListener('show.bs.modal', function() {
            document.getElementById('forgotIdentifier').value = '';
            document.getElementById('fatherMobile').value = '';
            document.getElementById('fatherMobileGroup').style.display = 'block';
            document.getElementById('fatherMobile').required = true;
            document.getElementById('resetTypeHint').innerHTML = '🌸 Students: Verify with father\'s mobile | 👑 HOD: Direct reset';
        });
        
        // Mobile number validation (only digits)
        document.getElementById('fatherMobile')?.addEventListener('input', function(e) {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
        });
        
        // Touch support
        if ('ontouchstart' in window) {
            document.querySelectorAll('.btn-login-enhanced, .feature-card, .forgot-link-enhanced a').forEach(element => {
                element.addEventListener('touchstart', function() {
                    this.style.transform = 'scale(0.98)';
                });
                
                element.addEventListener('touchend', function() {
                    this.style.transform = 'scale(1)';
                    setTimeout(() => {
                        this.style.transform = '';
                    }, 100);
                });
            });
        }
    </script>
</body>
</html>