<?php
// nurse/manage-tasks.php - Complete Task Management

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'nurse') {
    header("Location: ../dashboard.php");
    exit;
}

$nurse_name = $_SESSION['full_name'] ?? 'Nurse';
$nurse_id = $_SESSION['user_identifier'] ?? 'RN-0000';
$nurse_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$tasks = [];
$filtered_tasks = [];
$errors = [];
$success = false;
$success_message = '';
$search_query = '';
$filter_status = '';
$filter_priority = '';
$edit_task = null;

// Get patients for dropdown
$patients = [];
try {
    $stmt = $pdo->query("SELECT id, patient_id, full_name FROM patients ORDER BY full_name ASC");
    $patients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
}

// Handle task actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ===== ADD NEW TASK =====
    if ($action === 'add') {
        $task_title = trim($_POST['task_title'] ?? '');
        $task_description = trim($_POST['task_description'] ?? '');
        $patient_id = trim($_POST['patient_id'] ?? '');
        $priority = trim($_POST['priority'] ?? 'Medium');
        $due_date = trim($_POST['due_date'] ?? '');
        
        // Validate
        if (empty($task_title)) {
            $errors['task_title'] = 'Task title is required';
        }
        
        if (empty($errors)) {
            try {
                // Generate task ID
                $stmt = $pdo->query("SELECT task_id FROM nurse_tasks ORDER BY task_id DESC LIMIT 1");
                $last = $stmt->fetch();
                $num = $last ? intval(substr($last['task_id'], 4)) + 1 : 1;
                $task_id = 'TSK-' . str_pad($num, 4, '0', STR_PAD_LEFT);
                
                $stmt = $pdo->prepare("
                    INSERT INTO nurse_tasks (task_id, nurse_id, patient_id, task_title, task_description, priority, due_date, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')
                ");
                $stmt->execute([
                    $task_id,
                    $nurse_user_id,
                    $patient_id ?: null,
                    $task_title,
                    $task_description,
                    $priority,
                    $due_date ?: null
                ]);
                $success = true;
                $success_message = "Task created successfully!";
            } catch (PDOException $e) {
                error_log("Error adding task: " . $e->getMessage());
                $errors['general'] = 'Failed to create task. Please try again.';
            }
        }
    }
    
    // ===== UPDATE TASK =====
    if ($action === 'update') {
        $task_id = intval($_POST['task_id'] ?? 0);
        $task_title = trim($_POST['task_title'] ?? '');
        $task_description = trim($_POST['task_description'] ?? '');
        $patient_id = trim($_POST['patient_id'] ?? '');
        $priority = trim($_POST['priority'] ?? 'Medium');
        $due_date = trim($_POST['due_date'] ?? '');
        $status = trim($_POST['status'] ?? 'Pending');
        
        // Validate
        if (empty($task_title)) {
            $errors['task_title'] = 'Task title is required';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE nurse_tasks 
                    SET task_title = ?, task_description = ?, patient_id = ?, priority = ?, due_date = ?, status = ?
                    WHERE id = ? AND nurse_id = ?
                ");
                $stmt->execute([
                    $task_title,
                    $task_description,
                    $patient_id ?: null,
                    $priority,
                    $due_date ?: null,
                    $status,
                    $task_id,
                    $nurse_user_id
                ]);
                $success = true;
                $success_message = "Task updated successfully!";
                $edit_task = null;
            } catch (PDOException $e) {
                error_log("Error updating task: " . $e->getMessage());
                $errors['general'] = 'Failed to update task. Please try again.';
            }
        }
    }
}

// GET - Edit task
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM nurse_tasks WHERE id = ? AND nurse_id = ?");
        $stmt->execute([$_GET['edit'], $nurse_user_id]);
        $edit_task = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching task: " . $e->getMessage());
    }
}

// GET - Update status
if (isset($_GET['update_status']) && is_numeric($_GET['update_status'])) {
    $task_id = intval($_GET['update_status']);
    $status = $_GET['status'] ?? 'Completed';
    
    $valid_status = ['Pending', 'In Progress', 'Completed'];
    if (in_array($status, $valid_status)) {
        try {
            $stmt = $pdo->prepare("UPDATE nurse_tasks SET status = ? WHERE id = ? AND nurse_id = ?");
            $stmt->execute([$status, $task_id, $nurse_user_id]);
            $success = true;
            $success_message = "Task status updated to '$status'!";
        } catch (PDOException $e) {
            error_log("Error updating task status: " . $e->getMessage());
        }
    }
}

// GET - Delete task
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $task_id = intval($_GET['delete']);
    try {
        // Check if task exists and belongs to this nurse
        $stmt = $pdo->prepare("SELECT id FROM nurse_tasks WHERE id = ? AND nurse_id = ?");
        $stmt->execute([$task_id, $nurse_user_id]);
        if ($stmt->fetch()) {
            $stmt = $pdo->prepare("DELETE FROM nurse_tasks WHERE id = ? AND nurse_id = ?");
            $stmt->execute([$task_id, $nurse_user_id]);
            $success = true;
            $success_message = "Task deleted successfully!";
        }
    } catch (PDOException $e) {
        error_log("Error deleting task: " . $e->getMessage());
        $errors['general'] = 'Failed to delete task.';
    }
}

// Get filters
if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
}
if (isset($_GET['filter_status'])) {
    $filter_status = trim($_GET['filter_status']);
}
if (isset($_GET['filter_priority'])) {
    $filter_priority = trim($_GET['filter_priority']);
}

// Build query for tasks list
$query = "SELECT t.*, p.full_name as patient_name, p.patient_id 
          FROM nurse_tasks t
          LEFT JOIN patients p ON t.patient_id = p.id
          WHERE t.nurse_id = ?";
$params = [$nurse_user_id];

if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (t.task_title LIKE ? OR t.task_description LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
}

if (!empty($filter_status)) {
    $query .= " AND t.status = ?";
    $params[] = $filter_status;
}

if (!empty($filter_priority)) {
    $query .= " AND t.priority = ?";
    $params[] = $filter_priority;
}

$query .= " ORDER BY 
            FIELD(t.priority, 'High', 'Medium', 'Low'),
            FIELD(t.status, 'Pending', 'In Progress', 'Completed'),
            t.due_date ASC";

try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $tasks = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching tasks: " . $e->getMessage());
}

// Get statistics
$stats = ['pending' => 0, 'in_progress' => 0, 'completed' => 0];
foreach ($tasks as $task) {
    if ($task['status'] === 'Pending') $stats['pending']++;
    elseif ($task['status'] === 'In Progress') $stats['in_progress']++;
    elseif ($task['status'] === 'Completed') $stats['completed']++;
}

// Priority labels and colors
$priority_colors = [
    'High' => '#dc3545',
    'Medium' => '#f0ad4e',
    'Low' => '#2f9e64'
];

$status_options = ['Pending', 'In Progress', 'Completed'];
$priority_options = ['High', 'Medium', 'Low'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Tasks - Nurse</title>
    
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
            max-width: 1400px;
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: var(--card);
            padding: 14px 18px;
            border-radius: var(--radius-md);
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            border-left: 4px solid var(--accent);
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
        }

        .stat-card .stat-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 2px;
        }

        .stat-card .stat-header i {
            font-size: 18px;
            color: var(--accent);
            opacity: 0.6;
        }

        .stat-card h3 {
            color: var(--ink-soft);
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-card .number {
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .filters-section {
            display: flex;
            gap: 12px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .filter-group label {
            font-size: 12px;
            font-weight: 600;
            color: var(--ink-soft);
            white-space: nowrap;
        }

        .filter-group select {
            padding: 8px 12px;
            font-size: 13px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            background: var(--card);
            color: var(--ink);
            min-width: 120px;
        }

        .filter-group select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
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
            padding: 8px 12px 8px 36px;
            font-size: 13px;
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

        .table-wrapper { overflow-x: auto; }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        table th {
            text-align: left;
            padding: 10px 14px;
            background: var(--surface);
            color: var(--ink-soft);
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid var(--line);
        }

        table td {
            padding: 10px 14px;
            border-bottom: 1px solid var(--line-soft);
            color: var(--ink);
            vertical-align: middle;
        }

        table tr:hover td { background: var(--surface); }

        .code-badge {
            font-family: var(--font-mono);
            background: var(--surface);
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 12px;
        }

        .status-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .status-badge.pending { background: #f8d7da; color: var(--error); }
        .status-badge.in-progress { background: #fff3cd; color: #856404; }
        .status-badge.completed { background: #d4edda; color: var(--good); }

        .priority-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            color: white;
        }

        .priority-badge.high { background: #dc3545; }
        .priority-badge.medium { background: #f0ad4e; }
        .priority-badge.low { background: #2f9e64; }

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

        .highlight-edit {
            animation: highlightPulse 2s ease;
        }

        @keyframes highlightPulse {
            0% { border-left-color: var(--accent); border-left-width: 4px; }
            50% { border-left-color: var(--accent); border-left-width: 8px; }
            100% { border-left-color: var(--accent); border-left-width: 4px; }
        }

        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .card { padding: 16px 18px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .filters-section { flex-direction: column; align-items: stretch; }
            .filter-group { flex-wrap: wrap; }
            .search-wrapper { min-width: 100%; }
            .form-grid { grid-template-columns: 1fr; }
            .dialog-buttons { flex-direction: column; }
        }

        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
            .stats-grid { grid-template-columns: 1fr; }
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
                <h1>Carepoint <span>Nurse</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-nurse"></i>
                    <?php echo htmlspecialchars($nurse_name); ?> · <?php echo htmlspecialchars($nurse_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- Task Management -->
        <div class="card <?php echo $edit_task ? 'highlight-edit' : ''; ?>" id="taskForm">
            <div class="card-header">
                <div class="left">
                    <i class="fas <?php echo $edit_task ? 'fa-edit' : 'fa-tasks'; ?>"></i>
                    <div>
                        <h2><?php echo $edit_task ? 'Edit Task' : 'Create New Task'; ?></h2>
                        <p class="subtitle"><?php echo $edit_task ? 'Update task details' : 'Add a new task to your list'; ?></p>
                    </div>
                </div>
                <?php if ($edit_task): ?>
                <a href="manage-tasks.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancel Edit
                </a>
                <?php endif; ?>
            </div>

            <form method="POST" id="taskFormSubmit" novalidate>
                <input type="hidden" name="action" value="<?php echo $edit_task ? 'update' : 'add'; ?>">
                <?php if ($edit_task): ?>
                <input type="hidden" name="task_id" value="<?php echo $edit_task['id']; ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <!-- Task Title -->
                    <div class="form-group full-width">
                        <label for="task_title">Task Title <span class="required">*</span></label>
                        <input type="text" id="task_title" name="task_title" 
                               placeholder="Enter task title" 
                               value="<?php echo htmlspecialchars($edit_task['task_title'] ?? ''); ?>"
                               required>
                        <div class="field-error" id="task_title_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Patient -->
                    <div class="form-group">
                        <label for="patient_id">Patient</label>
                        <select id="patient_id" name="patient_id">
                            <option value="">No Patient (General Task)</option>
                            <?php foreach ($patients as $patient): ?>
                            <option value="<?php echo $patient['id']; ?>" 
                                    <?php echo ($edit_task && $edit_task['patient_id'] == $patient['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($patient['patient_id'] . ' - ' . $patient['full_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Priority -->
                    <div class="form-group">
                        <label for="priority">Priority <span class="required">*</span></label>
                        <select id="priority" name="priority" required>
                            <option value="High" <?php echo ($edit_task && $edit_task['priority'] === 'High') ? 'selected' : ''; ?>>High</option>
                            <option value="Medium" <?php echo ($edit_task && $edit_task['priority'] === 'Medium') ? 'selected' : ''; ?>>Medium</option>
                            <option value="Low" <?php echo ($edit_task && $edit_task['priority'] === 'Low') ? 'selected' : ''; ?>>Low</option>
                        </select>
                    </div>

                    <!-- Due Date -->
                    <div class="form-group">
                        <label for="due_date">Due Date</label>
                        <input type="date" id="due_date" name="due_date" 
                               value="<?php echo htmlspecialchars($edit_task['due_date'] ?? ''); ?>">
                    </div>

                    <!-- Status (only for edit) -->
                    <?php if ($edit_task): ?>
                    <div class="form-group">
                        <label for="status">Status <span class="required">*</span></label>
                        <select id="status" name="status" required>
                            <option value="Pending" <?php echo $edit_task['status'] === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="In Progress" <?php echo $edit_task['status'] === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="Completed" <?php echo $edit_task['status'] === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                        </select>
                    </div>
                    <?php endif; ?>

                    <!-- Description -->
                    <div class="form-group full-width">
                        <label for="task_description">Description</label>
                        <textarea id="task_description" name="task_description" rows="3" 
                                  placeholder="Task description"><?php echo htmlspecialchars($edit_task['task_description'] ?? ''); ?></textarea>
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
                            <i class="fas <?php echo $edit_task ? 'fa-save' : 'fa-plus'; ?>"></i>
                            <?php echo $edit_task ? 'Update Task' : 'Create Task'; ?>
                        </button>
                        <button type="reset" class="btn btn-secondary" id="resetBtn">
                            <i class="fas fa-undo"></i> Reset
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-filter"></i>
                    <div>
                        <h2>Filter Tasks</h2>
                        <p class="subtitle">Search and filter your tasks</p>
                    </div>
                </div>
                <a href="manage-tasks.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>

            <form method="GET" action="manage-tasks.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by task title or description..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>

                    <div class="filter-group">
                        <label for="filter_status"><i class="fas fa-circle"></i> Status</label>
                        <select name="filter_status" id="filter_status">
                            <option value="">All Status</option>
                            <option value="Pending" <?php echo $filter_status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="In Progress" <?php echo $filter_status === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="Completed" <?php echo $filter_status === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="filter_priority"><i class="fas fa-flag"></i> Priority</label>
                        <select name="filter_priority" id="filter_priority">
                            <option value="">All Priorities</option>
                            <option value="High" <?php echo $filter_priority === 'High' ? 'selected' : ''; ?>>High</option>
                            <option value="Medium" <?php echo $filter_priority === 'Medium' ? 'selected' : ''; ?>>Medium</option>
                            <option value="Low" <?php echo $filter_priority === 'Low' ? 'selected' : ''; ?>>Low</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Pending</h3>
                    <i class="fas fa-clock" style="color: var(--error);"></i>
                </div>
                <div class="number"><?php echo $stats['pending']; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-header">
                    <h3><i class="fas fa-play"></i> In Progress</h3>
                    <i class="fas fa-play" style="color: var(--warning);"></i>
                </div>
                <div class="number"><?php echo $stats['in_progress']; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-check-circle"></i> Completed</h3>
                    <i class="fas fa-check-circle" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo $stats['completed']; ?></div>
            </div>
        </div>

        <!-- Task List -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Task List</h2>
                        <p class="subtitle">Showing <?php echo count($tasks); ?> tasks</p>
                    </div>
                </div>
            </div>

            <div class="table-wrapper">
                <?php if (count($tasks) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Task</th>
                            <th>Patient</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Due Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tasks as $task): ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($task['task_id']); ?></span></td>
                            <td>
                                <strong><?php echo htmlspecialchars($task['task_title']); ?></strong>
                                <?php if ($task['task_description']): ?>
                                <br><small style="color: var(--ink-faint);"><?php echo htmlspecialchars(substr($task['task_description'], 0, 50)) . (strlen($task['task_description']) > 50 ? '...' : ''); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($task['patient_name'] ?? '-'); ?></td>
                            <td>
                                <span class="priority-badge <?php echo strtolower($task['priority']); ?>">
                                    <?php echo htmlspecialchars($task['priority']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $task['status'])); ?>">
                                    <?php echo htmlspecialchars($task['status']); ?>
                                </span>
                            </td>
                            <td><?php echo $task['due_date'] ? formatDate($task['due_date']) : '-'; ?></td>
                            <td>
                                <div class="actions">
                                    <a href="manage-tasks.php?edit=<?php echo $task['id']; ?>" 
                                       class="btn btn-primary btn-xs" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($task['status'] === 'Pending'): ?>
                                    <a href="manage-tasks.php?update_status=<?php echo $task['id']; ?>&status=In%20Progress" 
                                       class="btn btn-warning btn-xs" title="Start">
                                        <i class="fas fa-play"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($task['status'] === 'In Progress'): ?>
                                    <a href="manage-tasks.php?update_status=<?php echo $task['id']; ?>&status=Completed" 
                                       class="btn btn-success btn-xs" title="Complete">
                                        <i class="fas fa-check"></i>
                                    </a>
                                    <?php endif; ?>
                                    <button onclick="confirmDelete(<?php echo $task['id']; ?>, '<?php echo addslashes($task['task_id']); ?>')" 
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
                <div class="empty-state">
                    <i class="fas fa-tasks"></i>
                    <p>No tasks found matching your criteria.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="manage-tasks.php" style="color: var(--accent);">Clear filters</a> or 
                        <a href="#" onclick="document.getElementById('taskForm').scrollIntoView({behavior:'smooth'}); return false;" 
                           style="color: var(--accent);">create a new task</a>
                    </p>
                </div>
                <?php endif; ?>
            </div>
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
        // DELETE CONFIRMATION
        // ============================================
        function confirmDelete(id, taskId) {
            showDialog(
                'Delete Task',
                `Are you sure you want to delete task "<strong>${taskId}</strong>"?<br><br>This action cannot be undone.`,
                'danger',
                'Delete',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    window.location.href = `manage-tasks.php?delete=${id}`;
                }
            });
        }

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

        document.getElementById('task_title').addEventListener('blur', function() {
            const value = this.value.trim();
            if (value === '') {
                showFieldError('task_title', 'Task title is required');
            } else {
                clearFieldError('task_title');
            }
        });

        document.getElementById('task_title').addEventListener('input', function() {
            if (this.value.trim() !== '') {
                clearFieldError('task_title');
            }
        });

        document.getElementById('taskFormSubmit').addEventListener('submit', function(e) {
            let isValid = true;
            
            const taskTitle = document.getElementById('task_title').value.trim();
            
            if (!taskTitle) {
                showFieldError('task_title', 'Task title is required');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            }
        });

        // ============================================
        // RESET FORM
        // ============================================
        document.getElementById('resetBtn').addEventListener('click', function(e) {
            e.preventDefault();
            
            showDialog(
                'Reset Form',
                'Are you sure you want to reset the form? All entered data will be cleared.',
                'warning',
                'Reset',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    document.getElementById('taskFormSubmit').reset();
                    document.querySelectorAll('.field-error').forEach(el => el.classList.remove('visible'));
                    document.querySelectorAll('input, select, textarea').forEach(el => el.classList.remove('error'));
                    
                    <?php if ($edit_task): ?>
                    window.location.href = 'manage-tasks.php';
                    <?php endif; ?>
                    
                    showToast('Form Reset', 'The form has been cleared.', 'success');
                }
            });
        });

        // ============================================
        // AUTO-SUBMIT FILTERS
        // ============================================
        document.getElementById('filter_status').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        document.getElementById('filter_priority').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        // ============================================
        // SEARCH WITH DEBOUNCE
        // ============================================
        let searchTimeout;
        document.getElementById('searchInput').addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                document.getElementById('filterForm').submit();
            }, 500);
        });

        // ============================================
        // SHOW SUCCESS TOASTS
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
            
            <?php if ($edit_task): ?>
            setTimeout(() => {
                window.location.href = 'manage-tasks.php';
            }, 1500);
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
        });
        <?php endif; ?>

        <?php if ($edit_task): ?>
        window.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('taskForm');
            if (form) {
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                form.classList.add('highlight-edit');
                const firstInput = form.querySelector('input:not([type="hidden"])');
                if (firstInput) {
                    setTimeout(() => firstInput.focus(), 500);
                }
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>