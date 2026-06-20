<?php
// pharmacist/settings.php - Pharmacy Settings with full functionality

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'pharmacist') {
    header("Location: ../dashboard.php");
    exit;
}

$pharmacist_name = $_SESSION['full_name'] ?? 'Pharmacist';
$pharmacist_id = $_SESSION['user_identifier'] ?? 'RPH-000';
$pharmacist_email = $_SESSION['email'] ?? 'pharmacist@carepoint.com';
$pharmacist_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$errors = [];
$success = false;
$success_message = '';

// Get current settings
$settings = [
    'pharmacy_name' => 'Carepoint Pharmacy',
    'pharmacy_address' => '123 Healthcare Blvd, Medical City',
    'pharmacy_phone' => '+92 300 1234567',
    'pharmacy_email' => 'pharmacy@carepoint.com',
    'tax_rate' => 0,
    'default_markup' => 20,
    'low_stock_threshold' => 10,
    'expiry_alert_days' => 30,
    'auto_reorder' => 0,
    'business_hours_start' => '09:00',
    'business_hours_end' => '21:00',
    'timezone' => 'Asia/Karachi',
    'currency_symbol' => '$',
    'date_format' => 'Y-m-d',
    'time_format' => 'H:i'
];

// Load settings from database
try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'pharmacy_settings'");
    if ($stmt->rowCount() > 0) {
        $stmt = $pdo->query("SELECT * FROM pharmacy_settings WHERE id = 1");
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
    error_log("Error fetching pharmacy settings: " . $e->getMessage());
}

// Create settings table if not exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS pharmacy_settings (
            id INT PRIMARY KEY DEFAULT 1,
            pharmacy_name VARCHAR(100),
            pharmacy_address TEXT,
            pharmacy_phone VARCHAR(20),
            pharmacy_email VARCHAR(100),
            tax_rate DECIMAL(5,2) DEFAULT 0,
            default_markup DECIMAL(5,2) DEFAULT 20,
            low_stock_threshold INT DEFAULT 10,
            expiry_alert_days INT DEFAULT 30,
            auto_reorder TINYINT(1) DEFAULT 0,
            business_hours_start TIME,
            business_hours_end TIME,
            timezone VARCHAR(50),
            currency_symbol VARCHAR(10),
            date_format VARCHAR(20),
            time_format VARCHAR(20),
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
} catch (PDOException $e) {
    error_log("Error creating pharmacy_settings table: " . $e->getMessage());
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'general') {
        $pharmacy_name = trim($_POST['pharmacy_name'] ?? '');
        $pharmacy_address = trim($_POST['pharmacy_address'] ?? '');
        $pharmacy_phone = trim($_POST['pharmacy_phone'] ?? '');
        $pharmacy_email = trim($_POST['pharmacy_email'] ?? '');
        $timezone = trim($_POST['timezone'] ?? '');
        $currency_symbol = trim($_POST['currency_symbol'] ?? '$');
        $date_format = trim($_POST['date_format'] ?? '');
        $time_format = trim($_POST['time_format'] ?? '');
        $business_hours_start = trim($_POST['business_hours_start'] ?? '');
        $business_hours_end = trim($_POST['business_hours_end'] ?? '');
        
        // Validate
        if (empty($pharmacy_name)) {
            $errors['pharmacy_name'] = 'Pharmacy name is required';
        }
        if (!empty($pharmacy_email) && !filter_var($pharmacy_email, FILTER_VALIDATE_EMAIL)) {
            $errors['pharmacy_email'] = 'Please enter a valid email address';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO pharmacy_settings (
                        id, pharmacy_name, pharmacy_address, pharmacy_phone, pharmacy_email,
                        timezone, currency_symbol, date_format, time_format,
                        business_hours_start, business_hours_end
                    ) VALUES (
                        1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                    ) ON DUPLICATE KEY UPDATE
                        pharmacy_name = VALUES(pharmacy_name),
                        pharmacy_address = VALUES(pharmacy_address),
                        pharmacy_phone = VALUES(pharmacy_phone),
                        pharmacy_email = VALUES(pharmacy_email),
                        timezone = VALUES(timezone),
                        currency_symbol = VALUES(currency_symbol),
                        date_format = VALUES(date_format),
                        time_format = VALUES(time_format),
                        business_hours_start = VALUES(business_hours_start),
                        business_hours_end = VALUES(business_hours_end)
                ");
                $stmt->execute([
                    $pharmacy_name, $pharmacy_address, $pharmacy_phone, $pharmacy_email,
                    $timezone, $currency_symbol, $date_format, $time_format,
                    $business_hours_start, $business_hours_end
                ]);
                
                // Update settings array
                $settings['pharmacy_name'] = $pharmacy_name;
                $settings['pharmacy_address'] = $pharmacy_address;
                $settings['pharmacy_phone'] = $pharmacy_phone;
                $settings['pharmacy_email'] = $pharmacy_email;
                $settings['timezone'] = $timezone;
                $settings['currency_symbol'] = $currency_symbol;
                $settings['date_format'] = $date_format;
                $settings['time_format'] = $time_format;
                $settings['business_hours_start'] = $business_hours_start;
                $settings['business_hours_end'] = $business_hours_end;
                
                $success = true;
                $success_message = "General settings updated successfully!";
            } catch (PDOException $e) {
                error_log("Error saving pharmacy settings: " . $e->getMessage());
                $errors['general'] = 'Failed to save settings. Please try again.';
            }
        }
    }
    
    if ($action === 'inventory') {
        $tax_rate = floatval($_POST['tax_rate'] ?? 0);
        $default_markup = floatval($_POST['default_markup'] ?? 20);
        $low_stock_threshold = intval($_POST['low_stock_threshold'] ?? 10);
        $expiry_alert_days = intval($_POST['expiry_alert_days'] ?? 30);
        $auto_reorder = isset($_POST['auto_reorder']) ? 1 : 0;
        
        // Validate
        if ($tax_rate < 0) {
            $errors['tax_rate'] = 'Tax rate cannot be negative';
        }
        if ($default_markup < 0) {
            $errors['default_markup'] = 'Default markup cannot be negative';
        }
        if ($low_stock_threshold < 0) {
            $errors['low_stock_threshold'] = 'Low stock threshold cannot be negative';
        }
        if ($expiry_alert_days < 0) {
            $errors['expiry_alert_days'] = 'Expiry alert days cannot be negative';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO pharmacy_settings (
                        id, tax_rate, default_markup, low_stock_threshold, 
                        expiry_alert_days, auto_reorder
                    ) VALUES (
                        1, ?, ?, ?, ?, ?
                    ) ON DUPLICATE KEY UPDATE
                        tax_rate = VALUES(tax_rate),
                        default_markup = VALUES(default_markup),
                        low_stock_threshold = VALUES(low_stock_threshold),
                        expiry_alert_days = VALUES(expiry_alert_days),
                        auto_reorder = VALUES(auto_reorder)
                ");
                $stmt->execute([
                    $tax_rate, $default_markup, $low_stock_threshold,
                    $expiry_alert_days, $auto_reorder
                ]);
                
                // Update settings array
                $settings['tax_rate'] = $tax_rate;
                $settings['default_markup'] = $default_markup;
                $settings['low_stock_threshold'] = $low_stock_threshold;
                $settings['expiry_alert_days'] = $expiry_alert_days;
                $settings['auto_reorder'] = $auto_reorder;
                
                $success = true;
                $success_message = "Inventory settings updated successfully!";
            } catch (PDOException $e) {
                error_log("Error saving inventory settings: " . $e->getMessage());
                $errors['general'] = 'Failed to save settings. Please try again.';
            }
        }
    }
    
    if ($action === 'profile') {
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        
        // Validate
        if (empty($full_name)) {
            $errors['full_name'] = 'Full name is required';
        }
        if (empty($email)) {
            $errors['email'] = 'Email is required';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
                $stmt->execute([$full_name, $email, $phone, $pharmacist_user_id]);
                
                // Update session
                $_SESSION['full_name'] = $full_name;
                $_SESSION['email'] = $email;
                $pharmacist_name = $full_name;
                $pharmacist_email = $email;
                
                $success = true;
                $success_message = "Profile updated successfully!";
            } catch (PDOException $e) {
                error_log("Error updating profile: " . $e->getMessage());
                $errors['general'] = 'Failed to update profile. Please try again.';
            }
        }
    }
    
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
                // Verify current password
                $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                $stmt->execute([$pharmacist_user_id]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($current_password, $user['password_hash'])) {
                    // Update password
                    $new_hash = password_hash($new_password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                    $stmt->execute([$new_hash, $pharmacist_user_id]);
                    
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

// Get pharmacist profile data
$profile = [
    'full_name' => $pharmacist_name,
    'email' => $pharmacist_email,
    'phone' => ''
];

try {
    $stmt = $pdo->prepare("SELECT phone FROM users WHERE id = ?");
    $stmt->execute([$pharmacist_user_id]);
    $user = $stmt->fetch();
    if ($user) {
        $profile['phone'] = $user['phone'] ?? '';
    }
} catch (PDOException $e) {
    error_log("Error fetching profile: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pharmacy Settings - Pharmacist</title>
    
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

        .form-group .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
            padding-top: 6px;
        }

        .form-group .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--accent);
        }

        .form-group .checkbox-group label {
            margin-bottom: 0;
            font-weight: 400;
            font-size: 14px;
            cursor: pointer;
        }

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 10px;
            padding-top: 16px;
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

        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .form-grid { grid-template-columns: 1fr; }
            .card { padding: 20px; }
            .form-actions { flex-direction: column; }
            .btn { justify-content: center; }
            .dialog-buttons { flex-direction: column; }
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
                <h1>Carepoint <span>Pharmacist</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-prescription"></i>
                    <?php echo htmlspecialchars($pharmacist_name); ?> · <?php echo htmlspecialchars($pharmacist_id); ?>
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
                        <p class="subtitle">Configure pharmacy information and preferences</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="generalForm">
                <input type="hidden" name="action" value="general">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="pharmacy_name">Pharmacy Name <span class="required">*</span></label>
                        <input type="text" id="pharmacy_name" name="pharmacy_name" 
                               value="<?php echo htmlspecialchars($settings['pharmacy_name']); ?>">
                        <div class="field-error" id="pharmacy_name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="pharmacy_phone">Phone Number</label>
                        <input type="tel" id="pharmacy_phone" name="pharmacy_phone" 
                               value="<?php echo htmlspecialchars($settings['pharmacy_phone']); ?>">
                    </div>

                    <div class="form-group">
                        <label for="pharmacy_email">Email Address</label>
                        <input type="email" id="pharmacy_email" name="pharmacy_email" 
                               value="<?php echo htmlspecialchars($settings['pharmacy_email']); ?>">
                        <div class="field-error" id="pharmacy_email_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="timezone">Timezone</label>
                        <select id="timezone" name="timezone">
                            <option value="UTC" <?php echo $settings['timezone'] === 'UTC' ? 'selected' : ''; ?>>UTC</option>
                            <option value="Asia/Karachi" <?php echo $settings['timezone'] === 'Asia/Karachi' ? 'selected' : ''; ?>>Pakistan (Karachi)</option>
                            <option value="Asia/Dubai" <?php echo $settings['timezone'] === 'Asia/Dubai' ? 'selected' : ''; ?>>Dubai</option>
                            <option value="Asia/Kolkata" <?php echo $settings['timezone'] === 'Asia/Kolkata' ? 'selected' : ''; ?>>India (Kolkata)</option>
                            <option value="America/New_York" <?php echo $settings['timezone'] === 'America/New_York' ? 'selected' : ''; ?>>USA (New York)</option>
                            <option value="America/Los_Angeles" <?php echo $settings['timezone'] === 'America/Los_Angeles' ? 'selected' : ''; ?>>USA (Los Angeles)</option>
                            <option value="Europe/London" <?php echo $settings['timezone'] === 'Europe/London' ? 'selected' : ''; ?>>UK (London)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="currency_symbol">Currency Symbol</label>
                        <select id="currency_symbol" name="currency_symbol">
                            <option value="$" <?php echo $settings['currency_symbol'] === '$' ? 'selected' : ''; ?>>$ (USD)</option>
                            <option value="€" <?php echo $settings['currency_symbol'] === '€' ? 'selected' : ''; ?>>€ (EUR)</option>
                            <option value="£" <?php echo $settings['currency_symbol'] === '£' ? 'selected' : ''; ?>>£ (GBP)</option>
                            <option value="Rs" <?php echo $settings['currency_symbol'] === 'Rs' ? 'selected' : ''; ?>>Rs (PKR)</option>
                            <option value="₹" <?php echo $settings['currency_symbol'] === '₹' ? 'selected' : ''; ?>>₹ (INR)</option>
                        </select>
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

                    <div class="form-group full-width">
                        <label for="pharmacy_address">Address</label>
                        <textarea id="pharmacy_address" name="pharmacy_address" rows="2"><?php echo htmlspecialchars($settings['pharmacy_address']); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="business_hours_start">Business Hours Start</label>
                        <input type="time" id="business_hours_start" name="business_hours_start" 
                               value="<?php echo htmlspecialchars($settings['business_hours_start']); ?>">
                    </div>

                    <div class="form-group">
                        <label for="business_hours_end">Business Hours End</label>
                        <input type="time" id="business_hours_end" name="business_hours_end" 
                               value="<?php echo htmlspecialchars($settings['business_hours_end']); ?>">
                    </div>

                    <?php if (isset($errors['general'])): ?>
                    <div class="form-group full-width">
                        <div class="field-error visible" style="color: var(--error); background: var(--error-bg); padding: 10px 14px; border-radius: var(--radius-sm); display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span><?php echo htmlspecialchars($errors['general']); ?></span>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="generalSubmitBtn">
                            <span class="btn-text"><i class="fas fa-save"></i> Save General Settings</span>
                            <span class="spinner"></span>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Inventory Settings -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-boxes"></i>
                    <div>
                        <h2>Inventory Settings</h2>
                        <p class="subtitle">Configure inventory management preferences</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="inventoryForm">
                <input type="hidden" name="action" value="inventory">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="tax_rate">Tax Rate (%)</label>
                        <input type="number" step="0.01" id="tax_rate" name="tax_rate" 
                               value="<?php echo htmlspecialchars($settings['tax_rate']); ?>" min="0">
                        <div class="field-error" id="tax_rate_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="default_markup">Default Markup (%)</label>
                        <input type="number" step="0.01" id="default_markup" name="default_markup" 
                               value="<?php echo htmlspecialchars($settings['default_markup']); ?>" min="0">
                        <div class="field-error" id="default_markup_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="low_stock_threshold">Low Stock Threshold</label>
                        <input type="number" id="low_stock_threshold" name="low_stock_threshold" 
                               value="<?php echo htmlspecialchars($settings['low_stock_threshold']); ?>" min="0">
                        <div class="field-error" id="low_stock_threshold_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">Items below this level will be marked as low stock</div>
                    </div>

                    <div class="form-group">
                        <label for="expiry_alert_days">Expiry Alert Days</label>
                        <input type="number" id="expiry_alert_days" name="expiry_alert_days" 
                               value="<?php echo htmlspecialchars($settings['expiry_alert_days']); ?>" min="0">
                        <div class="field-error" id="expiry_alert_days_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">Items expiring within this many days will trigger alerts</div>
                    </div>

                    <div class="form-group full-width">
                        <div class="checkbox-group">
                            <input type="checkbox" id="auto_reorder" name="auto_reorder" 
                                   <?php echo $settings['auto_reorder'] ? 'checked' : ''; ?>>
                            <label for="auto_reorder">Enable Auto-Reorder</label>
                        </div>
                        <div class="field-hint">Automatically generate reorder requests for low stock items</div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="inventorySubmitBtn">
                            <span class="btn-text"><i class="fas fa-save"></i> Save Inventory Settings</span>
                            <span class="spinner"></span>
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
                        <p class="subtitle">Update your personal information</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="profileForm">
                <input type="hidden" name="action" value="profile">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="full_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="full_name" name="full_name" 
                               value="<?php echo htmlspecialchars($profile['full_name']); ?>">
                        <div class="field-error" id="full_name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address <span class="required">*</span></label>
                        <input type="email" id="email" name="email" 
                               value="<?php echo htmlspecialchars($profile['email']); ?>">
                        <div class="field-error" id="email_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" 
                               value="<?php echo htmlspecialchars($profile['phone']); ?>">
                    </div>

                    <div class="form-group">
                        <label>User ID</label>
                        <input type="text" value="<?php echo htmlspecialchars($pharmacist_id); ?>" disabled style="background: var(--surface);">
                    </div>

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

        // General settings validation
        document.getElementById('pharmacy_name').addEventListener('blur', function() {
            if (!this.value.trim()) {
                showFieldError('pharmacy_name', 'Pharmacy name is required');
            } else {
                clearFieldError('pharmacy_name');
            }
        });

        document.getElementById('pharmacy_name').addEventListener('input', function() {
            if (this.value.trim()) {
                clearFieldError('pharmacy_name');
            }
        });

        document.getElementById('pharmacy_email').addEventListener('blur', function() {
            const value = this.value.trim();
            if (value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                showFieldError('pharmacy_email', 'Please enter a valid email address');
            } else {
                clearFieldError('pharmacy_email');
            }
        });

        // Inventory settings validation
        document.getElementById('tax_rate').addEventListener('blur', function() {
            if (parseFloat(this.value) < 0) {
                showFieldError('tax_rate', 'Tax rate cannot be negative');
            } else {
                clearFieldError('tax_rate');
            }
        });

        document.getElementById('default_markup').addEventListener('blur', function() {
            if (parseFloat(this.value) < 0) {
                showFieldError('default_markup', 'Default markup cannot be negative');
            } else {
                clearFieldError('default_markup');
            }
        });

        document.getElementById('low_stock_threshold').addEventListener('blur', function() {
            if (parseInt(this.value) < 0) {
                showFieldError('low_stock_threshold', 'Low stock threshold cannot be negative');
            } else {
                clearFieldError('low_stock_threshold');
            }
        });

        document.getElementById('expiry_alert_days').addEventListener('blur', function() {
            if (parseInt(this.value) < 0) {
                showFieldError('expiry_alert_days', 'Expiry alert days cannot be negative');
            } else {
                clearFieldError('expiry_alert_days');
            }
        });

        // Profile validation
        document.getElementById('full_name').addEventListener('blur', function() {
            if (!this.value.trim()) {
                showFieldError('full_name', 'Full name is required');
            } else {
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

        // Form submissions
        document.getElementById('generalForm').addEventListener('submit', function(e) {
            let isValid = true;
            const name = document.getElementById('pharmacy_name').value.trim();
            const email = document.getElementById('pharmacy_email').value.trim();
            
            if (!name) {
                showFieldError('pharmacy_name', 'Pharmacy name is required');
                isValid = false;
            }
            if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                showFieldError('pharmacy_email', 'Please enter a valid email address');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            } else {
                document.getElementById('generalSubmitBtn').disabled = true;
                document.getElementById('generalSubmitBtn').classList.add('loading');
            }
        });

        document.getElementById('inventoryForm').addEventListener('submit', function(e) {
            let isValid = true;
            const tax = parseFloat(document.getElementById('tax_rate').value);
            const markup = parseFloat(document.getElementById('default_markup').value);
            const threshold = parseInt(document.getElementById('low_stock_threshold').value);
            const days = parseInt(document.getElementById('expiry_alert_days').value);
            
            if (tax < 0) {
                showFieldError('tax_rate', 'Tax rate cannot be negative');
                isValid = false;
            }
            if (markup < 0) {
                showFieldError('default_markup', 'Default markup cannot be negative');
                isValid = false;
            }
            if (threshold < 0) {
                showFieldError('low_stock_threshold', 'Low stock threshold cannot be negative');
                isValid = false;
            }
            if (days < 0) {
                showFieldError('expiry_alert_days', 'Expiry alert days cannot be negative');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            } else {
                document.getElementById('inventorySubmitBtn').disabled = true;
                document.getElementById('inventorySubmitBtn').classList.add('loading');
            }
        });

        document.getElementById('profileForm').addEventListener('submit', function(e) {
            let isValid = true;
            const name = document.getElementById('full_name').value.trim();
            const email = document.getElementById('email').value.trim();
            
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