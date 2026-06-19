<?php
// admin/settings.php - System Settings with full functionality

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../dashboard.php");
    exit;
}

$admin_name = $_SESSION['full_name'] ?? 'Administrator';
$admin_id = $_SESSION['user_identifier'] ?? 'ADM-0001';
$admin_email = $_SESSION['email'] ?? 'admin@carepoint.com';
$admin_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

// Initialize variables
$errors = [];
$success = false;
$success_message = '';
$settings = [];

// Get database connection
$pdo = getDBConnection();

// =============================================
// GET CURRENT SETTINGS
// =============================================
$settings = [
    'site_name' => 'Carepoint HMS',
    'site_url' => 'http://localhost/carepoint/',
    'timezone' => 'Asia/Karachi',
    'date_format' => 'Y-m-d',
    'time_format' => 'H:i',
    'session_timeout' => 3600,
    'max_login_attempts' => 5,
    'lockout_duration' => 900,
    'maintenance_mode' => 0,
    'allow_registration' => 1,
    'admin_email' => $admin_email,
    'admin_name' => $admin_name,
    'admin_phone' => ''
];

// Try to get settings from database if settings table exists
try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'settings'");
    if ($stmt->rowCount() > 0) {
        $stmt = $pdo->query("SELECT * FROM settings WHERE id = 1");
        $db_settings = $stmt->fetch();
        if ($db_settings) {
            foreach ($db_settings as $key => $value) {
                if ($key !== 'id' && isset($settings[$key])) {
                    $settings[$key] = $value;
                }
            }
        }
    }
} catch (PDOException $e) {
    error_log("Error fetching settings: " . $e->getMessage());
}

// =============================================
// HANDLE FORM SUBMISSIONS
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ===== UPDATE GENERAL SETTINGS =====
    if ($action === 'general') {
        $site_name = trim($_POST['site_name'] ?? '');
        $site_url = trim($_POST['site_url'] ?? '');
        $timezone = trim($_POST['timezone'] ?? '');
        $date_format = trim($_POST['date_format'] ?? '');
        $time_format = trim($_POST['time_format'] ?? '');
        $session_timeout = intval($_POST['session_timeout'] ?? 3600);
        $max_login_attempts = intval($_POST['max_login_attempts'] ?? 5);
        $lockout_duration = intval($_POST['lockout_duration'] ?? 900);
        $maintenance_mode = isset($_POST['maintenance_mode']) ? 1 : 0;
        $allow_registration = isset($_POST['allow_registration']) ? 1 : 0;
        
        // Validate
        if (empty($site_name)) {
            $errors['site_name'] = 'Site name is required';
        }
        
        if (empty($site_url)) {
            $errors['site_url'] = 'Site URL is required';
        } elseif (!filter_var($site_url, FILTER_VALIDATE_URL)) {
            $errors['site_url'] = 'Please enter a valid URL';
        }
        
        if (empty($timezone)) {
            $errors['timezone'] = 'Timezone is required';
        }
        
        if ($session_timeout < 300) {
            $errors['session_timeout'] = 'Session timeout must be at least 300 seconds (5 minutes)';
        }
        
        if ($max_login_attempts < 1) {
            $errors['max_login_attempts'] = 'Max login attempts must be at least 1';
        }
        
        if ($lockout_duration < 60) {
            $errors['lockout_duration'] = 'Lockout duration must be at least 60 seconds';
        }
        
        if (empty($errors)) {
            try {
                // Check if settings table exists
                $stmt = $pdo->query("SHOW TABLES LIKE 'settings'");
                if ($stmt->rowCount() == 0) {
                    // Create settings table
                    $pdo->exec("
                        CREATE TABLE IF NOT EXISTS settings (
                            id INT PRIMARY KEY DEFAULT 1,
                            site_name VARCHAR(100),
                            site_url VARCHAR(255),
                            timezone VARCHAR(50),
                            date_format VARCHAR(20),
                            time_format VARCHAR(20),
                            session_timeout INT,
                            max_login_attempts INT,
                            lockout_duration INT,
                            maintenance_mode TINYINT(1) DEFAULT 0,
                            allow_registration TINYINT(1) DEFAULT 1,
                            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                        )
                    ");
                }
                
                // Update settings
                $stmt = $pdo->prepare("
                    INSERT INTO settings (id, site_name, site_url, timezone, date_format, time_format, 
                        session_timeout, max_login_attempts, lockout_duration, maintenance_mode, allow_registration)
                    VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        site_name = VALUES(site_name),
                        site_url = VALUES(site_url),
                        timezone = VALUES(timezone),
                        date_format = VALUES(date_format),
                        time_format = VALUES(time_format),
                        session_timeout = VALUES(session_timeout),
                        max_login_attempts = VALUES(max_login_attempts),
                        lockout_duration = VALUES(lockout_duration),
                        maintenance_mode = VALUES(maintenance_mode),
                        allow_registration = VALUES(allow_registration)
                ");
                
                $stmt->execute([
                    $site_name, $site_url, $timezone, $date_format, $time_format,
                    $session_timeout, $max_login_attempts, $lockout_duration, 
                    $maintenance_mode, $allow_registration
                ]);
                
                // Update settings array
                $settings['site_name'] = $site_name;
                $settings['site_url'] = $site_url;
                $settings['timezone'] = $timezone;
                $settings['date_format'] = $date_format;
                $settings['time_format'] = $time_format;
                $settings['session_timeout'] = $session_timeout;
                $settings['max_login_attempts'] = $max_login_attempts;
                $settings['lockout_duration'] = $lockout_duration;
                $settings['maintenance_mode'] = $maintenance_mode;
                $settings['allow_registration'] = $allow_registration;
                
                $success = true;
                $success_message = 'General settings updated successfully!';
            } catch (PDOException $e) {
                error_log("Error updating settings: " . $e->getMessage());
                $errors['general'] = 'Failed to update settings. Please try again.';
            }
        }
    }
    
    // ===== UPDATE PROFILE =====
    if ($action === 'profile') {
        $admin_name = trim($_POST['admin_name'] ?? '');
        $admin_email = trim($_POST['admin_email'] ?? '');
        $admin_phone = trim($_POST['admin_phone'] ?? '');
        
        // Validate
        if (empty($admin_name)) {
            $errors['admin_name'] = 'Name is required';
        }
        
        if (empty($admin_email)) {
            $errors['admin_email'] = 'Email is required';
        } elseif (!filter_var($admin_email, FILTER_VALIDATE_EMAIL)) {
            $errors['admin_email'] = 'Please enter a valid email address';
        } else {
            // Check if email exists for other user
            try {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmt->execute([$admin_email, $admin_user_id]);
                if ($stmt->fetch()) {
                    $errors['admin_email'] = 'This email is already in use by another user';
                }
            } catch (PDOException $e) {
                error_log("Error checking email: " . $e->getMessage());
            }
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
                $stmt->execute([$admin_name, $admin_email, $admin_phone, $admin_user_id]);
                
                // Update session
                $_SESSION['full_name'] = $admin_name;
                $_SESSION['email'] = $admin_email;
                
                // Update settings array
                $settings['admin_name'] = $admin_name;
                $settings['admin_email'] = $admin_email;
                $settings['admin_phone'] = $admin_phone;
                
                $success = true;
                $success_message = 'Profile updated successfully!';
            } catch (PDOException $e) {
                error_log("Error updating profile: " . $e->getMessage());
                $errors['general'] = 'Failed to update profile. Please try again.';
            }
        }
    }
    
    // ===== CHANGE PASSWORD =====
    if ($action === 'password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // Validate
        if (empty($current_password)) {
            $errors['current_password'] = 'Current password is required';
        }
        
        if (empty($new_password)) {
            $errors['new_password'] = 'New password is required';
        } elseif (strlen($new_password) < 8) {
            $errors['new_password'] = 'New password must be at least 8 characters';
        } elseif (!preg_match('/[A-Z]/', $new_password)) {
            $errors['new_password'] = 'New password must contain at least one uppercase letter';
        } elseif (!preg_match('/[a-z]/', $new_password)) {
            $errors['new_password'] = 'New password must contain at least one lowercase letter';
        } elseif (!preg_match('/[0-9]/', $new_password)) {
            $errors['new_password'] = 'New password must contain at least one number';
        } elseif (!preg_match('/[!@#$%^&*()\-_=+{};:,<.>]/', $new_password)) {
            $errors['new_password'] = 'New password must contain at least one special character';
        }
        
        if (empty($confirm_password)) {
            $errors['confirm_password'] = 'Please confirm your password';
        } elseif ($new_password !== $confirm_password) {
            $errors['confirm_password'] = 'Passwords do not match';
        }
        
        if (empty($errors)) {
            try {
                // Verify current password
                $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                $stmt->execute([$admin_user_id]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($current_password, $user['password_hash'])) {
                    // Update password
                    $new_hash = password_hash($new_password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                    $stmt->execute([$new_hash, $admin_user_id]);
                    
                    $success = true;
                    $success_message = 'Password changed successfully!';
                } else {
                    $errors['current_password'] = 'Current password is incorrect';
                }
            } catch (PDOException $e) {
                error_log("Error changing password: " . $e->getMessage());
                $errors['general'] = 'Failed to change password. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - Carepoint HMS</title>
    
    <link rel="icon" type="image/x-icon" href="../favicon.ico">
    <link rel="shortcut icon" href="../favicon.ico">
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;700;800&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --navy-950: #081a26;
            --navy-900: #0a2540;
            --navy-800: #123257;
            --surface: #f3f7f8;
            --card: #ffffff;
            --ink: #13242b;
            --ink-soft: #5b6b73;
            --ink-faint: #8a98a0;
            --line: #dde5e8;
            --line-soft: #eaf0f1;
            --good: #2f9e64;
            --accent: #0e7c7b;
            --accent-soft: #0e7c7b1a;
            --accent-dark: #0b5f5e;
            --error: #dc3545;
            --warning: #f0ad4e;
            --radius-lg: 18px;
            --radius-md: 12px;
            --radius-sm: 8px;
            --shadow-card: 0 24px 60px -28px rgba(8, 26, 38, 0.35);
            --font-display: 'Manrope', system-ui, sans-serif;
            --font-body: 'Inter', system-ui, sans-serif;
            --font-mono: 'JetBrains Mono', ui-monospace, monospace;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font-body);
            background: var(--surface);
            color: var(--ink);
            min-height: 100vh;
        }

        .dashboard-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Header */
        .header {
            background: var(--navy-900);
            color: #eaf2f1;
            padding: 20px 30px;
            border-radius: var(--radius-lg);
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            box-shadow: var(--shadow-card);
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .header-left .brand-icon {
            font-size: 28px;
            color: #0e7c7b;
        }

        .header-left h1 {
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 800;
        }

        .header-left h1 span { color: #8fb9b6; font-weight: 500; }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .header-right .user-info {
            font-size: 14px;
            opacity: 0.8;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .header-right .user-info i { color: #0e7c7b; }

        .btn {
            padding: 8px 18px;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            color: white;
        }

        .btn:hover { transform: translateY(-1px); }

        .btn-primary { background: var(--accent-dark); color: #fff; }
        .btn-primary:hover { background: var(--accent); }
        .btn-secondary { background: #5c6770; color: #fff; }
        .btn-secondary:hover { background: #4a545c; }
        .btn-success { background: var(--good); color: #fff; }
        .btn-success:hover { background: #218838; }
        .btn-danger { background: var(--error); color: #fff; }
        .btn-danger:hover { background: #c82333; }

        .logout-btn {
            background: #e2625f;
            color: white;
            padding: 8px 20px;
            border-radius: var(--radius-sm);
            border: none;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .logout-btn:hover { background: #c9534f; }

        /* Card */
        .card {
            background: var(--card);
            border-radius: var(--radius-lg);
            padding: 24px 30px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            margin-bottom: 24px;
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 2px solid var(--line-soft);
            flex-wrap: wrap;
            gap: 12px;
        }

        .card-header .left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .card-header .left i {
            font-size: 24px;
            color: var(--accent);
        }

        .card-header h2 {
            font-family: var(--font-display);
            font-weight: 700;
            color: var(--navy-900);
            font-size: 20px;
        }

        .card-header .subtitle {
            color: var(--ink-soft);
            font-size: 13px;
        }

        /* Form */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px 24px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group.full-width { grid-column: 1 / -1; }

        .form-group label {
            font-size: 13px;
            font-weight: 600;
            color: var(--ink);
            margin-bottom: 5px;
        }

        .form-group label .required { color: var(--error); margin-left: 4px; }
        .form-group label .hint { font-weight: 400; color: var(--ink-faint); font-size: 11px; }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 9px 12px;
            font-size: 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }

        .form-group input.error,
        .form-group select.error {
            border-color: var(--error);
        }

        .form-group input.error:focus,
        .form-group select.error:focus {
            box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.2);
        }

        .form-group .field-error {
            color: var(--error);
            font-size: 12px;
            margin-top: 4px;
            display: none;
            align-items: center;
            gap: 5px;
        }

        .form-group .field-error.visible { display: flex; }

        .form-group .input-wrap {
            position: relative;
        }

        .form-group .input-wrap .toggle-pw {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--ink-faint);
            cursor: pointer;
            padding: 4px;
        }

        .form-group .input-wrap .toggle-pw i {
            font-size: 16px;
        }

        .form-group .input-wrap .toggle-pw:hover {
            color: var(--ink-soft);
        }

        .password-strength {
            display: flex;
            gap: 6px;
            margin-top: 6px;
        }

        .password-strength .bar {
            flex: 1;
            height: 4px;
            border-radius: 4px;
            background: var(--line);
            transition: background 0.3s;
        }

        .password-strength .bar.weak { background: var(--error); }
        .password-strength .bar.fair { background: var(--warning); }
        .password-strength .bar.good { background: #5cb85c; }
        .password-strength .bar.strong { background: var(--good); }

        .password-strength-text {
            font-size: 11px;
            color: var(--ink-faint);
            margin-top: 4px;
        }

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 10px;
            padding-top: 16px;
            border-top: 1px solid var(--line-soft);
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
            padding-top: 6px;
        }

        .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--accent);
        }

        .checkbox-group label {
            margin-bottom: 0;
            font-weight: 400;
            font-size: 14px;
            cursor: pointer;
        }

        /* Toast */
        .toast-container {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 9999;
            width: 100%;
            max-width: 500px;
            padding: 0 20px;
            pointer-events: none;
        }

        .toast {
            background: var(--card);
            border-radius: var(--radius-md);
            padding: 16px 20px;
            margin-bottom: 10px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.15);
            display: flex;
            align-items: center;
            gap: 14px;
            transform: translateY(-20px);
            opacity: 0;
            transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1), opacity 0.3s ease;
            pointer-events: auto;
            border-left: 5px solid var(--good);
            position: relative;
        }

        .toast.show { transform: translateY(0); opacity: 1; }
        .toast.hide { transform: translateY(-20px); opacity: 0; }
        .toast.error { border-left-color: var(--error); }
        .toast.success { border-left-color: var(--good); }
        .toast.warning { border-left-color: var(--warning); }

        .toast-icon {
            flex-shrink: 0;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
        }

        .toast.error .toast-icon { background: #f8d7da; color: var(--error); }
        .toast.success .toast-icon { background: #d4edda; color: var(--good); }
        .toast.warning .toast-icon { background: #fff3cd; color: #856404; }

        .toast-content { flex: 1; }
        .toast-title { font-weight: 700; font-size: 14px; color: var(--ink); margin-bottom: 2px; }
        .toast-message { font-size: 13px; color: var(--ink-soft); }

        .toast-close {
            background: none;
            border: none;
            color: var(--ink-faint);
            cursor: pointer;
            padding: 4px;
            font-size: 18px;
            line-height: 1;
            transition: color 0.2s;
        }
        .toast-close:hover { color: var(--ink); }

        .toast-progress {
            position: absolute;
            bottom: 0;
            left: 0;
            height: 3px;
            background: var(--good);
            border-radius: 0 0 var(--radius-md) var(--radius-md);
            transition: width 3s linear;
            width: 100%;
        }

        .toast.error .toast-progress { background: var(--error); }
        .toast.warning .toast-progress { background: var(--warning); }

        /* Dialog */
        .dialog-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            z-index: 10000;
            justify-content: center;
            align-items: center;
            animation: fadeIn 0.3s ease;
        }

        .dialog-overlay.active { display: flex !important; }

        @keyframes fadeIn {
            from { opacity: 0; transform: scale(0.95); }
            to { opacity: 1; transform: scale(1); }
        }

        .dialog-box {
            background: var(--card);
            border-radius: var(--radius-lg);
            padding: 32px;
            max-width: 440px;
            width: 90%;
            box-shadow: 0 24px 80px rgba(0, 0, 0, 0.3);
        }

        .dialog-icon {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
            font-size: 28px;
        }

        .dialog-icon.warning { background: #fff3cd; color: #856404; }
        .dialog-icon.success { background: #d4edda; color: var(--good); }
        .dialog-icon.error { background: #f8d7da; color: var(--error); }
        .dialog-icon.info { background: #d1ecf1; color: #0c5460; }

        .dialog-title {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 20px;
            text-align: center;
            margin-bottom: 8px;
            color: var(--ink);
        }

        .dialog-message {
            text-align: center;
            color: var(--ink-soft);
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .dialog-buttons {
            display: flex;
            gap: 12px;
        }

        .dialog-btn {
            flex: 1;
            padding: 11px;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background .15s, transform .1s;
        }

        .dialog-btn:hover { transform: translateY(-1px); }
        .dialog-btn.primary { background: var(--accent-dark); color: #fff; }
        .dialog-btn.primary:hover { background: var(--accent); }
        .dialog-btn.danger { background: var(--error); color: #fff; }
        .dialog-btn.danger:hover { background: #c82333; }
        .dialog-btn.secondary { background: var(--line); color: var(--ink); }
        .dialog-btn.secondary:hover { background: var(--line-soft); }

        /* Responsive */
        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .form-grid { grid-template-columns: 1fr; }
            .card { padding: 16px 18px; }
            .dialog-buttons { flex-direction: column; }
        }

        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
        }
    </style>
</head>
<body>
    <div class="toast-container" id="toastContainer"></div>

    <div class="dialog-overlay" id="dialogOverlay">
        <div class="dialog-box">
            <div class="dialog-icon" id="dialogIcon">⚠️</div>
            <h3 class="dialog-title" id="dialogTitle">Confirm Action</h3>
            <p class="dialog-message" id="dialogMessage">Are you sure you want to proceed?</p>
            <div class="dialog-buttons">
                <button class="dialog-btn secondary" id="dialogCancel">Cancel</button>
                <button class="dialog-btn danger" id="dialogConfirm">Confirm</button>
            </div>
        </div>
    </div>

    <div class="dashboard-container">
        <div class="header">
            <div class="header-left">
                <i class="fas fa-hospital brand-icon"></i>
                <h1>Carepoint <span>Admin</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <?php echo htmlspecialchars($settings['admin_name']); ?> · <?php echo htmlspecialchars($admin_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- General Settings -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-cog"></i>
                    <div>
                        <h2>General Settings</h2>
                        <p class="subtitle">Configure system-wide settings and preferences</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="generalForm">
                <input type="hidden" name="action" value="general">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="site_name">Site Name <span class="required">*</span></label>
                        <input type="text" id="site_name" name="site_name" 
                               value="<?php echo htmlspecialchars($settings['site_name']); ?>">
                        <div class="field-error" id="site_name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="site_url">Site URL <span class="required">*</span></label>
                        <input type="text" id="site_url" name="site_url" 
                               value="<?php echo htmlspecialchars($settings['site_url']); ?>">
                        <div class="field-error" id="site_url_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="timezone">Timezone <span class="required">*</span></label>
                        <select id="timezone" name="timezone">
                            <?php
                            $timezones = [
                                'UTC' => 'UTC',
                                'Asia/Karachi' => 'Pakistan (Karachi)',
                                'Asia/Dubai' => 'Dubai',
                                'Asia/Kolkata' => 'India (Kolkata)',
                                'Asia/Tokyo' => 'Japan (Tokyo)',
                                'America/New_York' => 'USA (New York)',
                                'America/Los_Angeles' => 'USA (Los Angeles)',
                                'Europe/London' => 'UK (London)',
                                'Europe/Paris' => 'France (Paris)',
                                'Australia/Sydney' => 'Australia (Sydney)'
                            ];
                            foreach ($timezones as $value => $label) {
                                $selected = $settings['timezone'] === $value ? 'selected' : '';
                                echo "<option value=\"$value\" $selected>$label</option>";
                            }
                            ?>
                        </select>
                        <div class="field-error" id="timezone_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="date_format">Date Format</label>
                        <select id="date_format" name="date_format">
                            <option value="Y-m-d" <?php echo $settings['date_format'] === 'Y-m-d' ? 'selected' : ''; ?>>YYYY-MM-DD</option>
                            <option value="d-m-Y" <?php echo $settings['date_format'] === 'd-m-Y' ? 'selected' : ''; ?>>DD-MM-YYYY</option>
                            <option value="m-d-Y" <?php echo $settings['date_format'] === 'm-d-Y' ? 'selected' : ''; ?>>MM-DD-YYYY</option>
                            <option value="M d, Y" <?php echo $settings['date_format'] === 'M d, Y' ? 'selected' : ''; ?>>Mon DD, YYYY</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="time_format">Time Format</label>
                        <select id="time_format" name="time_format">
                            <option value="H:i" <?php echo $settings['time_format'] === 'H:i' ? 'selected' : ''; ?>>24-hour (HH:MM)</option>
                            <option value="h:i A" <?php echo $settings['time_format'] === 'h:i A' ? 'selected' : ''; ?>>12-hour (HH:MM AM/PM)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="session_timeout">Session Timeout (seconds) <span class="required">*</span></label>
                        <input type="number" id="session_timeout" name="session_timeout" 
                               value="<?php echo $settings['session_timeout']; ?>" min="300">
                        <div class="field-error" id="session_timeout_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="max_login_attempts">Max Login Attempts <span class="required">*</span></label>
                        <input type="number" id="max_login_attempts" name="max_login_attempts" 
                               value="<?php echo $settings['max_login_attempts']; ?>" min="1">
                        <div class="field-error" id="max_login_attempts_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="lockout_duration">Lockout Duration (seconds) <span class="required">*</span></label>
                        <input type="number" id="lockout_duration" name="lockout_duration" 
                               value="<?php echo $settings['lockout_duration']; ?>" min="60">
                        <div class="field-error" id="lockout_duration_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="checkbox-group">
                            <input type="checkbox" id="maintenance_mode" name="maintenance_mode" 
                                   <?php echo $settings['maintenance_mode'] ? 'checked' : ''; ?>>
                            <label for="maintenance_mode">Enable Maintenance Mode</label>
                        </div>
                        <div class="checkbox-group">
                            <input type="checkbox" id="allow_registration" name="allow_registration" 
                                   <?php echo $settings['allow_registration'] ? 'checked' : ''; ?>>
                            <label for="allow_registration">Allow New User Registration</label>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Save General Settings
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Profile Settings -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-user-edit"></i>
                    <div>
                        <h2>Profile Settings</h2>
                        <p class="subtitle">Update your administrator profile information</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="profileForm">
                <input type="hidden" name="action" value="profile">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="admin_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="admin_name" name="admin_name" 
                               value="<?php echo htmlspecialchars($settings['admin_name']); ?>">
                        <div class="field-error" id="admin_name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="admin_email">Email Address <span class="required">*</span></label>
                        <input type="email" id="admin_email" name="admin_email" 
                               value="<?php echo htmlspecialchars($settings['admin_email']); ?>">
                        <div class="field-error" id="admin_email_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="admin_phone">Phone Number</label>
                        <input type="tel" id="admin_phone" name="admin_phone" 
                               value="<?php echo htmlspecialchars($settings['admin_phone']); ?>">
                    </div>

                    <div class="form-group">
                        <label>User ID</label>
                        <input type="text" value="<?php echo htmlspecialchars($admin_id); ?>" disabled style="background: var(--surface);">
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Profile
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Change Password -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-key"></i>
                    <div>
                        <h2>Change Password</h2>
                        <p class="subtitle">Update your administrator account password</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="passwordForm">
                <input type="hidden" name="action" value="password">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="current_password">Current Password <span class="required">*</span></label>
                        <div class="input-wrap">
                            <input type="password" id="current_password" name="current_password" 
                                   placeholder="Enter current password">
                            <button type="button" class="toggle-pw" onclick="togglePassword('current_password')">
                                <i class="fas fa-eye" id="current_password_icon"></i>
                            </button>
                        </div>
                        <div class="field-error" id="current_password_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="new_password">New Password <span class="required">*</span></label>
                        <div class="input-wrap">
                            <input type="password" id="new_password" name="new_password" 
                                   placeholder="Enter new password">
                            <button type="button" class="toggle-pw" onclick="togglePassword('new_password')">
                                <i class="fas fa-eye" id="new_password_icon"></i>
                            </button>
                        </div>
                        <div class="password-strength" id="passwordStrength">
                            <span class="bar" data-strength="0"></span>
                            <span class="bar" data-strength="1"></span>
                            <span class="bar" data-strength="2"></span>
                            <span class="bar" data-strength="3"></span>
                        </div>
                        <div class="password-strength-text" id="passwordStrengthText">Password strength: Weak</div>
                        <div class="field-error" id="new_password_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">Min 8 chars: uppercase, lowercase, number & special character</div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password <span class="required">*</span></label>
                        <div class="input-wrap">
                            <input type="password" id="confirm_password" name="confirm_password" 
                                   placeholder="Confirm new password">
                            <button type="button" class="toggle-pw" onclick="togglePassword('confirm_password')">
                                <i class="fas fa-eye" id="confirm_password_icon"></i>
                            </button>
                        </div>
                        <div class="field-error" id="confirm_password_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-key"></i> Change Password
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ============================================
        // TOGGLE PASSWORD VISIBILITY
        // ============================================
        function togglePassword(fieldId) {
            const input = document.getElementById(fieldId);
            const icon = document.getElementById(fieldId + '_icon');
            const type = input.type === 'password' ? 'text' : 'password';
            input.type = type;
            icon.className = type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
        }

        // ============================================
        // PASSWORD STRENGTH
        // ============================================
        document.getElementById('new_password').addEventListener('input', function() {
            const password = this.value;
            let score = 0;
            if (password.length >= 8) score++;
            if (/[A-Z]/.test(password)) score++;
            if (/[a-z]/.test(password)) score++;
            if (/[0-9]/.test(password)) score++;
            if (/[!@#$%^&*()\-_=+{};:,<.>]/.test(password)) score++;
            
            const strengthTexts = ['Very Weak', 'Weak', 'Fair', 'Good', 'Strong'];
            const strengthClasses = ['', 'weak', 'fair', 'good', 'strong'];
            const displayScore = Math.min(score, 4);
            
            const bars = document.querySelectorAll('#passwordStrength .bar');
            bars.forEach((bar, index) => {
                bar.className = 'bar';
                if (index < displayScore) {
                    bar.classList.add(strengthClasses[displayScore] || 'fair');
                }
            });
            
            document.getElementById('passwordStrengthText').textContent = `Password strength: ${strengthTexts[displayScore]}`;
        });

        // ============================================
        // CONFIRM PASSWORD MATCH
        // ============================================
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('new_password').value;
            const errorEl = document.getElementById('confirm_password_error');
            if (this.value && this.value !== password) {
                this.classList.add('error');
                errorEl.querySelector('span').textContent = 'Passwords do not match';
                errorEl.classList.add('visible');
            } else {
                this.classList.remove('error');
                errorEl.classList.remove('visible');
            }
        });

        // ============================================
        // TOAST NOTIFICATIONS
        // ============================================
        function showToast(title, message, type = 'error', duration = 4000) {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;

            let icon = '❌';
            if (type === 'success') icon = '✅';
            if (type === 'warning') icon = '⚠️';

            toast.innerHTML = `
                <div class="toast-icon">${icon}</div>
                <div class="toast-content">
                    <div class="toast-title">${title}</div>
                    <div class="toast-message">${message}</div>
                </div>
                <button class="toast-close" aria-label="Close notification">×</button>
                <div class="toast-progress"></div>
            `;

            container.appendChild(toast);

            requestAnimationFrame(() => {
                toast.classList.add('show');
            });

            const progress = toast.querySelector('.toast-progress');
            progress.style.transition = `width ${duration}ms linear`;
            progress.style.width = '0%';

            let timeoutId = setTimeout(() => {
                dismissToast(toast);
            }, duration);

            const closeBtn = toast.querySelector('.toast-close');
            closeBtn.addEventListener('click', () => {
                clearTimeout(timeoutId);
                dismissToast(toast);
            });

            return toast;
        }

        function dismissToast(toast) {
            if (toast.classList.contains('hide')) return;
            toast.classList.remove('show');
            toast.classList.add('hide');
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 400);
        }

        // ============================================
        // DIALOG FUNCTIONS
        // ============================================
        function showDialog(title, message, type = 'warning', confirmText = 'Confirm', cancelText = 'Cancel') {
            return new Promise((resolve) => {
                const overlay = document.getElementById('dialogOverlay');
                const icon = document.getElementById('dialogIcon');
                const titleEl = document.getElementById('dialogTitle');
                const messageEl = document.getElementById('dialogMessage');
                const confirmBtn = document.getElementById('dialogConfirm');
                const cancelBtn = document.getElementById('dialogCancel');

                icon.className = 'dialog-icon ' + type;
                const icons = { warning: '⚠️', success: '✅', error: '❌', info: 'ℹ️' };
                icon.textContent = icons[type] || 'ℹ️';

                titleEl.textContent = title;
                messageEl.innerHTML = message;
                confirmBtn.textContent = confirmText;
                cancelBtn.textContent = cancelText;

                confirmBtn.className = 'dialog-btn ' + (type === 'danger' ? 'danger' : 'primary');

                overlay.classList.add('active');

                const cleanup = () => {
                    overlay.classList.remove('active');
                    confirmBtn.onclick = null;
                    cancelBtn.onclick = null;
                    overlay.onclick = null;
                };

                confirmBtn.onclick = () => { cleanup(); resolve(true); };
                cancelBtn.onclick = () => { cleanup(); resolve(false); };
                overlay.onclick = (e) => { if (e.target === overlay) { cleanup(); resolve(false); } };
            });
        }

        // ============================================
        // LOGOUT
        // ============================================
        document.getElementById('logoutBtn').addEventListener('click', function(e) {
            e.preventDefault();
            const overlay = document.getElementById('dialogOverlay');
            if (overlay.classList.contains('active')) {
                overlay.classList.remove('active');
            }
            showDialog(
                'Confirm Logout',
                'Are you sure you want to logout? You will be redirected to the login page.',
                'warning',
                'Logout',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    window.location.href = '../logout.php';
                }
            });
        });

        // ============================================
        // FORM VALIDATION - General Settings
        // ============================================
        document.getElementById('generalForm').addEventListener('submit', function(e) {
            let isValid = true;
            
            const siteName = document.getElementById('site_name').value.trim();
            const siteUrl = document.getElementById('site_url').value.trim();
            const timezone = document.getElementById('timezone').value;
            const sessionTimeout = parseInt(document.getElementById('session_timeout').value);
            const maxAttempts = parseInt(document.getElementById('max_login_attempts').value);
            const lockoutDuration = parseInt(document.getElementById('lockout_duration').value);
            
            if (!siteName) {
                showFieldError('site_name', 'Site name is required');
                isValid = false;
            }
            
            if (!siteUrl) {
                showFieldError('site_url', 'Site URL is required');
                isValid = false;
            } else if (!/^https?:\/\/.+/.test(siteUrl)) {
                showFieldError('site_url', 'Please enter a valid URL (start with http:// or https://)');
                isValid = false;
            }
            
            if (!timezone) {
                showFieldError('timezone', 'Please select a timezone');
                isValid = false;
            }
            
            if (isNaN(sessionTimeout) || sessionTimeout < 300) {
                showFieldError('session_timeout', 'Session timeout must be at least 300 seconds');
                isValid = false;
            }
            
            if (isNaN(maxAttempts) || maxAttempts < 1) {
                showFieldError('max_login_attempts', 'Max login attempts must be at least 1');
                isValid = false;
            }
            
            if (isNaN(lockoutDuration) || lockoutDuration < 60) {
                showFieldError('lockout_duration', 'Lockout duration must be at least 60 seconds');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            }
        });

        function showFieldError(fieldId, message) {
            const errorEl = document.getElementById(fieldId + '_error');
            const inputEl = document.getElementById(fieldId);
            if (errorEl) {
                errorEl.querySelector('span').textContent = message;
                errorEl.classList.add('visible');
            }
            if (inputEl) {
                inputEl.classList.add('error');
            }
        }

        function clearFieldError(fieldId) {
            const errorEl = document.getElementById(fieldId + '_error');
            const inputEl = document.getElementById(fieldId);
            if (errorEl) {
                errorEl.classList.remove('visible');
            }
            if (inputEl) {
                inputEl.classList.remove('error');
            }
        }

        // Real-time validation clearing
        document.querySelectorAll('#generalForm input, #generalForm select').forEach(el => {
            el.addEventListener('input', function() {
                const fieldId = this.id;
                clearFieldError(fieldId);
            });
            el.addEventListener('change', function() {
                const fieldId = this.id;
                clearFieldError(fieldId);
            });
        });

        // ============================================
        // SHOW SUCCESS TOASTS FROM PHP
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
        });
        <?php endif; ?>

        <?php if (!empty($errors) && isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Error', '<?php echo addslashes($errors['general']); ?>', 'error');
        });
        <?php endif; ?>

        <?php if (!empty($errors) && !isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            <?php foreach ($errors as $field => $message): ?>
            showFieldError('<?php echo $field; ?>', '<?php echo addslashes($message); ?>');
            <?php endforeach; ?>
            showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
        });
        <?php endif; ?>
    </script>
</body>
</html>