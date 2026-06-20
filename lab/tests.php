<?php
// lab/tests.php - View All Lab Tests for Lab Technician

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'lab') {
    header("Location: ../dashboard.php");
    exit;
}

$lab_name = $_SESSION['full_name'] ?? 'Lab Technician';
$lab_id = $_SESSION['user_identifier'] ?? 'LAB-000';
$lab_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$tests = [];
$errors = [];
$success = false;
$success_message = '';
$search_query = '';
$filter_status = '';
$filter_category = '';
$filter_patient = '';
$current_page = 1;
$per_page = 15;
$total_pages = 1;
$total_records = 0;
$view_test = null;
$edit_test = null;

// Get patients for filter dropdown
$patients = [];
try {
    $stmt = $pdo->query("SELECT id, patient_id, full_name FROM patients ORDER BY full_name ASC");
    $patients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
}

// Test categories
$test_categories = [
    'Hematology' => 'Hematology',
    'Biochemistry' => 'Biochemistry',
    'Microbiology' => 'Microbiology',
    'Immunology' => 'Immunology',
    'Pathology' => 'Pathology',
    'Molecular Biology' => 'Molecular Biology',
    'Toxicology' => 'Toxicology',
    'Endocrinology' => 'Endocrinology',
    'Virology' => 'Virology',
    'Other' => 'Other'
];

// Get filters from GET
if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
}
if (isset($_GET['status'])) {
    $filter_status = trim($_GET['status']);
}
if (isset($_GET['category'])) {
    $filter_category = trim($_GET['category']);
}
if (isset($_GET['patient'])) {
    $filter_patient = trim($_GET['patient']);
}
if (isset($_GET['page']) && is_numeric($_GET['page'])) {
    $current_page = intval($_GET['page']);
}

// View specific test
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $test_id = intval($_GET['view']);
    try {
        $stmt = $pdo->prepare("
            SELECT lt.*, p.full_name as patient_name, p.patient_id, p.phone, p.email,
                   u.full_name as technician_name
            FROM lab_tests lt
            JOIN patients p ON lt.patient_id = p.id
            LEFT JOIN users u ON lt.lab_technician_id = u.id
            WHERE lt.id = ?
        ");
        $stmt->execute([$test_id]);
        $view_test = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching test: " . $e->getMessage());
    }
}

// Edit test - get data
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $test_id = intval($_GET['edit']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM lab_tests WHERE id = ? AND lab_technician_id = ?");
        $stmt->execute([$test_id, $lab_user_id]);
        $edit_test = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching test for edit: " . $e->getMessage());
    }
}

// Handle form submission for updating test
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $result = trim($_POST['result'] ?? '');
        $normal_range = trim($_POST['normal_range'] ?? '');
        $status = trim($_POST['status'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        
        // Validate
        if (empty($result)) {
            $errors['result'] = 'Result is required';
        }
        
        if (empty($status)) {
            $errors['status'] = 'Status is required';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE lab_tests 
                    SET result = ?, normal_range = ?, status = ?, notes = ?, updated_at = NOW()
                    WHERE id = ? AND lab_technician_id = ?
                ");
                $stmt->execute([$result, $normal_range, $status, $notes, $id, $lab_user_id]);
                $success = true;
                $success_message = "Test results updated successfully!";
                $edit_test = null;
            } catch (PDOException $e) {
                error_log("Error updating test: " . $e->getMessage());
                $errors['general'] = 'Failed to update test. Please try again.';
            }
        }
    }
    
    if ($action === 'update_status') {
        $id = intval($_POST['id'] ?? 0);
        $status = trim($_POST['status'] ?? '');
        
        if (empty($status)) {
            $errors['general'] = 'Status is required';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE lab_tests 
                    SET status = ?, updated_at = NOW()
                    WHERE id = ? AND lab_technician_id = ?
                ");
                $stmt->execute([$status, $id, $lab_user_id]);
                $success = true;
                $success_message = "Test status updated successfully!";
            } catch (PDOException $e) {
                error_log("Error updating status: " . $e->getMessage());
                $errors['general'] = 'Failed to update status. Please try again.';
            }
        }
    }
}

// Build query for tests list
$query = "
    SELECT lt.*, p.full_name as patient_name, p.patient_id,
           u.full_name as technician_name
    FROM lab_tests lt
    JOIN patients p ON lt.patient_id = p.id
    LEFT JOIN users u ON lt.lab_technician_id = u.id
    WHERE lt.lab_technician_id = ?
";
$count_query = "
    SELECT COUNT(*) as total
    FROM lab_tests lt
    WHERE lt.lab_technician_id = ?
";
$params = [$lab_user_id];
$count_params = [$lab_user_id];

// Apply filters
if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (lt.test_id LIKE ? OR p.full_name LIKE ? OR lt.test_name LIKE ?)";
    $count_query .= " AND (lt.test_id LIKE ? OR p.full_name LIKE ? OR lt.test_name LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
    $count_params[] = $search_like;
    $count_params[] = $search_like;
    $count_params[] = $search_like;
}

if (!empty($filter_status)) {
    $query .= " AND lt.status = ?";
    $count_query .= " AND lt.status = ?";
    $params[] = $filter_status;
    $count_params[] = $filter_status;
}

if (!empty($filter_category)) {
    $query .= " AND lt.category = ?";
    $count_query .= " AND lt.category = ?";
    $params[] = $filter_category;
    $count_params[] = $filter_category;
}

if (!empty($filter_patient)) {
    $query .= " AND lt.patient_id = ?";
    $count_query .= " AND lt.patient_id = ?";
    $params[] = $filter_patient;
    $count_params[] = $filter_patient;
}

// Get total records
try {
    $stmt = $pdo->prepare($count_query);
    $stmt->execute($count_params);
    $result = $stmt->fetch();
    $total_records = $result['total'] ?? 0;
    $total_pages = ceil($total_records / $per_page);
    
    // Add ordering and pagination
    $offset = ($current_page - 1) * $per_page;
    $query .= " ORDER BY lt.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $per_page;
    $params[] = $offset;
    
    // Get tests
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $tests = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching tests: " . $e->getMessage());
    $tests = [];
}

// Get statistics
$stats = [
    'total' => 0,
    'pending' => 0,
    'in_progress' => 0,
    'completed' => 0,
    'abnormal' => 0
];

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ?");
    $stmt->execute([$lab_user_id]);
    $stats['total'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ? AND status = 'Pending'");
    $stmt->execute([$lab_user_id]);
    $stats['pending'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ? AND status = 'In Progress'");
    $stmt->execute([$lab_user_id]);
    $stats['in_progress'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ? AND status = 'Completed'");
    $stmt->execute([$lab_user_id]);
    $stats['completed'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ? AND status = 'Abnormal'");
    $stmt->execute([$lab_user_id]);
    $stats['abnormal'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching statistics: " . $e->getMessage());
}

// Status colors
$status_colors = [
    'Pending' => '#dc3545',
    'In Progress' => '#f0ad4e',
    'Completed' => '#2f9e64',
    'Abnormal' => '#dc3545'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab Tests - Lab Technician</title>
    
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
        .btn-success { background: var(--good); color: #fff; }
        .btn-success:hover { background: #218838; }
        .btn-danger { background: var(--error); color: #fff; }
        .btn-danger:hover { background: #c82333; }
        .btn-warning { background: var(--warning); color: #fff; }
        .btn-warning:hover { background: #d39e00; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-info:hover { background: #138496; }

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
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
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
            color: white;
        }

        .status-badge.pending { background: #dc3545; }
        .status-badge.in-progress { background: #f0ad4e; color: #856404; }
        .status-badge.completed { background: #2f9e64; }
        .status-badge.abnormal { background: #dc3545; }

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

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .pagination .page-btn {
            padding: 6px 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            background: var(--card);
            color: var(--ink);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }

        .pagination .page-btn:hover {
            border-color: var(--accent);
            background: var(--accent-soft);
        }

        .pagination .page-btn.active {
            border-color: var(--accent-dark);
            background: var(--accent-dark);
            color: #fff;
        }

        .pagination .page-btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .pagination .page-info {
            font-size: 13px;
            color: var(--ink-soft);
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

        .highlight-edit {
            animation: highlightPulse 2s ease;
        }

        @keyframes highlightPulse {
            0% { border-left-color: var(--accent); border-left-width: 4px; }
            50% { border-left-color: var(--accent); border-left-width: 8px; }
            100% { border-left-color: var(--accent); border-left-width: 4px; }
        }

        /* Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            z-index: 10001;
            justify-content: center;
            align-items: center;
            animation: fadeIn 0.3s ease;
            padding: 20px;
        }

        .modal-overlay.active { display: flex !important; }

        .modal-box {
            background: var(--card);
            border-radius: var(--radius-lg);
            padding: 32px;
            max-width: 700px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 24px 80px rgba(0, 0, 0, 0.3);
        }

        .modal-box .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--line-soft);
        }

        .modal-box .modal-header h3 {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 20px;
            color: var(--navy-900);
        }

        .modal-box .modal-header .close-modal {
            background: none;
            border: none;
            font-size: 28px;
            color: var(--ink-faint);
            cursor: pointer;
            transition: color 0.2s;
            padding: 0 8px;
        }

        .modal-box .modal-header .close-modal:hover { color: var(--ink); }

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
            .modal-box { padding: 20px; margin: 10px; }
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

    <!-- View Test Modal -->
    <div class="modal-overlay" id="viewModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-flask"></i> Test Details</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <?php if ($view_test): ?>
            <div style="margin-bottom: 20px; background: var(--surface); padding: 16px; border-radius: var(--radius-sm);">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="test-detail">
                        <div class="label">Test ID</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_test['test_id']); ?></strong></div>
                    </div>
                    <div class="test-detail">
                        <div class="label">Status</div>
                        <div class="value">
                            <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $view_test['status'])); ?>">
                                <?php echo htmlspecialchars($view_test['status']); ?>
                            </span>
                        </div>
                    </div>
                    <div class="test-detail">
                        <div class="label">Patient</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_test['patient_name']); ?></strong></div>
                    </div>
                    <div class="test-detail">
                        <div class="label">Patient ID</div>
                        <div class="value"><span class="code-badge"><?php echo htmlspecialchars($view_test['patient_id']); ?></span></div>
                    </div>
                    <div class="test-detail">
                        <div class="label">Test Name</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_test['test_name']); ?></strong></div>
                    </div>
                    <div class="test-detail">
                        <div class="label">Category</div>
                        <div class="value"><?php echo htmlspecialchars($view_test['category'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="test-detail">
                        <div class="label">Test Date</div>
                        <div class="value"><?php echo formatDate($view_test['test_date']); ?></div>
                    </div>
                    <?php if ($view_test['technician_name']): ?>
                    <div class="test-detail">
                        <div class="label">Technician</div>
                        <div class="value"><?php echo htmlspecialchars($view_test['technician_name']); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($view_test['result']): ?>
                    <div class="test-detail" style="grid-column: 1 / -1;">
                        <div class="label">Result</div>
                        <div class="value"><?php echo htmlspecialchars($view_test['result']); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($view_test['normal_range']): ?>
                    <div class="test-detail" style="grid-column: 1 / -1;">
                        <div class="label">Normal Range</div>
                        <div class="value"><?php echo htmlspecialchars($view_test['normal_range']); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($view_test['notes']): ?>
                    <div class="test-detail" style="grid-column: 1 / -1;">
                        <div class="label">Notes</div>
                        <div class="value"><?php echo htmlspecialchars($view_test['notes']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div style="margin-top: 20px; text-align: right; border-top: 1px solid var(--line-soft); padding-top: 16px; display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap;">
                <button class="btn btn-secondary" onclick="closeModal()">
                    <i class="fas fa-times"></i> Close
                </button>
                <button class="btn btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> Print
                </button>
                <a href="tests.php?edit=<?php echo $view_test['id']; ?>" class="btn btn-primary">
                    <i class="fas fa-edit"></i> Update Results
                </a>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-flask"></i>
                <p>Test not found.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="dashboard-container">
        <!-- Header -->
        <div class="header">
            <div class="header-left">
                <i class="fas fa-hospital brand-icon"></i>
                <h1>Carepoint <span>Lab Technician</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-flask"></i>
                    <?php echo htmlspecialchars($lab_name); ?> · <?php echo htmlspecialchars($lab_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- Page Title -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-flask"></i>
                    <div>
                        <h2>Lab Tests</h2>
                        <p class="subtitle">View and manage all lab tests</p>
                    </div>
                </div>
                <div>
                    <a href="tests.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </a>
                </div>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-flask"></i> Total</h3>
                    <i class="fas fa-flask" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #dc3545;">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Pending</h3>
                    <i class="fas fa-clock" style="color: #dc3545;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['pending']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #f0ad4e;">
                <div class="stat-header">
                    <h3><i class="fas fa-play"></i> In Progress</h3>
                    <i class="fas fa-play" style="color: #f0ad4e;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['in_progress']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #2f9e64;">
                <div class="stat-header">
                    <h3><i class="fas fa-check-circle"></i> Completed</h3>
                    <i class="fas fa-check-circle" style="color: #2f9e64;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['completed']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #dc3545;">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Abnormal</h3>
                    <i class="fas fa-exclamation-triangle" style="color: #dc3545;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['abnormal']); ?></div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-filter"></i>
                    <div>
                        <h2>Filter Tests</h2>
                        <p class="subtitle">Search and filter lab tests</p>
                    </div>
                </div>
                <a href="tests.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>

            <form method="GET" action="tests.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by ID, patient, or test name..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>

                    <div class="filter-group">
                        <label for="status"><i class="fas fa-circle"></i> Status</label>
                        <select name="status" id="status">
                            <option value="">All Status</option>
                            <option value="Pending" <?php echo $filter_status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="In Progress" <?php echo $filter_status === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="Completed" <?php echo $filter_status === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="Abnormal" <?php echo $filter_status === 'Abnormal' ? 'selected' : ''; ?>>Abnormal</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="category"><i class="fas fa-tag"></i> Category</label>
                        <select name="category" id="category">
                            <option value="">All Categories</option>
                            <?php foreach ($test_categories as $key => $value): ?>
                            <option value="<?php echo $key; ?>" <?php echo $filter_category === $key ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($value); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="patient"><i class="fas fa-user"></i> Patient</label>
                        <select name="patient" id="patient">
                            <option value="">All Patients</option>
                            <?php foreach ($patients as $patient): ?>
                            <option value="<?php echo $patient['id']; ?>" <?php echo $filter_patient == $patient['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($patient['patient_id'] . ' - ' . $patient['full_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Tests Table -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Test List</h2>
                        <p class="subtitle">Showing <?php echo count($tests); ?> of <?php echo number_format($total_records); ?> records</p>
                    </div>
                </div>
            </div>

            <div class="table-wrapper">
                <?php if (count($tests) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Patient</th>
                            <th>Test Name</th>
                            <th>Category</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tests as $test): ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($test['test_id']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($test['patient_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($test['test_name']); ?></td>
                            <td><?php echo htmlspecialchars($test['category'] ?? '-'); ?></td>
                            <td><?php echo formatDate($test['test_date']); ?></td>
                            <td>
                                <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $test['status'])); ?>">
                                    <?php echo htmlspecialchars($test['status']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="tests.php?view=<?php echo $test['id']; ?>" 
                                       class="btn btn-primary btn-xs" title="View Details" onclick="openModal(event, <?php echo $test['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="tests.php?edit=<?php echo $test['id']; ?>" 
                                       class="btn btn-warning btn-xs" title="Update Results">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($test['status'] === 'Pending'): ?>
                                    <a href="#" onclick="updateStatus(<?php echo $test['id']; ?>, 'In Progress')" 
                                       class="btn btn-info btn-xs" title="Start Processing">
                                        <i class="fas fa-play"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($test['status'] === 'In Progress'): ?>
                                    <a href="#" onclick="updateStatus(<?php echo $test['id']; ?>, 'Completed')" 
                                       class="btn btn-success btn-xs" title="Mark Completed">
                                        <i class="fas fa-check"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-flask"></i>
                    <p>No lab tests found matching your criteria.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="tests.php" style="color: var(--accent);">Clear filters</a>
                    </p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                <a href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>&category=<?php echo urlencode($filter_category); ?>&patient=<?php echo urlencode($filter_patient); ?>" 
                   class="page-btn">
                    <i class="fas fa-chevron-left"></i> Previous
                </a>
                <?php else: ?>
                <span class="page-btn disabled"><i class="fas fa-chevron-left"></i> Previous</span>
                <?php endif; ?>

                <span class="page-info">
                    Page <?php echo $current_page; ?> of <?php echo $total_pages; ?>
                    (<?php echo number_format($total_records); ?> records)
                </span>

                <?php if ($current_page < $total_pages): ?>
                <a href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>&category=<?php echo urlencode($filter_category); ?>&patient=<?php echo urlencode($filter_patient); ?>" 
                   class="page-btn">
                    Next <i class="fas fa-chevron-right"></i>
                </a>
                <?php else: ?>
                <span class="page-btn disabled">Next <i class="fas fa-chevron-right"></i></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Edit Test Form -->
        <?php if ($edit_test): ?>
        <div class="card highlight-edit" id="editForm">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-edit"></i>
                    <div>
                        <h2>Update Test Results</h2>
                        <p class="subtitle">Enter the test results for <?php echo htmlspecialchars($edit_test['test_id']); ?></p>
                    </div>
                </div>
                <a href="tests.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancel Edit
                </a>
            </div>

            <form method="POST">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?php echo $edit_test['id']; ?>">

                <div class="form-grid">
                    <div class="form-group">
                        <label for="test_id_display">Test ID</label>
                        <input type="text" id="test_id_display" value="<?php echo htmlspecialchars($edit_test['test_id']); ?>" disabled style="background: var(--surface);">
                    </div>

                    <div class="form-group">
                        <label for="patient_display">Patient</label>
                        <?php
                        $stmt = $pdo->prepare("SELECT full_name FROM patients WHERE id = ?");
                        $stmt->execute([$edit_test['patient_id']]);
                        $patient = $stmt->fetch();
                        ?>
                        <input type="text" id="patient_display" value="<?php echo htmlspecialchars($patient['full_name'] ?? 'Unknown'); ?>" disabled style="background: var(--surface);">
                    </div>

                    <div class="form-group">
                        <label for="test_name_display">Test Name</label>
                        <input type="text" id="test_name_display" value="<?php echo htmlspecialchars($edit_test['test_name']); ?>" disabled style="background: var(--surface);">
                    </div>

                    <div class="form-group">
                        <label for="test_date_display">Test Date</label>
                        <input type="text" id="test_date_display" value="<?php echo formatDate($edit_test['test_date']); ?>" disabled style="background: var(--surface);">
                    </div>

                    <div class="form-group full-width">
                        <label for="result">Result <span class="required">*</span></label>
                        <textarea id="result" name="result" rows="3" placeholder="Enter test results"><?php echo htmlspecialchars($edit_test['result'] ?? ''); ?></textarea>
                        <div class="field-error" id="result_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group full-width">
                        <label for="normal_range">Normal Range</label>
                        <input type="text" id="normal_range" name="normal_range" 
                               placeholder="e.g., 10-20 mg/dL" 
                               value="<?php echo htmlspecialchars($edit_test['normal_range'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label for="status">Status <span class="required">*</span></label>
                        <select id="status" name="status">
                            <option value="Pending" <?php echo $edit_test['status'] === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="In Progress" <?php echo $edit_test['status'] === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="Completed" <?php echo $edit_test['status'] === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="Abnormal" <?php echo $edit_test['status'] === 'Abnormal' ? 'selected' : ''; ?>>Abnormal</option>
                        </select>
                        <div class="field-error" id="status_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="notes">Notes</label>
                        <textarea id="notes" name="notes" rows="3" placeholder="Additional notes"><?php echo htmlspecialchars($edit_test['notes'] ?? ''); ?></textarea>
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
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Results
                        </button>
                        <a href="tests.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </div>
            </form>
        </div>
        <?php endif; ?>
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
        // MODAL FUNCTIONS
        // ============================================
        function openModal(e, testId) {
            e.preventDefault();
            const modal = document.getElementById('viewModal');
            modal.classList.add('active');
        }

        function closeModal() {
            const modal = document.getElementById('viewModal');
            modal.classList.remove('active');
        }

        document.getElementById('viewModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });

        // ============================================
        // STATUS UPDATE
        // ============================================
        function updateStatus(id, status) {
            showDialog(
                'Update Status',
                `Are you sure you want to change the status to "${status}"?`,
                'info',
                'Update',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="id" value="${id}">
                        <input type="hidden" name="status" value="${status}">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        }

        // ============================================
        // AUTO-SUBMIT FILTERS
        // ============================================
        document.getElementById('status').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        document.getElementById('category').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        document.getElementById('patient').addEventListener('change', function() {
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

        document.getElementById('result').addEventListener('blur', function() {
            if (!this.value.trim()) {
                showFieldError('result', 'Result is required');
            } else {
                clearFieldError('result');
            }
        });

        document.getElementById('result').addEventListener('input', function() {
            if (this.value.trim()) {
                clearFieldError('result');
            }
        });

        document.getElementById('status').addEventListener('change', function() {
            if (this.value) {
                clearFieldError('status');
            }
        });

        // ============================================
        // OPEN MODAL IF VIEW PARAMETER IS SET
        // ============================================
        <?php if (isset($_GET['view']) && $view_test): ?>
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('viewModal').classList.add('active');
        });
        <?php endif; ?>

        <?php if ($edit_test): ?>
        window.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('editForm');
            if (form) {
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
        <?php endif; ?>

        // ============================================
        // SHOW SUCCESS/ERROR TOASTS FROM PHP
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