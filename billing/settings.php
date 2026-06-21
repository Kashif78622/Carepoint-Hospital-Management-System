<?php
// billing/settings.php - Billing Settings with full functionality

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'billing') {
    header("Location: ../dashboard.php");
    exit;
}

$billing_name = $_SESSION['full_name'] ?? 'Billing Officer';
$billing_id = $_SESSION['user_identifier'] ?? 'BIL-000';
$billing_email = $_SESSION['email'] ?? 'billing@carepoint.com';
$billing_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$errors = [];
$success = false;
$success_message = '';

// Get current settings
$settings = [
    'tax_rate' => 0,
    'default_discount' => 0,
    'payment_terms' => 30,
    'invoice_prefix' => 'INV-',
    'currency_symbol' => '$',
    'currency_code' => 'USD',
    'date_format' => 'Y-m-d',
    'time_format' => 'H:i',
    'timezone' => 'Asia/Karachi',
    'invoice_footer' => 'Thank you for choosing Carepoint Healthcare. Payment is due within 30 days.',
    'late_fee_percentage' => 2,
    'enable_late_fees' => 0,
    'auto_generate_invoices' => 0,
    'send_email_notifications' => 1,
    'send_sms_notifications' => 0,
    'billing_address' => '123 Healthcare Blvd, Medical City',
    'billing_phone' => '+92 300 1234567',
    'billing_email' => 'billing@carepoint.com'
];

// Create billing settings table if not exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS billing_settings (
            id INT PRIMARY KEY DEFAULT 1,
            tax_rate DECIMAL(5,2) DEFAULT 0,
            default_discount DECIMAL(5,2) DEFAULT 0,
            payment_terms INT DEFAULT 30,
            invoice_prefix VARCHAR(20) DEFAULT 'INV-',
            currency_symbol VARCHAR(5) DEFAULT '$',
            currency_code VARCHAR(10) DEFAULT 'USD',
            date_format VARCHAR(20) DEFAULT 'Y-m-d',
            time_format VARCHAR(20) DEFAULT 'H:i',
            timezone VARCHAR(50) DEFAULT 'Asia/Karachi',
            invoice_footer TEXT,
            late_fee_percentage DECIMAL(5,2) DEFAULT 2,
            enable_late_fees TINYINT(1) DEFAULT 0,
            auto_generate_invoices TINYINT(1) DEFAULT 0,
            send_email_notifications TINYINT(1) DEFAULT 1,
            send_sms_notifications TINYINT(1) DEFAULT 0,
            billing_address TEXT,
            billing_phone VARCHAR(20),
            billing_email VARCHAR(100),
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
} catch (PDOException $e) {
    error_log("Error creating billing_settings table: " . $e->getMessage());
}

// Load settings from database
try {
    $stmt = $pdo->query("SELECT * FROM billing_settings WHERE id = 1");
    $db_settings = $stmt->fetch();
    if ($db_settings) {
        foreach ($db_settings as $key => $value) {
            if ($key !== 'id' && isset($settings[$key])) {
                $settings[$key] = $value;
            }
        }
    }
} catch (PDOException $e) {
    error_log("Error fetching billing settings: " . $e->getMessage());
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'general') {
        $tax_rate = floatval($_POST['tax_rate'] ?? 0);
        $default_discount = floatval($_POST['default_discount'] ?? 0);
        $payment_terms = intval($_POST['payment_terms'] ?? 30);
        $invoice_prefix = trim($_POST['invoice_prefix'] ?? 'INV-');
        $currency_symbol = trim($_POST['currency_symbol'] ?? '$');
        $currency_code = trim($_POST['currency_code'] ?? 'USD');
        $date_format = trim($_POST['date_format'] ?? 'Y-m-d');
        $time_format = trim($_POST['time_format'] ?? 'H:i');
        $timezone = trim($_POST['timezone'] ?? 'Asia/Karachi');
        $invoice_footer = trim($_POST['invoice_footer'] ?? '');
        $late_fee_percentage = floatval($_POST['late_fee_percentage'] ?? 2);
        $enable_late_fees = isset($_POST['enable_late_fees']) ? 1 : 0;
        $auto_generate_invoices = isset($_POST['auto_generate_invoices']) ? 1 : 0;
        $send_email_notifications = isset($_POST['send_email_notifications']) ? 1 : 0;
        $send_sms_notifications = isset($_POST['send_sms_notifications']) ? 1 : 0;
        $billing_address = trim($_POST['billing_address'] ?? '');
        $billing_phone = trim($_POST['billing_phone'] ?? '');
        $billing_email = trim($_POST['billing_email'] ?? '');
        
        // Validate
        if ($tax_rate < 0 || $tax_rate > 100) {
            $errors['tax_rate'] = 'Tax rate must be between 0 and 100';
        }
        if ($default_discount < 0 || $default_discount > 100) {
            $errors['default_discount'] = 'Discount must be between 0 and 100';
        }
        if ($payment_terms < 1) {
            $errors['payment_terms'] = 'Payment terms must be at least 1 day';
        }
        if (empty($invoice_prefix)) {
            $errors['invoice_prefix'] = 'Invoice prefix is required';
        }
        if ($late_fee_percentage < 0 || $late_fee_percentage > 50) {
            $errors['late_fee_percentage'] = 'Late fee must be between 0 and 50';
        }
        if (!empty($billing_email) && !filter_var($billing_email, FILTER_VALIDATE_EMAIL)) {
            $errors['billing_email'] = 'Please enter a valid email address';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO billing_settings (
                        id, tax_rate, default_discount, payment_terms, invoice_prefix,
                        currency_symbol, currency_code, date_format, time_format, timezone,
                        invoice_footer, late_fee_percentage, enable_late_fees,
                        auto_generate_invoices, send_email_notifications, send_sms_notifications,
                        billing_address, billing_phone, billing_email
                    ) VALUES (
                        1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                    ) ON DUPLICATE KEY UPDATE
                        tax_rate = VALUES(tax_rate),
                        default_discount = VALUES(default_discount),
                        payment_terms = VALUES(payment_terms),
                        invoice_prefix = VALUES(invoice_prefix),
                        currency_symbol = VALUES(currency_symbol),
                        currency_code = VALUES(currency_code),
                        date_format = VALUES(date_format),
                        time_format = VALUES(time_format),
                        timezone = VALUES(timezone),
                        invoice_footer = VALUES(invoice_footer),
                        late_fee_percentage = VALUES(late_fee_percentage),
                        enable_late_fees = VALUES(enable_late_fees),
                        auto_generate_invoices = VALUES(auto_generate_invoices),
                        send_email_notifications = VALUES(send_email_notifications),
                        send_sms_notifications = VALUES(send_sms_notifications),
                        billing_address = VALUES(billing_address),
                        billing_phone = VALUES(billing_phone),
                        billing_email = VALUES(billing_email)
                ");
                
                $stmt->execute([
                    $tax_rate, $default_discount, $payment_terms, $invoice_prefix,
                    $currency_symbol, $currency_code, $date_format, $time_format, $timezone,
                    $invoice_footer, $late_fee_percentage, $enable_late_fees,
                    $auto_generate_invoices, $send_email_notifications, $send_sms_notifications,
                    $billing_address, $billing_phone, $billing_email
                ]);
                
                // Update settings array
                foreach ($settings as $key => $value) {
                    if (isset($_POST[$key])) {
                        $settings[$key] = $_POST[$key];
                    }
                }
                $settings['enable_late_fees'] = $enable_late_fees;
                $settings['auto_generate_invoices'] = $auto_generate_invoices;
                $settings['send_email_notifications'] = $send_email_notifications;
                $settings['send_sms_notifications'] = $send_sms_notifications;
                
                $success = true;
                $success_message = "Billing settings updated successfully!";
            } catch (PDOException $e) {
                error_log("Error saving billing settings: " . $e->getMessage());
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
                $stmt->execute([$full_name, $email, $phone, $billing_user_id]);
                
                // Update session
                $_SESSION['full_name'] = $full_name;
                $_SESSION['email'] = $email;
                $billing_name = $full_name;
                $billing_email = $email;
                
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
                $stmt->execute([$billing_user_id]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($current_password, $user['password_hash'])) {
                    // Update password
                    $new_hash = password_hash($new_password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                    $stmt->execute([$new_hash, $billing_user_id]);
                    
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

// Get billing officer profile data
$profile = [
    'full_name' => $billing_name,
    'email' => $billing_email,
    'phone' => ''
];

try {
    $stmt = $pdo->prepare("SELECT phone FROM users WHERE id = ?");
    $stmt->execute([$billing_user_id]);
    $user = $stmt->fetch();
    if ($user) {
        $profile['phone'] = $user['phone'] ?? '';
    }
} catch (PDOException $e) {
    error_log("Error fetching profile: " . $e->getMessage());
}

// Timezones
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing Settings - Carepoint HMS</title>
    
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
                <h1>Carepoint <span>Billing</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-calculator"></i>
                    <?php echo htmlspecialchars($billing_name); ?> · <?php echo htmlspecialchars($billing_id); ?>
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
                        <p class="subtitle">Configure billing system preferences</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="generalForm">
                <input type="hidden" name="action" value="general">
                <div class="form-grid">
                    <!-- Tax Rate -->
                    <div class="form-group">
                        <label for="tax_rate">Tax Rate (%)</label>
                        <input type="number" step="0.01" id="tax_rate" name="tax_rate" 
                               value="<?php echo htmlspecialchars($settings['tax_rate']); ?>" 
                               min="0" max="100">
                        <div class="field-error" id="tax_rate_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">Default tax rate applied to invoices</div>
                    </div>

                    <!-- Default Discount -->
                    <div class="form-group">
                        <label for="default_discount">Default Discount (%)</label>
                        <input type="number" step="0.01" id="default_discount" name="default_discount" 
                               value="<?php echo htmlspecialchars($settings['default_discount']); ?>" 
                               min="0" max="100">
                        <div class="field-error" id="default_discount_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Payment Terms -->
                    <div class="form-group">
                        <label for="payment_terms">Payment Terms (days)</label>
                        <input type="number" id="payment_terms" name="payment_terms" 
                               value="<?php echo htmlspecialchars($settings['payment_terms']); ?>" 
                               min="1">
                        <div class="field-error" id="payment_terms_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">Number of days until invoice is due</div>
                    </div>

                    <!-- Late Fee Percentage -->
                    <div class="form-group">
                        <label for="late_fee_percentage">Late Fee Percentage (%)</label>
                        <input type="number" step="0.01" id="late_fee_percentage" name="late_fee_percentage" 
                               value="<?php echo htmlspecialchars($settings['late_fee_percentage']); ?>" 
                               min="0" max="50">
                        <div class="field-error" id="late_fee_percentage_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Invoice Prefix -->
                    <div class="form-group">
                        <label for="invoice_prefix">Invoice Prefix</label>
                        <input type="text" id="invoice_prefix" name="invoice_prefix" 
                               value="<?php echo htmlspecialchars($settings['invoice_prefix']); ?>">
                        <div class="field-error" id="invoice_prefix_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">Prefix for invoice numbers (e.g., INV-)</div>
                    </div>

                    <!-- Currency Symbol -->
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

                    <!-- Currency Code -->
                    <div class="form-group">
                        <label for="currency_code">Currency Code</label>
                        <input type="text" id="currency_code" name="currency_code" 
                               value="<?php echo htmlspecialchars($settings['currency_code']); ?>">
                        <div class="field-hint">ISO currency code (e.g., USD, EUR, PKR)</div>
                    </div>

                    <!-- Date Format -->
                    <div class="form-group">
                        <label for="date_format">Date Format</label>
                        <select id="date_format" name="date_format">
                            <option value="Y-m-d" <?php echo $settings['date_format'] === 'Y-m-d' ? 'selected' : ''; ?>>YYYY-MM-DD</option>
                            <option value="d-m-Y" <?php echo $settings['date_format'] === 'd-m-Y' ? 'selected' : ''; ?>>DD-MM-YYYY</option>
                            <option value="m-d-Y" <?php echo $settings['date_format'] === 'm-d-Y' ? 'selected' : ''; ?>>MM-DD-YYYY</option>
                            <option value="M d, Y" <?php echo $settings['date_format'] === 'M d, Y' ? 'selected' : ''; ?>>Mon DD, YYYY</option>
                        </select>
                    </div>

                    <!-- Time Format -->
                    <div class="form-group">
                        <label for="time_format">Time Format</label>
                        <select id="time_format" name="time_format">
                            <option value="H:i" <?php echo $settings['time_format'] === 'H:i' ? 'selected' : ''; ?>>24-hour (HH:MM)</option>
                            <option value="h:i A" <?php echo $settings['time_format'] === 'h:i A' ? 'selected' : ''; ?>>12-hour (HH:MM AM/PM)</option>
                        </select>
                    </div>

                    <!-- Timezone -->
                    <div class="form-group">
                        <label for="timezone">Timezone</label>
                        <select id="timezone" name="timezone">
                            <?php foreach ($timezones as $value => $label): ?>
                            <option value="<?php echo $value; ?>" <?php echo $settings['timezone'] === $value ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($label); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Billing Address -->
                    <div class="form-group full-width">
                        <label for="billing_address">Billing Address</label>
                        <textarea id="billing_address" name="billing_address" rows="2"><?php echo htmlspecialchars($settings['billing_address']); ?></textarea>
                    </div>

                    <!-- Billing Phone -->
                    <div class="form-group">
                        <label for="billing_phone">Billing Phone</label>
                        <input type="tel" id="billing_phone" name="billing_phone" 
                               value="<?php echo htmlspecialchars($settings['billing_phone']); ?>">
                    </div>

                    <!-- Billing Email -->
                    <div class="form-group">
                        <label for="billing_email">Billing Email</label>
                        <input type="email" id="billing_email" name="billing_email" 
                               value="<?php echo htmlspecialchars($settings['billing_email']); ?>">
                        <div class="field-error" id="billing_email_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Invoice Footer -->
                    <div class="form-group full-width">
                        <label for="invoice_footer">Invoice Footer</label>
                        <textarea id="invoice_footer" name="invoice_footer" rows="2"><?php echo htmlspecialchars($settings['invoice_footer']); ?></textarea>
                        <div class="field-hint">Text displayed at the bottom of every invoice</div>
                    </div>

                    <!-- Checkbox Options -->
                    <div class="form-group full-width">
                        <div class="checkbox-group">
                            <input type="checkbox" id="enable_late_fees" name="enable_late_fees" 
                                   <?php echo $settings['enable_late_fees'] ? 'checked' : ''; ?>>
                            <label for="enable_late_fees">Enable Late Fees</label>
                        </div>
                        <div class="checkbox-group">
                            <input type="checkbox" id="auto_generate_invoices" name="auto_generate_invoices" 
                                   <?php echo $settings['auto_generate_invoices'] ? 'checked' : ''; ?>>
                            <label for="auto_generate_invoices">Auto-generate Invoices</label>
                        </div>
                        <div class="checkbox-group">
                            <input type="checkbox" id="send_email_notifications" name="send_email_notifications" 
                                   <?php echo $settings['send_email_notifications'] ? 'checked' : ''; ?>>
                            <label for="send_email_notifications">Send Email Notifications</label>
                        </div>
                        <div class="checkbox-group">
                            <input type="checkbox" id="send_sms_notifications" name="send_sms_notifications" 
                                   <?php echo $settings['send_sms_notifications'] ? 'checked' : ''; ?>>
                            <label for="send_sms_notifications">Send SMS Notifications</label>
                        </div>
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
                            <span class="btn-text"><i class="fas fa-save"></i> Save Settings</span>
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
                        <input type="text" value="<?php echo htmlspecialchars($billing_id); ?>" disabled style="background: var(--surface);">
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
        document.getElementById('tax_rate').addEventListener('blur', function() {
            const value = parseFloat(this.value);
            if (isNaN(value) || value < 0 || value > 100) {
                showFieldError('tax_rate', 'Tax rate must be between 0 and 100');
            } else {
                clearFieldError('tax_rate');
            }
        });

        document.getElementById('default_discount').addEventListener('blur', function() {
            const value = parseFloat(this.value);
            if (isNaN(value) || value < 0 || value > 100) {
                showFieldError('default_discount', 'Discount must be between 0 and 100');
            } else {
                clearFieldError('default_discount');
            }
        });

        document.getElementById('payment_terms').addEventListener('blur', function() {
            const value = parseInt(this.value);
            if (isNaN(value) || value < 1) {
                showFieldError('payment_terms', 'Payment terms must be at least 1 day');
            } else {
                clearFieldError('payment_terms');
            }
        });

        document.getElementById('late_fee_percentage').addEventListener('blur', function() {
            const value = parseFloat(this.value);
            if (isNaN(value) || value < 0 || value > 50) {
                showFieldError('late_fee_percentage', 'Late fee must be between 0 and 50');
            } else {
                clearFieldError('late_fee_percentage');
            }
        });

        document.getElementById('invoice_prefix').addEventListener('blur', function() {
            if (!this.value.trim()) {
                showFieldError('invoice_prefix', 'Invoice prefix is required');
            } else {
                clearFieldError('invoice_prefix');
            }
        });

        document.getElementById('billing_email').addEventListener('blur', function() {
            const value = this.value.trim();
            if (value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                showFieldError('billing_email', 'Please enter a valid email address');
            } else {
                clearFieldError('billing_email');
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
        document.getElementById('generalForm').addEventListener('submit', function(e) {
            let isValid = true;
            
            const taxRate = parseFloat(document.getElementById('tax_rate').value);
            const discount = parseFloat(document.getElementById('default_discount').value);
            const terms = parseInt(document.getElementById('payment_terms').value);
            const prefix = document.getElementById('invoice_prefix').value.trim();
            const lateFee = parseFloat(document.getElementById('late_fee_percentage').value);
            const billingEmail = document.getElementById('billing_email').value.trim();
            
            if (isNaN(taxRate) || taxRate < 0 || taxRate > 100) {
                showFieldError('tax_rate', 'Tax rate must be between 0 and 100');
                isValid = false;
            }
            if (isNaN(discount) || discount < 0 || discount > 100) {
                showFieldError('default_discount', 'Discount must be between 0 and 100');
                isValid = false;
            }
            if (isNaN(terms) || terms < 1) {
                showFieldError('payment_terms', 'Payment terms must be at least 1 day');
                isValid = false;
            }
            if (!prefix) {
                showFieldError('invoice_prefix', 'Invoice prefix is required');
                isValid = false;
            }
            if (isNaN(lateFee) || lateFee < 0 || lateFee > 50) {
                showFieldError('late_fee_percentage', 'Late fee must be between 0 and 50');
                isValid = false;
            }
            if (billingEmail && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(billingEmail)) {
                showFieldError('billing_email', 'Please enter a valid email address');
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