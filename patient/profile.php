<?php
// patient/profile.php - Patient Profile with full functionality

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'patient') {
    header("Location: ../dashboard.php");
    exit;
}

$patient_name = $_SESSION['full_name'] ?? 'Patient';
$patient_id = $_SESSION['user_identifier'] ?? 'PT-00000';
$patient_email = $_SESSION['email'] ?? 'patient@carepoint.com';
$patient_user_id = $_SESSION['user_id'] ?? 0;
$source_table = $_SESSION['source_table'] ?? 'users';

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$errors = [];
$success = false;
$success_message = '';

// Get patient details
$patient = null;
$patient_id_db = null;

if ($source_table === 'patients') {
    try {
        $stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
        $stmt->execute([$patient_user_id]);
        $patient = $stmt->fetch();
        if ($patient) {
            $patient_id_db = $patient['id'];
        }
    } catch (PDOException $e) {
        error_log("Error fetching patient: " . $e->getMessage());
    }
} else {
    try {
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE id = ?");
        $stmt->execute([$patient_user_id]);
        $user = $stmt->fetch();
        if ($user) {
            $stmt = $pdo->prepare("SELECT * FROM patients WHERE patient_id = ? OR email = ?");
            $stmt->execute([$user['user_id'], $patient_email]);
            $patient = $stmt->fetch();
            if ($patient) {
                $patient_id_db = $patient['id'];
            }
        }
    } catch (PDOException $e) {
        error_log("Error fetching patient: " . $e->getMessage());
    }
}

// If still not found, try by email
if (!$patient) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM patients WHERE email = ?");
        $stmt->execute([$patient_email]);
        $patient = $stmt->fetch();
        if ($patient) {
            $patient_id_db = $patient['id'];
        }
    } catch (PDOException $e) {
        error_log("Error fetching patient by email: " . $e->getMessage());
    }
}

// Default profile data
$profile = [
    'full_name' => $patient_name,
    'email' => $patient_email,
    'phone' => '',
    'date_of_birth' => '',
    'gender' => '',
    'address' => '',
    'emergency_contact' => '',
    'blood_group' => '',
    'allergies' => '',
    'medical_history' => ''
];

if ($patient) {
    $profile['full_name'] = $patient['full_name'] ?? $patient_name;
    $profile['email'] = $patient['email'] ?? $patient_email;
    $profile['phone'] = $patient['phone'] ?? '';
    $profile['date_of_birth'] = $patient['date_of_birth'] ?? '';
    $profile['gender'] = $patient['gender'] ?? '';
    $profile['address'] = $patient['address'] ?? '';
    $profile['emergency_contact'] = $patient['emergency_contact'] ?? '';
    $profile['blood_group'] = $patient['blood_group'] ?? '';
    $profile['allergies'] = $patient['allergies'] ?? '';
    $profile['medical_history'] = $patient['medical_history'] ?? '';
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ===== UPDATE PROFILE =====
    if ($action === 'profile') {
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $date_of_birth = trim($_POST['date_of_birth'] ?? '');
        $gender = trim($_POST['gender'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $emergency_contact = trim($_POST['emergency_contact'] ?? '');
        $blood_group = trim($_POST['blood_group'] ?? '');
        $allergies = trim($_POST['allergies'] ?? '');
        $medical_history = trim($_POST['medical_history'] ?? '');
        
        // Validate
        if (empty($full_name)) {
            $errors['full_name'] = 'Full name is required';
        }
        if (empty($email)) {
            $errors['email'] = 'Email is required';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address';
        } else {
            // Check if email exists for other patients
            try {
                $stmt = $pdo->prepare("SELECT id FROM patients WHERE email = ? AND id != ?");
                $stmt->execute([$email, $patient_id_db]);
                if ($stmt->fetch()) {
                    $errors['email'] = 'This email is already registered by another patient';
                }
            } catch (PDOException $e) {
                error_log("Error checking email: " . $e->getMessage());
            }
        }
        
        if (!empty($phone) && !preg_match('/^[0-9+\-\s\(\)]{7,20}$/', $phone)) {
            $errors['phone'] = 'Please enter a valid phone number';
        }
        
        if (!empty($emergency_contact) && !preg_match('/^[0-9+\-\s\(\)]{7,20}$/', $emergency_contact)) {
            $errors['emergency_contact'] = 'Please enter a valid emergency contact number';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE patients 
                    SET full_name = ?, email = ?, phone = ?, date_of_birth = ?,
                        gender = ?, address = ?, emergency_contact = ?,
                        blood_group = ?, allergies = ?, medical_history = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $full_name, $email, $phone, $date_of_birth ?: null,
                    $gender, $address ?: null, $emergency_contact ?: null,
                    $blood_group ?: null, $allergies ?: null, $medical_history ?: null,
                    $patient_id_db
                ]);
                
                // Update session
                $_SESSION['full_name'] = $full_name;
                $_SESSION['email'] = $email;
                
                // Update profile array
                $profile['full_name'] = $full_name;
                $profile['email'] = $email;
                $profile['phone'] = $phone;
                $profile['date_of_birth'] = $date_of_birth;
                $profile['gender'] = $gender;
                $profile['address'] = $address;
                $profile['emergency_contact'] = $emergency_contact;
                $profile['blood_group'] = $blood_group;
                $profile['allergies'] = $allergies;
                $profile['medical_history'] = $medical_history;
                
                $success = true;
                $success_message = "Profile updated successfully!";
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
            $errors['new_password'] = 'Password must be at least 8 characters';
        } elseif (!preg_match('/[A-Z]/', $new_password)) {
            $errors['new_password'] = 'Password must contain at least one uppercase letter';
        } elseif (!preg_match('/[a-z]/', $new_password)) {
            $errors['new_password'] = 'Password must contain at least one lowercase letter';
        } elseif (!preg_match('/[0-9]/', $new_password)) {
            $errors['new_password'] = 'Password must contain at least one number';
        } elseif (!preg_match('/[!@#$%^&*()\-_=+{};:,<.>]/', $new_password)) {
            $errors['new_password'] = 'Password must contain at least one special character';
        }
        
        if (empty($confirm_password)) {
            $errors['confirm_password'] = 'Please confirm your password';
        } elseif ($new_password !== $confirm_password) {
            $errors['confirm_password'] = 'Passwords do not match';
        }
        
        if (empty($errors)) {
            try {
                // Get current password hash from the appropriate table
                if ($source_table === 'patients') {
                    $stmt = $pdo->prepare("SELECT password_hash FROM patients WHERE id = ?");
                } else {
                    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                }
                $stmt->execute([$patient_user_id]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($current_password, $user['password_hash'])) {
                    // Update password in the appropriate table
                    $new_hash = password_hash($new_password, PASSWORD_BCRYPT);
                    
                    if ($source_table === 'patients') {
                        $stmt = $pdo->prepare("UPDATE patients SET password_hash = ? WHERE id = ?");
                    } else {
                        $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                    }
                    $stmt->execute([$new_hash, $patient_user_id]);
                    
                    // Also update in patients table if user came from users table
                    if ($source_table !== 'patients' && $patient_id_db) {
                        $stmt = $pdo->prepare("UPDATE patients SET password_hash = ? WHERE id = ?");
                        $stmt->execute([$new_hash, $patient_id_db]);
                    }
                    
                    $success = true;
                    $success_message = "Password changed successfully!";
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

// Blood groups
$blood_groups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

// Genders
$genders = ['Male', 'Female', 'Other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Patient Portal</title>
    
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
            --error-bg: #f8d7da;
            --warning: #f0ad4e;
            --warning-bg: #fff3cd;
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
            max-width: 1000px;
            margin: 0 auto;
            padding: 20px;
        }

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
        .btn-sm { padding: 6px 14px; font-size: 12px; }

        .btn-primary { background: var(--accent-dark); color: #fff; }
        .btn-primary:hover { background: var(--accent); }
        .btn-secondary { background: #5c6770; color: #fff; }
        .btn-secondary:hover { background: #4a545c; }
        .btn-success { background: var(--good); color: #fff; }
        .btn-success:hover { background: #218838; }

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

        .sidebar-nav {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 20px;
            padding: 12px 16px;
            background: var(--card);
            border-radius: var(--radius-md);
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .sidebar-nav a {
            padding: 8px 16px;
            border-radius: var(--radius-sm);
            color: var(--ink-soft);
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sidebar-nav a:hover {
            background: var(--surface);
            color: var(--accent-dark);
        }

        .sidebar-nav a.active {
            background: var(--accent-soft);
            color: var(--accent-dark);
        }

        .sidebar-nav a i {
            font-size: 14px;
            width: 18px;
            text-align: center;
        }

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

        .form-group .field-hint {
            font-size: 11px;
            color: var(--ink-faint);
            margin-top: 4px;
        }

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 12px;
            padding-top: 20px;
            border-top: 1px solid var(--line-soft);
        }

        .btn .spinner {
            display: none;
            width: 18px;
            height: 18px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top: 2px solid #fff;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        .btn.loading .spinner { display: block; }
        .btn.loading .btn-text { display: none; }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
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

        .input-wrap {
            position: relative;
        }

        .input-wrap .toggle-pw {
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

        .input-wrap .toggle-pw i {
            font-size: 16px;
        }

        .input-wrap .toggle-pw:hover {
            color: var(--ink-soft);
        }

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

        /* Profile Avatar */
        .profile-avatar {
            display: flex;
            align-items: center;
            gap: 20px;
            padding: 16px;
            background: var(--surface);
            border-radius: var(--radius-sm);
            margin-bottom: 20px;
        }

        .profile-avatar .avatar {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            background: var(--accent);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 700;
            font-family: var(--font-display);
            flex-shrink: 0;
        }

        .profile-avatar .info {
            flex: 1;
        }

        .profile-avatar .info .name {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 18px;
            color: var(--navy-900);
        }

        .profile-avatar .info .id {
            font-size: 13px;
            color: var(--ink-soft);
        }

        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .form-grid { grid-template-columns: 1fr; }
            .card { padding: 20px; }
            .form-actions { flex-direction: column; }
            .btn { justify-content: center; }
            .dialog-buttons { flex-direction: column; }
            .sidebar-nav { flex-direction: column; }
            .sidebar-nav a { padding: 10px 14px; }
            .profile-avatar { flex-direction: column; text-align: center; }
        }

        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
            .card { padding: 16px; }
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
        <!-- Header -->
        <div class="header">
            <div class="header-left">
                <i class="fas fa-hospital brand-icon"></i>
                <h1>Carepoint <span>Patient</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-injured"></i>
                    <?php echo htmlspecialchars($patient_name); ?> · <?php echo htmlspecialchars($patient_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>
        
        <!-- Profile Header -->
        <div class="card">
            <div class="profile-avatar">
                <div class="avatar">
                    <?php echo strtoupper(substr($profile['full_name'], 0, 1)); ?>
                </div>
                <div class="info">
                    <div class="name"><?php echo htmlspecialchars($profile['full_name']); ?></div>
                    <div class="id">
                        <i class="fas fa-id-card"></i> <?php echo htmlspecialchars($patient_id); ?> · 
                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($profile['email']); ?>
                        <?php if (!empty($profile['phone'])): ?>
                        · <i class="fas fa-phone"></i> <?php echo htmlspecialchars($profile['phone']); ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Profile Form -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-user-edit"></i>
                    <div>
                        <h2>Edit Profile</h2>
                        <p class="subtitle">Update your personal information</p>
                    </div>
                </div>
            </div>

            <?php if ($success && isset($success_message)): ?>
            <div style="background: #d4edda; padding: 16px; border-radius: var(--radius-sm); margin-bottom: 20px; border-left: 4px solid var(--good);">
                <p style="color: var(--good); font-weight: 600;">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </p>
            </div>
            <?php endif; ?>

            <?php if (isset($errors['general'])): ?>
            <div style="background: #f8d7da; padding: 16px; border-radius: var(--radius-sm); margin-bottom: 20px; border-left: 4px solid var(--error);">
                <p style="color: var(--error); font-weight: 600;">
                    <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($errors['general']); ?>
                </p>
            </div>
            <?php endif; ?>

            <form method="POST" id="profileForm" novalidate>
                <input type="hidden" name="action" value="profile">

                <div class="form-grid">
                    <!-- Full Name -->
                    <div class="form-group">
                        <label for="full_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="full_name" name="full_name" 
                               placeholder="Enter your full name" 
                               value="<?php echo htmlspecialchars($profile['full_name']); ?>" 
                               required>
                        <div class="field-error" id="full_name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Email -->
                    <div class="form-group">
                        <label for="email">Email Address <span class="required">*</span></label>
                        <input type="email" id="email" name="email" 
                               placeholder="your@email.com" 
                               value="<?php echo htmlspecialchars($profile['email']); ?>" 
                               required>
                        <div class="field-error" id="email_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Phone -->
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" 
                               placeholder="+92 300 1234567" 
                               value="<?php echo htmlspecialchars($profile['phone']); ?>">
                        <div class="field-error" id="phone_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Date of Birth -->
                    <div class="form-group">
                        <label for="date_of_birth">Date of Birth</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" 
                               value="<?php echo htmlspecialchars($profile['date_of_birth']); ?>">
                    </div>

                    <!-- Gender -->
                    <div class="form-group">
                        <label for="gender">Gender</label>
                        <select id="gender" name="gender">
                            <option value="">Select Gender</option>
                            <?php foreach ($genders as $gender): ?>
                            <option value="<?php echo $gender; ?>" <?php echo $profile['gender'] === $gender ? 'selected' : ''; ?>>
                                <?php echo $gender; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Blood Group -->
                    <div class="form-group">
                        <label for="blood_group">Blood Group</label>
                        <select id="blood_group" name="blood_group">
                            <option value="">Select Blood Group</option>
                            <?php foreach ($blood_groups as $bg): ?>
                            <option value="<?php echo $bg; ?>" <?php echo $profile['blood_group'] === $bg ? 'selected' : ''; ?>>
                                <?php echo $bg; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Emergency Contact -->
                    <div class="form-group">
                        <label for="emergency_contact">Emergency Contact</label>
                        <input type="tel" id="emergency_contact" name="emergency_contact" 
                               placeholder="+92 300 1234567" 
                               value="<?php echo htmlspecialchars($profile['emergency_contact']); ?>">
                        <div class="field-error" id="emergency_contact_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Address -->
                    <div class="form-group full-width">
                        <label for="address">Address</label>
                        <textarea id="address" name="address" rows="2" 
                                  placeholder="Enter your address"><?php echo htmlspecialchars($profile['address']); ?></textarea>
                    </div>

                    <!-- Allergies -->
                    <div class="form-group full-width">
                        <label for="allergies">Allergies</label>
                        <textarea id="allergies" name="allergies" rows="2" 
                                  placeholder="List any known allergies"><?php echo htmlspecialchars($profile['allergies']); ?></textarea>
                        <div class="field-hint">List any medications, foods, or substances you are allergic to</div>
                    </div>

                    <!-- Medical History -->
                    <div class="form-group full-width">
                        <label for="medical_history">Medical History</label>
                        <textarea id="medical_history" name="medical_history" rows="3" 
                                  placeholder="Enter your medical history"><?php echo htmlspecialchars($profile['medical_history']); ?></textarea>
                        <div class="field-hint">Include any chronic conditions, past surgeries, or ongoing treatments</div>
                    </div>

                    <?php if (!empty($errors) && !isset($errors['general'])): ?>
                    <div class="form-group full-width">
                        <div style="color: var(--error); background: var(--error-bg); padding: 10px 14px; border-radius: var(--radius-sm);">
                            <?php 
                            if (isset($errors['full_name'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['full_name']) . '</p>';
                            if (isset($errors['email'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['email']) . '</p>';
                            if (isset($errors['phone'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['phone']) . '</p>';
                            if (isset($errors['emergency_contact'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['emergency_contact']) . '</p>';
                            ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="profileSubmitBtn">
                            <span class="btn-text"><i class="fas fa-save"></i> Update Profile</span>
                            <span class="spinner"></span>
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
                        <p class="subtitle">Update your account password</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="passwordForm">
                <input type="hidden" name="action" value="password">

                <div class="form-grid">
                    <!-- Current Password -->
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

                    <!-- New Password -->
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

                    <!-- Confirm Password -->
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

                    <?php if (!empty($errors) && isset($errors['current_password'])): ?>
                    <div class="form-group full-width">
                        <div style="color: var(--error); background: var(--error-bg); padding: 10px 14px; border-radius: var(--radius-sm);">
                            <?php 
                            if (isset($errors['current_password'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['current_password']) . '</p>';
                            if (isset($errors['new_password'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['new_password']) . '</p>';
                            if (isset($errors['confirm_password'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['confirm_password']) . '</p>';
                            ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="passwordSubmitBtn">
                            <span class="btn-text"><i class="fas fa-key"></i> Change Password</span>
                            <span class="spinner"></span>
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
        // FORM VALIDATION
        // ============================================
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

        // Profile validation
        document.getElementById('full_name').addEventListener('blur', function() {
            if (!this.value.trim()) {
                showFieldError('full_name', 'Full name is required');
            } else {
                clearFieldError('full_name');
            }
        });

        document.getElementById('full_name').addEventListener('input', function() {
            if (this.value.trim()) {
                clearFieldError('full_name');
            }
        });

        document.getElementById('email').addEventListener('blur', function() {
            const value = this.value.trim();
            if (!value) {
                showFieldError('email', 'Email is required');
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                showFieldError('email', 'Please enter a valid email address');
            } else {
                clearFieldError('email');
            }
        });

        document.getElementById('email').addEventListener('input', function() {
            if (this.value.trim()) {
                clearFieldError('email');
            }
        });

        document.getElementById('phone').addEventListener('blur', function() {
            const value = this.value.trim();
            if (value && !/^[0-9+\-\s\(\)]{7,20}$/.test(value)) {
                showFieldError('phone', 'Please enter a valid phone number');
            } else {
                clearFieldError('phone');
            }
        });

        document.getElementById('emergency_contact').addEventListener('blur', function() {
            const value = this.value.trim();
            if (value && !/^[0-9+\-\s\(\)]{7,20}$/.test(value)) {
                showFieldError('emergency_contact', 'Please enter a valid emergency contact number');
            } else {
                clearFieldError('emergency_contact');
            }
        });

        // Password validation
        document.getElementById('current_password').addEventListener('blur', function() {
            if (!this.value.trim()) {
                showFieldError('current_password', 'Current password is required');
            } else {
                clearFieldError('current_password');
            }
        });

        document.getElementById('new_password').addEventListener('blur', function() {
            const value = this.value;
            if (!value) {
                showFieldError('new_password', 'New password is required');
            } else if (value.length < 8) {
                showFieldError('new_password', 'Password must be at least 8 characters');
            } else if (!/[A-Z]/.test(value)) {
                showFieldError('new_password', 'Password must contain at least one uppercase letter');
            } else if (!/[a-z]/.test(value)) {
                showFieldError('new_password', 'Password must contain at least one lowercase letter');
            } else if (!/[0-9]/.test(value)) {
                showFieldError('new_password', 'Password must contain at least one number');
            } else if (!/[!@#$%^&*()\-_=+{};:,<.>]/.test(value)) {
                showFieldError('new_password', 'Password must contain at least one special character');
            } else {
                clearFieldError('new_password');
            }
        });

        // Form submissions
        document.getElementById('profileForm').addEventListener('submit', function(e) {
            let isValid = true;
            
            const name = document.getElementById('full_name').value.trim();
            const email = document.getElementById('email').value.trim();
            const phone = document.getElementById('phone').value.trim();
            const emergencyContact = document.getElementById('emergency_contact').value.trim();
            
            if (!name) {
                showFieldError('full_name', 'Full name is required');
                isValid = false;
            }
            if (!email) {
                showFieldError('email', 'Email is required');
                isValid = false;
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                showFieldError('email', 'Please enter a valid email address');
                isValid = false;
            }
            if (phone && !/^[0-9+\-\s\(\)]{7,20}$/.test(phone)) {
                showFieldError('phone', 'Please enter a valid phone number');
                isValid = false;
            }
            if (emergencyContact && !/^[0-9+\-\s\(\)]{7,20}$/.test(emergencyContact)) {
                showFieldError('emergency_contact', 'Please enter a valid emergency contact number');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            } else {
                document.getElementById('profileSubmitBtn').disabled = true;
                document.getElementById('profileSubmitBtn').classList.add('loading');
            }
        });

        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            let isValid = true;
            
            const current = document.getElementById('current_password').value;
            const newPass = document.getElementById('new_password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if (!current) {
                showFieldError('current_password', 'Current password is required');
                isValid = false;
            }
            if (!newPass) {
                showFieldError('new_password', 'New password is required');
                isValid = false;
            } else if (newPass.length < 8) {
                showFieldError('new_password', 'Password must be at least 8 characters');
                isValid = false;
            } else if (!/[A-Z]/.test(newPass)) {
                showFieldError('new_password', 'Password must contain at least one uppercase letter');
                isValid = false;
            } else if (!/[a-z]/.test(newPass)) {
                showFieldError('new_password', 'Password must contain at least one lowercase letter');
                isValid = false;
            } else if (!/[0-9]/.test(newPass)) {
                showFieldError('new_password', 'Password must contain at least one number');
                isValid = false;
            } else if (!/[!@#$%^&*()\-_=+{};:,<.>]/.test(newPass)) {
                showFieldError('new_password', 'Password must contain at least one special character');
                isValid = false;
            }
            if (!confirm) {
                showFieldError('confirm_password', 'Please confirm your password');
                isValid = false;
            } else if (newPass && confirm && newPass !== confirm) {
                showFieldError('confirm_password', 'Passwords do not match');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            } else {
                document.getElementById('passwordSubmitBtn').disabled = true;
                document.getElementById('passwordSubmitBtn').classList.add('loading');
            }
        });

        // ============================================
        // SHOW SUCCESS/ERROR TOASTS FROM PHP
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
            <?php if (isset($_POST['action'])): ?>
            setTimeout(() => {
                document.querySelectorAll('.btn').forEach(btn => {
                    btn.disabled = false;
                    btn.classList.remove('loading');
                });
            }, 1000);
            <?php endif; ?>
        });
        <?php endif; ?>

        <?php if (!empty($errors) && isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Error', '<?php echo addslashes($errors['general']); ?>', 'error');
            document.querySelectorAll('.btn').forEach(btn => {
                btn.disabled = false;
                btn.classList.remove('loading');
            });
        });
        <?php endif; ?>

        <?php if (!empty($errors) && !isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            <?php foreach ($errors as $field => $message): ?>
            showFieldError('<?php echo $field; ?>', '<?php echo addslashes($message); ?>');
            <?php endforeach; ?>
            showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            document.querySelectorAll('.btn').forEach(btn => {
                btn.disabled = false;
                btn.classList.remove('loading');
            });
        });
        <?php endif; ?>
    </script>
</body>
</html>