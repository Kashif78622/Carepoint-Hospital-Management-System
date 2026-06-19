<?php
// admin/departments.php - Department Management with fixed search loading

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

require_once __DIR__ . '/../config.php';

// Initialize variables
$departments = [];
$filtered_departments = [];
$errors = [];
$success = false;
$success_message = '';
$edit_data = null;
$is_edit_mode = false;
$search_query = '';

// Get database connection
$pdo = getDBConnection();

// =============================================
// HANDLE ACTIONS
// =============================================

// GET - Edit
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
        $stmt->execute([$id]);
        $edit_data = $stmt->fetch();
        if ($edit_data) {
            $is_edit_mode = true;
            $edit_data = (object)$edit_data;
        }
    } catch (PDOException $e) {
        error_log("Error fetching department: " . $e->getMessage());
    }
}

// Handle AJAX search request
if (isset($_GET['ajax_search'])) {
    $search_term = trim($_GET['search'] ?? '');
    header('Content-Type: application/json');
    
    try {
        if (empty($search_term)) {
            $stmt = $pdo->query("SELECT * FROM departments ORDER BY is_active DESC, name ASC");
            $results = $stmt->fetchAll();
        } else {
            $search_like = '%' . $search_term . '%';
            $stmt = $pdo->prepare("
                SELECT * FROM departments 
                WHERE code LIKE ? 
                OR name LIKE ? 
                OR description LIKE ? 
                ORDER BY is_active DESC, name ASC
            ");
            $stmt->execute([$search_like, $search_like, $search_like]);
            $results = $stmt->fetchAll();
        }
        
        // Format results for JSON
        $formatted_results = array_map(function($dept) {
            return [
                'id' => $dept['id'],
                'code' => $dept['code'],
                'name' => $dept['name'],
                'description' => $dept['description'] ?? '-',
                'is_active' => (bool)$dept['is_active'],
                'status_class' => $dept['is_active'] ? 'active' : 'inactive',
                'status_text' => $dept['is_active'] ? 'Active' : 'Inactive'
            ];
        }, $results);
        
        echo json_encode(['success' => true, 'data' => $formatted_results, 'total' => count($formatted_results)]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// POST - Add, Update, Delete, Toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ===== ADD NEW DEPARTMENT =====
    if ($action === 'add') {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        
        // Validate
        if (empty($code)) {
            $errors['code'] = 'Department code is required';
        } elseif (strlen($code) > 20) {
            $errors['code'] = 'Code must be 20 characters or less';
        } elseif (!preg_match('/^[A-Z0-9_\-]+$/', $code)) {
            $errors['code'] = 'Code can only contain letters, numbers, underscore and hyphen';
        }
        
        if (empty($name)) {
            $errors['name'] = 'Department name is required';
        } elseif (strlen($name) > 100) {
            $errors['name'] = 'Name must be 100 characters or less';
        }
        
        // Check if code exists
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("SELECT id FROM departments WHERE code = ?");
                $stmt->execute([$code]);
                if ($stmt->fetch()) {
                    $errors['code'] = 'This code already exists';
                }
            } catch (PDOException $e) {
                error_log("Error checking code: " . $e->getMessage());
            }
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO departments (code, name, description) VALUES (?, ?, ?)");
                $stmt->execute([$code, $name, $description]);
                $success = true;
                $success_message = "Department '$name' created successfully!";
                $edit_data = null;
                $is_edit_mode = false;
            } catch (PDOException $e) {
                error_log("Error adding department: " . $e->getMessage());
                $errors['general'] = 'Failed to create department. Please try again.';
            }
        } else {
            $edit_data = (object)[
                'code' => $code,
                'name' => $name,
                'description' => $description
            ];
            $is_edit_mode = false;
        }
    }
    
    // ===== UPDATE DEPARTMENT =====
    if ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        
        // Validate
        if (empty($code)) {
            $errors['code'] = 'Department code is required';
        } elseif (strlen($code) > 20) {
            $errors['code'] = 'Code must be 20 characters or less';
        } elseif (!preg_match('/^[A-Z0-9_\-]+$/', $code)) {
            $errors['code'] = 'Code can only contain letters, numbers, underscore and hyphen';
        }
        
        if (empty($name)) {
            $errors['name'] = 'Department name is required';
        } elseif (strlen($name) > 100) {
            $errors['name'] = 'Name must be 100 characters or less';
        }
        
        // Check if code exists for other department
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("SELECT id FROM departments WHERE code = ? AND id != ?");
                $stmt->execute([$code, $id]);
                if ($stmt->fetch()) {
                    $errors['code'] = 'This code is already used by another department';
                }
            } catch (PDOException $e) {
                error_log("Error checking code: " . $e->getMessage());
            }
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("UPDATE departments SET code = ?, name = ?, description = ? WHERE id = ?");
                $stmt->execute([$code, $name, $description, $id]);
                $success = true;
                $success_message = "Department '$name' updated successfully!";
                $edit_data = null;
                $is_edit_mode = false;
            } catch (PDOException $e) {
                error_log("Error updating department: " . $e->getMessage());
                $errors['general'] = 'Failed to update department. Please try again.';
            }
        } else {
            $edit_data = (object)[
                'id' => $id,
                'code' => $code,
                'name' => $name,
                'description' => $description
            ];
            $is_edit_mode = true;
        }
    }
    
    // ===== DELETE DEPARTMENT =====
    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE department = (SELECT name FROM departments WHERE id = ?)");
            $stmt->execute([$id]);
            $result = $stmt->fetch();
            
            if ($result['count'] > 0) {
                $errors['general'] = 'This department is assigned to users and cannot be deleted. Deactivate it instead.';
            } else {
                $stmt = $pdo->prepare("DELETE FROM departments WHERE id = ?");
                $stmt->execute([$id]);
                $success = true;
                $success_message = "Department deleted successfully!";
            }
        } catch (PDOException $e) {
            error_log("Error deleting department: " . $e->getMessage());
            $errors['general'] = 'Failed to delete department. Please try again.';
        }
    }
    
    // ===== TOGGLE DEPARTMENT STATUS =====
    if ($action === 'toggle') {
        $id = intval($_POST['id'] ?? 0);
        
        try {
            $stmt = $pdo->prepare("UPDATE departments SET is_active = NOT is_active WHERE id = ?");
            $stmt->execute([$id]);
            $success = true;
            $success_message = "Department status updated successfully!";
        } catch (PDOException $e) {
            error_log("Error toggling department: " . $e->getMessage());
            $errors['general'] = 'Failed to update department status.';
        }
    }
}

// =============================================
// FETCH ALL DEPARTMENTS (for initial load)
// =============================================
try {
    $stmt = $pdo->query("SELECT * FROM departments ORDER BY is_active DESC, name ASC");
    $departments = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching departments: " . $e->getMessage());
}

// If search query exists in URL, filter for display
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search_query = trim($_GET['search']);
    $search_lower = strtolower($search_query);
    
    $filtered_departments = array_filter($departments, function($dept) use ($search_lower) {
        return strpos(strtolower($dept['code']), $search_lower) !== false ||
               strpos(strtolower($dept['name']), $search_lower) !== false ||
               strpos(strtolower($dept['description'] ?? ''), $search_lower) !== false;
    });
} else {
    $filtered_departments = $departments;
}

// Calculate stats
$total = count($departments);
$active = count(array_filter($departments, fn($d) => $d['is_active'] == 1));
$inactive = $total - $active;
$search_results = count($filtered_departments);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Department Management - Carepoint HMS</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="../favicon.ico">
    <link rel="shortcut icon" href="../favicon.ico">
    
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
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
        .btn-sm { padding: 6px 14px; font-size: 12px; }
        .btn-xs { padding: 4px 10px; font-size: 11px; }

        .btn-primary { background: var(--accent-dark); color: #fff; }
        .btn-primary:hover { background: var(--accent); }
        .btn-secondary { background: #5c6770; color: #fff; }
        .btn-secondary:hover { background: #4a545c; }
        .btn-danger { background: var(--error); color: #fff; }
        .btn-danger:hover { background: #c82333; }
        .btn-success { background: var(--good); color: #fff; }
        .btn-success:hover { background: #218838; }
        .btn-warning { background: var(--warning); color: #fff; }
        .btn-warning:hover { background: #d39e00; }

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

        /* Stats Bar */
        .stats-bar {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }

        .stat-item {
            background: var(--surface);
            padding: 12px 16px;
            border-radius: var(--radius-sm);
            text-align: center;
            border-left: 3px solid var(--accent);
        }

        .stat-item .number {
            font-family: var(--font-display);
            font-size: 22px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .stat-item .label {
            font-size: 11px;
            color: var(--ink-soft);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }

        /* Search Bar */
        .search-section {
            display: flex;
            gap: 12px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            align-items: center;
        }

        .search-wrapper {
            flex: 1;
            position: relative;
            min-width: 200px;
        }

        .search-wrapper i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--ink-faint);
        }

        .search-wrapper input {
            width: 100%;
            padding: 10px 12px 10px 38px;
            font-size: 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            background: var(--card);
            color: var(--ink);
        }

        .search-wrapper input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }

        .search-wrapper input::placeholder {
            color: var(--ink-faint);
        }

        /* Search loading - positioned correctly */
        .search-loading {
            display: none;
            color: var(--accent);
            font-size: 13px;
            white-space: nowrap;
        }

        .search-loading.active {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .search-results-info {
            font-size: 13px;
            color: var(--ink-soft);
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .search-results-info .highlight {
            font-weight: 600;
            color: var(--accent-dark);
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
        .form-group textarea:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }

        .form-group input.error,
        .form-group textarea.error {
            border-color: var(--error);
        }

        .form-group input.error:focus,
        .form-group textarea.error:focus {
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

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 10px;
            padding-top: 16px;
            border-top: 1px solid var(--line-soft);
        }

        /* Table */
        .table-wrapper { overflow-x: auto; }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        table th {
            text-align: left;
            padding: 12px 14px;
            background: var(--surface);
            color: var(--ink-soft);
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid var(--line);
        }

        table td {
            padding: 12px 14px;
            border-bottom: 1px solid var(--line-soft);
            color: var(--ink);
            vertical-align: middle;
        }

        table tr:hover td { background: var(--surface); }

        .status-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .status-badge.active { background: #d4edda; color: var(--good); }
        .status-badge.inactive { background: #f8d7da; color: var(--error); }

        .code-badge {
            font-family: var(--font-mono);
            background: var(--surface);
            padding: 2px 10px;
            border-radius: 4px;
            font-size: 12px;
        }

        .actions {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--ink-faint);
        }

        .empty-state i {
            font-size: 48px;
            margin-bottom: 12px;
            display: block;
        }

        .highlight-match {
            background: #fff3cd;
            padding: 0 2px;
            border-radius: 2px;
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

        .toast.error .toast-icon { background: var(--error-bg); color: var(--error); }
        .toast.success .toast-icon { background: #d4edda; color: var(--good); }
        .toast.warning .toast-icon { background: var(--warning-bg); color: #856404; }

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

        .dialog-overlay.active { display: flex; }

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
        .dialog-icon.error { background: var(--error-bg); color: var(--error); }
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

        /* Highlight animation */
        .highlight-edit {
            animation: highlightPulse 2s ease;
        }

        @keyframes highlightPulse {
            0% { border-left-color: var(--accent); border-left-width: 4px; }
            50% { border-left-color: var(--accent); border-left-width: 8px; }
            100% { border-left-color: var(--accent); border-left-width: 4px; }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .form-grid { grid-template-columns: 1fr; }
            .card { padding: 16px 18px; }
            .stats-bar { grid-template-columns: repeat(2, 1fr); }
            .dialog-buttons { flex-direction: column; }
            .search-section { flex-direction: column; align-items: stretch; }
            .search-wrapper { min-width: 100%; }
            .search-loading { white-space: normal; }
        }

        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
            .actions { flex-direction: column; }
        }
    </style>
</head>
<body>
    <div class="toast-container" id="toastContainer"></div>

    <!-- Dialog Overlay -->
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
                <h1>Carepoint <span>Admin</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <?php echo htmlspecialchars($admin_name); ?> · <?php echo htmlspecialchars($admin_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- Department Management -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-building"></i>
                    <div>
                        <h2>Department Management</h2>
                        <p class="subtitle">Manage hospital departments and their status</p>
                    </div>
                </div>
                <button class="btn btn-success" onclick="scrollToForm()">
                    <i class="fas fa-plus"></i> Add Department
                </button>
            </div>

            <!-- Stats -->
            <div class="stats-bar">
                <div class="stat-item" style="border-left-color: var(--accent);">
                    <div class="number"><?php echo $total; ?></div>
                    <div class="label">Total Departments</div>
                </div>
                <div class="stat-item" style="border-left-color: var(--good);">
                    <div class="number" style="color: var(--good);"><?php echo $active; ?></div>
                    <div class="label">Active</div>
                </div>
                <div class="stat-item" style="border-left-color: var(--error);">
                    <div class="number" style="color: var(--error);"><?php echo $inactive; ?></div>
                    <div class="label">Inactive</div>
                </div>
            </div>

            <!-- Search Bar -->
            <div class="search-section">
                <div class="search-wrapper">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" 
                           placeholder="Search by code, name, or description..." 
                           value="<?php echo htmlspecialchars($search_query); ?>"
                           autocomplete="off">
                </div>
                <div class="search-loading" id="searchLoading">
                    <i class="fas fa-spinner fa-spin"></i> Searching...
                </div>
                <div class="search-results-info" id="searchResultsInfo">
                    <?php if (!empty($search_query)): ?>
                        <i class="fas fa-filter"></i>
                        Showing <span class="highlight" id="resultCount"><?php echo $search_results; ?></span> 
                        result(s) for "<span class="highlight"><?php echo htmlspecialchars($search_query); ?></span>"
                        <a href="departments.php" class="btn btn-secondary btn-xs" style="color: white;">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    <?php else: ?>
                        <i class="fas fa-database"></i>
                        Showing all <span class="highlight"><?php echo $total; ?></span> departments
                    <?php endif; ?>
                </div>
            </div>

            <!-- Department Table -->
            <div class="table-wrapper" id="tableWrapper">
                <?php if (count($filtered_departments) > 0): ?>
                <table id="departmentTable">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Department Name</th>
                            <th>Description</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        <?php foreach ($filtered_departments as $dept): ?>
                        <tr id="dept-<?php echo $dept['id']; ?>">
                            <td><span class="code-badge"><?php echo htmlspecialchars($dept['code']); ?></span></td>
                            <td>
                                <strong>
                                    <?php 
                                        $name = htmlspecialchars($dept['name']);
                                        if (!empty($search_query)) {
                                            $search_lower = strtolower($search_query);
                                            $name_lower = strtolower($dept['name']);
                                            if (strpos($name_lower, $search_lower) !== false) {
                                                $parts = explode($search_query, $name, 2);
                                                echo $parts[0] . '<span class="highlight-match">' . htmlspecialchars($search_query) . '</span>' . ($parts[1] ?? '');
                                            } else {
                                                echo $name;
                                            }
                                        } else {
                                            echo $name;
                                        }
                                    ?>
                                </strong>
                            </td>
                            <td>
                                <?php 
                                    $desc = htmlspecialchars($dept['description'] ?? '-');
                                    if (!empty($search_query) && $desc !== '-') {
                                        $search_lower = strtolower($search_query);
                                        $desc_lower = strtolower($desc);
                                        if (strpos($desc_lower, $search_lower) !== false) {
                                            $parts = explode($search_query, $desc, 2);
                                            echo $parts[0] . '<span class="highlight-match">' . htmlspecialchars($search_query) . '</span>' . ($parts[1] ?? '');
                                        } else {
                                            echo $desc;
                                        }
                                    } else {
                                        echo $desc;
                                    }
                                ?>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $dept['is_active'] ? 'active' : 'inactive'; ?>">
                                    <?php echo $dept['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="departments.php?edit=<?php echo $dept['id']; ?><?php echo !empty($search_query) ? '&search=' . urlencode($search_query) : ''; ?>" 
                                       class="btn btn-primary btn-xs" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?php echo $dept['id']; ?>">
                                        <button type="submit" class="btn <?php echo $dept['is_active'] ? 'btn-warning' : 'btn-success'; ?> btn-xs" 
                                                title="<?php echo $dept['is_active'] ? 'Deactivate' : 'Activate'; ?>">
                                            <i class="fas <?php echo $dept['is_active'] ? 'fa-pause' : 'fa-play'; ?>"></i>
                                        </button>
                                    </form>
                                    <button onclick="showDeleteDialog(<?php echo $dept['id']; ?>, '<?php echo htmlspecialchars($dept['name']); ?>')" 
                                            class="btn btn-danger btn-xs" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state" id="emptyState">
                    <i class="fas fa-search"></i>
                    <p>No departments found matching "<strong><?php echo htmlspecialchars($search_query); ?></strong>"</p>
                    <p style="margin-top: 8px; font-size: 13px;">
                        <a href="departments.php" style="color: var(--accent);">Clear search</a> or 
                        <a href="#" onclick="scrollToForm(); return false;" style="color: var(--accent);">add a new department</a>
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Add/Edit Department Form -->
        <div class="card <?php echo $edit_data ? 'highlight-edit' : ''; ?>" id="departmentForm">
            <div class="card-header">
                <div class="left">
                    <i class="fas <?php echo $edit_data ? 'fa-edit' : 'fa-plus-circle'; ?>"></i>
                    <div>
                        <h2><?php echo $edit_data ? 'Edit Department' : 'Add New Department'; ?></h2>
                        <p class="subtitle"><?php echo $edit_data ? 'Update department information' : 'Create a new department in the system'; ?></p>
                    </div>
                </div>
                <?php if ($edit_data): ?>
                <a href="departments.php<?php echo !empty($search_query) ? '?search=' . urlencode($search_query) : ''; ?>" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancel Edit
                </a>
                <?php endif; ?>
            </div>

            <form method="POST" id="deptForm" novalidate>
                <input type="hidden" name="action" value="<?php echo $edit_data ? 'update' : 'add'; ?>">
                <?php if ($edit_data && isset($edit_data->id)): ?>
                <input type="hidden" name="id" value="<?php echo $edit_data->id; ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="code">
                            Department Code <span class="required">*</span>
                            <span class="hint">(e.g., ER, OPD, ICU)</span>
                        </label>
                        <input type="text" id="code" name="code" 
                               placeholder="Enter department code" 
                               value="<?php echo htmlspecialchars($edit_data->code ?? ''); ?>"
                               maxlength="20" required>
                        <div class="field-error" id="code_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="name">
                            Department Name <span class="required">*</span>
                            <span class="hint">(Full department name)</span>
                        </label>
                        <input type="text" id="name" name="name" 
                               placeholder="Enter department name" 
                               value="<?php echo htmlspecialchars($edit_data->name ?? ''); ?>"
                               maxlength="100" required>
                        <div class="field-error" id="name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group full-width">
                        <label for="description">Description <span class="hint">(Optional)</span></label>
                        <textarea id="description" name="description" rows="3" 
                                  placeholder="Brief description of the department's function"><?php echo htmlspecialchars($edit_data->description ?? ''); ?></textarea>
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
                        <button type="submit" class="btn btn-primary" id="submitBtn">
                            <i class="fas <?php echo $edit_data ? 'fa-save' : 'fa-plus'; ?>"></i>
                            <?php echo $edit_data ? 'Update Department' : 'Add Department'; ?>
                        </button>
                        <?php if ($edit_data): ?>
                        <a href="departments.php<?php echo !empty($search_query) ? '?search=' . urlencode($search_query) : ''; ?>" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                        <?php endif; ?>
                        <button type="button" class="btn btn-secondary" id="resetBtn">
                            <i class="fas fa-undo"></i> Reset
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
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
        // DIALOG
        // ============================================
        // ============================================
// DIALOG - Fixed HTML rendering
// ============================================
function showDialog(title, message, type = 'warning', confirmText = 'Confirm', cancelText = 'Cancel') {
    return new Promise((resolve) => {
        const overlay = document.getElementById('dialogOverlay');
        const icon = document.getElementById('dialogIcon');
        const titleEl = document.getElementById('dialogTitle');
        const messageEl = document.getElementById('dialogMessage');
        const confirmBtn = document.getElementById('dialogConfirm');
        const cancelBtn = document.getElementById('dialogCancel');

        // Set icon
        icon.className = 'dialog-icon ' + type;
        const icons = { warning: '⚠️', success: '✅', error: '❌', info: 'ℹ️' };
        icon.textContent = icons[type] || 'ℹ️';

        // Set content
        titleEl.textContent = title;
        // Use innerHTML to render HTML tags properly
        messageEl.innerHTML = message;
        confirmBtn.textContent = confirmText;
        cancelBtn.textContent = cancelText;

        // Set button style
        confirmBtn.className = 'dialog-btn ' + (type === 'danger' ? 'danger' : 'primary');

        // Show overlay
        overlay.classList.add('active');

        // Cleanup function
        const cleanup = () => {
            overlay.classList.remove('active');
            confirmBtn.onclick = null;
            cancelBtn.onclick = null;
            overlay.onclick = null;
        };

        // Handle confirm
        confirmBtn.onclick = () => { 
            cleanup(); 
            resolve(true); 
        };

        // Handle cancel
        cancelBtn.onclick = () => { 
            cleanup(); 
            resolve(false); 
        };

        // Handle clicking outside
        overlay.onclick = (e) => { 
            if (e.target === overlay) { 
                cleanup(); 
                resolve(false); 
            } 
        };
    });
}

// ============================================
// DELETE CONFIRMATION - Fixed
// ============================================
function showDeleteDialog(id, name) {
    // Close any open dialog first
    const overlay = document.getElementById('dialogOverlay');
    if (overlay.classList.contains('active')) {
        overlay.classList.remove('active');
    }
    
    // Show the dialog with properly formatted HTML
    showDialog(
        'Delete Department',
        'Are you sure you want to delete <strong>"' + name + '"</strong>?<br><br>This action cannot be undone. Users assigned to this department will lose their department assignment.',
        'danger',
        'Delete',
        'Cancel'
    ).then((confirmed) => {
        if (confirmed) {
            // Submit the delete form
            const form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';
            form.innerHTML = `
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="${id}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    }).catch((error) => {
        console.error('Dialog error:', error);
        showToast('Error', 'An error occurred while showing the dialog.', 'error');
    });
}

// ============================================
// LOGOUT
// ============================================
document.getElementById('logoutBtn').addEventListener('click', function(e) {
    e.preventDefault();
    
    // Close any open dialog first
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
// RESET FORM
// ============================================
document.getElementById('resetBtn').addEventListener('click', function(e) {
    e.preventDefault();
    
    // Close any open dialog first
    const overlay = document.getElementById('dialogOverlay');
    if (overlay.classList.contains('active')) {
        overlay.classList.remove('active');
    }
    
    showDialog(
        'Reset Form',
        'Are you sure you want to reset the form? All entered data will be cleared.',
        'warning',
        'Reset',
        'Cancel'
    ).then((confirmed) => {
        if (confirmed) {
            const form = document.getElementById('deptForm');
            form.reset();
            document.querySelectorAll('.field-error').forEach(el => el.classList.remove('visible'));
            document.querySelectorAll('input, textarea').forEach(el => el.classList.remove('error'));
            
            <?php if ($edit_data): ?>
            const query = '<?php echo !empty($search_query) ? '?search=' . urlencode($search_query) : ''; ?>';
            window.location.href = 'departments.php' + query;
            <?php endif; ?>
            
            showToast('Form Reset', 'The form has been cleared.', 'success');
        }
    });
});

        // ============================================
        // SEARCH - AJAX with continuous typing
        // ============================================
        let searchTimeout;
        const searchInput = document.getElementById('searchInput');
        const searchLoading = document.getElementById('searchLoading');
        const tableBody = document.getElementById('tableBody');
        const emptyState = document.getElementById('emptyState');
        const resultCount = document.getElementById('resultCount');
        const searchResultsInfo = document.getElementById('searchResultsInfo');

        function performSearch() {
            const query = searchInput.value.trim();
            
            // Show loading indicator next to search
            searchLoading.classList.add('active');
            
            const url = new URL(window.location.href);
            url.searchParams.set('ajax_search', '1');
            url.searchParams.set('search', query);
            
            fetch(url.toString())
                .then(response => response.json())
                .then(data => {
                    searchLoading.classList.remove('active');
                    
                    if (data.success) {
                        updateTable(data.data, query);
                        updateSearchInfo(data.total, query);
                    } else {
                        showToast('Search Error', 'Failed to search departments.', 'error');
                    }
                })
                .catch(error => {
                    console.error('Search error:', error);
                    searchLoading.classList.remove('active');
                    showToast('Search Error', 'An error occurred while searching.', 'error');
                });
        }

        function updateTable(departments, query) {
            if (departments.length === 0) {
                if (emptyState) {
                    tableBody.innerHTML = '';
                    emptyState.style.display = 'block';
                }
                return;
            }
            
            if (emptyState) {
                emptyState.style.display = 'none';
            }
            
            let html = '';
            departments.forEach(dept => {
                let name = dept.name;
                let desc = dept.description || '-';
                
                // Highlight matching text
                if (query) {
                    const searchLower = query.toLowerCase();
                    const nameLower = name.toLowerCase();
                    const descLower = desc.toLowerCase();
                    
                    if (nameLower.includes(searchLower)) {
                        const parts = name.split(new RegExp('(' + query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi'));
                        name = parts.map((part, i) => {
                            if (i % 2 === 1) {
                                return `<span class="highlight-match">${part}</span>`;
                            }
                            return part;
                        }).join('');
                    }
                    
                    if (desc !== '-' && descLower.includes(searchLower)) {
                        const parts = desc.split(new RegExp('(' + query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi'));
                        desc = parts.map((part, i) => {
                            if (i % 2 === 1) {
                                return `<span class="highlight-match">${part}</span>`;
                            }
                            return part;
                        }).join('');
                    }
                }
                
                const statusClass = dept.is_active ? 'active' : 'inactive';
                const statusText = dept.is_active ? 'Active' : 'Inactive';
                const editUrl = `departments.php?edit=${dept.id}${query ? '&search=' + encodeURIComponent(query) : ''}`;
                
                html += `
                    <tr id="dept-${dept.id}">
                        <td><span class="code-badge">${dept.code}</span></td>
                        <td><strong>${name}</strong></td>
                        <td>${desc}</td>
                        <td>
                            <span class="status-badge ${statusClass}">
                                ${statusText}
                            </span>
                        </td>
                        <td>
                            <div class="actions">
                                <a href="${editUrl}" class="btn btn-primary btn-xs" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="${dept.id}">
                                    <button type="submit" class="btn ${dept.is_active ? 'btn-warning' : 'btn-success'} btn-xs" 
                                            title="${dept.is_active ? 'Deactivate' : 'Activate'}">
                                        <i class="fas ${dept.is_active ? 'fa-pause' : 'fa-play'}"></i>
                                    </button>
                                </form>
                                <button onclick="showDeleteDialog(${dept.id}, '${dept.name}')" 
                                        class="btn btn-danger btn-xs" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            });
            
            tableBody.innerHTML = html;
            
            // Update URL without page reload
            const url = new URL(window.location.href);
            if (query) {
                url.searchParams.set('search', query);
            } else {
                url.searchParams.delete('search');
            }
            url.searchParams.delete('ajax_search');
            window.history.replaceState({}, '', url.toString());
        }

        function updateSearchInfo(total, query) {
            if (query) {
                searchResultsInfo.innerHTML = `
                    <i class="fas fa-filter"></i>
                    Showing <span class="highlight">${total}</span> 
                    result(s) for "<span class="highlight">${query}</span>"
                    <a href="departments.php" class="btn btn-secondary btn-xs" style="color: white;">
                        <i class="fas fa-times"></i> Clear
                    </a>
                `;
                if (resultCount) resultCount.textContent = total;
            } else {
                const totalDepts = <?php echo $total; ?>;
                searchResultsInfo.innerHTML = `
                    <i class="fas fa-database"></i>
                    Showing all <span class="highlight">${totalDepts}</span> departments
                `;
            }
        }

        // Search with debounce
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchLoading.classList.add('active');
            
            searchTimeout = setTimeout(() => {
                performSearch();
            }, 400);
        });

        searchInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(searchTimeout);
                performSearch();
            }
        });

        // ============================================
        // SCROLL TO FORM
        // ============================================
        function scrollToForm() {
            const form = document.getElementById('departmentForm');
            if (form) {
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
                form.classList.remove('highlight-edit');
                setTimeout(() => {
                    form.classList.add('highlight-edit');
                }, 100);
                const firstInput = form.querySelector('input:not([type="hidden"])');
                if (firstInput) {
                    setTimeout(() => firstInput.focus(), 500);
                }
            }
        }

        // ============================================
        // LOGOUT
        // ============================================
        document.getElementById('logoutBtn').addEventListener('click', async function(e) {
            e.preventDefault();
            
            const confirmed = await showDialog(
                'Confirm Logout',
                'Are you sure you want to logout? You will be redirected to the login page.',
                'warning',
                'Logout',
                'Cancel'
            );
            
            if (confirmed) {
                window.location.href = '../logout.php';
            }
        });

        // ============================================
        // RESET FORM
        // ============================================
        document.getElementById('resetBtn').addEventListener('click', async function(e) {
            e.preventDefault();
            
            const confirmed = await showDialog(
                'Reset Form',
                'Are you sure you want to reset the form? All entered data will be cleared.',
                'warning',
                'Reset',
                'Cancel'
            );
            
            if (confirmed) {
                const form = document.getElementById('deptForm');
                form.reset();
                document.querySelectorAll('.field-error').forEach(el => el.classList.remove('visible'));
                document.querySelectorAll('input, textarea').forEach(el => el.classList.remove('error'));
                
                <?php if ($edit_data): ?>
                const query = '<?php echo !empty($search_query) ? '?search=' . urlencode($search_query) : ''; ?>';
                window.location.href = 'departments.php' + query;
                <?php endif; ?>
                
                showToast('Form Reset', 'The form has been cleared.', 'success');
            }
        });

        // ============================================
        // FORM VALIDATION
        // ============================================
        const form = document.getElementById('deptForm');
        const codeInput = document.getElementById('code');
        const nameInput = document.getElementById('name');

        function validateCode() {
            const value = codeInput.value.trim().toUpperCase();
            codeInput.value = value;
            
            if (value === '') {
                showFieldError('code', 'Department code is required');
                return false;
            } else if (value.length > 20) {
                showFieldError('code', 'Code must be 20 characters or less');
                return false;
            } else if (!/^[A-Z0-9_\-]+$/.test(value)) {
                showFieldError('code', 'Code can only contain letters, numbers, underscore and hyphen');
                return false;
            } else {
                clearFieldError('code');
                return true;
            }
        }

        function validateName() {
            const value = nameInput.value.trim();
            
            if (value === '') {
                showFieldError('name', 'Department name is required');
                return false;
            } else if (value.length > 100) {
                showFieldError('name', 'Name must be 100 characters or less');
                return false;
            } else {
                clearFieldError('name');
                return true;
            }
        }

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

        codeInput.addEventListener('blur', validateCode);
        codeInput.addEventListener('input', function() {
            this.value = this.value.toUpperCase();
            if (this.value.trim() !== '') {
                clearFieldError('code');
            }
        });

        nameInput.addEventListener('blur', validateName);
        nameInput.addEventListener('input', function() {
            if (this.value.trim() !== '') {
                clearFieldError('name');
            }
        });

        form.addEventListener('submit', function(e) {
            const isCodeValid = validateCode();
            const isNameValid = validateName();
            
            if (!isCodeValid || !isNameValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
                
                const firstError = document.querySelector('.field-error.visible');
                if (firstError) {
                    firstError.closest('.form-group').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }
        });

        // ============================================
        // SHOW SUCCESS/ERROR TOASTS FROM PHP
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
            
            <?php if ($edit_data): ?>
            setTimeout(() => {
                const query = '<?php echo !empty($search_query) ? '?search=' . urlencode($search_query) : ''; ?>';
                window.location.href = 'departments.php' + query;
            }, 2000);
            <?php endif; ?>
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
            
            const firstError = document.querySelector('.field-error.visible');
            if (firstError) {
                setTimeout(() => {
                    firstError.closest('.form-group').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 300);
            }
        });
        <?php endif; ?>

        // ============================================
        // SCROLL TO FORM ON EDIT
        // ============================================
        <?php if ($edit_data): ?>
        window.addEventListener('DOMContentLoaded', function() {
            setTimeout(() => {
                const form = document.getElementById('departmentForm');
                if (form) {
                    form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    form.classList.add('highlight-edit');
                    const firstInput = form.querySelector('input:not([type="hidden"])');
                    if (firstInput) {
                        setTimeout(() => firstInput.focus(), 500);
                    }
                }
            }, 300);
        });
        <?php endif; ?>
    </script>
</body>
</html>