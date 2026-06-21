<?php
// patient/lab-results.php - View Lab Results with full functionality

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

// Get patient ID from database
$patient_id_db = null;
try {
    if ($source_table === 'patients') {
        $stmt = $pdo->prepare("SELECT id FROM patients WHERE id = ?");
        $stmt->execute([$patient_user_id]);
        $patient = $stmt->fetch();
        if ($patient) {
            $patient_id_db = $patient['id'];
        }
    } else {
        $stmt = $pdo->prepare("SELECT id FROM patients WHERE patient_id = ? OR email = ?");
        $stmt->execute([$patient_id, $patient_email]);
        $patient = $stmt->fetch();
        if ($patient) {
            $patient_id_db = $patient['id'];
        }
    }
} catch (PDOException $e) {
    error_log("Error fetching patient: " . $e->getMessage());
}

// Initialize variables
$lab_results = [];
$search_query = '';
$filter_status = '';
$filter_category = '';
$filter_date_from = '';
$filter_date_to = '';
$current_page = 1;
$per_page = 15;
$total_pages = 1;
$total_records = 0;
$view_result = null;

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
if (isset($_GET['date_from'])) {
    $filter_date_from = trim($_GET['date_from']);
}
if (isset($_GET['date_to'])) {
    $filter_date_to = trim($_GET['date_to']);
}
if (isset($_GET['page']) && is_numeric($_GET['page'])) {
    $current_page = intval($_GET['page']);
}

// View specific lab result
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $result_id = intval($_GET['view']);
    try {
        $stmt = $pdo->prepare("
            SELECT lr.*, 
                   u.full_name as doctor_name,
                   pat.full_name as patient_name, pat.patient_id
            FROM lab_results lr
            LEFT JOIN users u ON lr.doctor_id = u.id
            JOIN patients pat ON lr.patient_id = pat.id
            WHERE lr.id = ? AND lr.patient_id = ?
        ");
        $stmt->execute([$result_id, $patient_id_db]);
        $view_result = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching lab result: " . $e->getMessage());
    }
}

// Test categories for filter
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

// Build query for lab results
$query = "
    SELECT lr.*, 
           u.full_name as doctor_name
    FROM lab_results lr
    LEFT JOIN users u ON lr.doctor_id = u.id
    WHERE lr.patient_id = ?
";
$count_query = "
    SELECT COUNT(*) as total
    FROM lab_results
    WHERE patient_id = ?
";
$params = [$patient_id_db];
$count_params = [$patient_id_db];

// Apply filters
if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (lr.test_name LIKE ? OR lr.category LIKE ?)";
    $count_query .= " AND (test_name LIKE ? OR category LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
    $count_params[] = $search_like;
    $count_params[] = $search_like;
}

if (!empty($filter_status)) {
    $query .= " AND lr.status = ?";
    $count_query .= " AND status = ?";
    $params[] = $filter_status;
    $count_params[] = $filter_status;
}

if (!empty($filter_category)) {
    $query .= " AND lr.category = ?";
    $count_query .= " AND category = ?";
    $params[] = $filter_category;
    $count_params[] = $filter_category;
}

if (!empty($filter_date_from)) {
    $query .= " AND DATE(lr.test_date) >= ?";
    $count_query .= " AND DATE(test_date) >= ?";
    $params[] = $filter_date_from;
    $count_params[] = $filter_date_from;
}

if (!empty($filter_date_to)) {
    $query .= " AND DATE(lr.test_date) <= ?";
    $count_query .= " AND DATE(test_date) <= ?";
    $params[] = $filter_date_to;
    $count_params[] = $filter_date_to;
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
    $query .= " ORDER BY lr.test_date DESC, lr.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $per_page;
    $params[] = $offset;
    
    // Get lab results
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $lab_results = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching lab results: " . $e->getMessage());
    $lab_results = [];
}

// Get statistics
$stats = [
    'total' => 0,
    'pending' => 0,
    'completed' => 0,
    'abnormal' => 0,
    'in_progress' => 0,
    'this_month' => 0
];

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_results WHERE patient_id = ?");
    $stmt->execute([$patient_id_db]);
    $stats['total'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_results WHERE patient_id = ? AND status = 'Pending'");
    $stmt->execute([$patient_id_db]);
    $stats['pending'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_results WHERE patient_id = ? AND status = 'Completed'");
    $stmt->execute([$patient_id_db]);
    $stats['completed'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_results WHERE patient_id = ? AND status = 'Abnormal'");
    $stmt->execute([$patient_id_db]);
    $stats['abnormal'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_results WHERE patient_id = ? AND status = 'In Progress'");
    $stmt->execute([$patient_id_db]);
    $stats['in_progress'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total 
        FROM lab_results 
        WHERE patient_id = ? AND MONTH(test_date) = MONTH(CURDATE()) AND YEAR(test_date) = YEAR(CURDATE())
    ");
    $stmt->execute([$patient_id_db]);
    $stats['this_month'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}

// Status colors
$status_colors = [
    'Pending' => '#dc3545',
    'In Progress' => '#f0ad4e',
    'Completed' => '#2f9e64',
    'Abnormal' => '#dc3545'
];

$status_bg_colors = [
    'Pending' => '#f8d7da',
    'In Progress' => '#fff3cd',
    'Completed' => '#d4edda',
    'Abnormal' => '#f8d7da'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab Results - Patient Portal</title>
    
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

        .filter-group select,
        .filter-group input {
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

        .filter-group select:focus,
        .filter-group input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }

        .filter-group input[type="date"] {
            min-width: 140px;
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

        .result-detail {
            margin-bottom: 14px;
        }

        .result-detail .label {
            font-size: 12px;
            color: var(--ink-soft);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .result-detail .value {
            font-size: 15px;
            color: var(--ink);
            margin-top: 2px;
        }

        .result-detail .value strong {
            color: var(--navy-900);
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

        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .card { padding: 16px 18px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .filters-section { flex-direction: column; align-items: stretch; }
            .filter-group { flex-wrap: wrap; }
            .search-wrapper { min-width: 100%; }
            .dialog-buttons { flex-direction: column; }
            .modal-box { padding: 20px; margin: 10px; }
            .sidebar-nav { flex-direction: column; }
            .sidebar-nav a { padding: 10px 14px; }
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

    <!-- View Lab Result Modal -->
    <div class="modal-overlay" id="viewModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-flask"></i> Lab Result Details</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <?php if ($view_result): ?>
            <div style="margin-bottom: 20px; background: var(--surface); padding: 16px; border-radius: var(--radius-sm);">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="result-detail">
                        <div class="label">Test ID</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_result['test_id']); ?></strong></div>
                    </div>
                    <div class="result-detail">
                        <div class="label">Status</div>
                        <div class="value">
                            <span class="status-badge <?php echo strtolower($view_result['status']); ?>">
                                <?php echo htmlspecialchars($view_result['status']); ?>
                            </span>
                        </div>
                    </div>
                    <div class="result-detail">
                        <div class="label">Test Name</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_result['test_name']); ?></strong></div>
                    </div>
                    <div class="result-detail">
                        <div class="label">Category</div>
                        <div class="value"><?php echo htmlspecialchars($view_result['category'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="result-detail">
                        <div class="label">Test Date</div>
                        <div class="value"><?php echo formatDate($view_result['test_date']); ?></div>
                    </div>
                    <?php if ($view_result['doctor_name']): ?>
                    <div class="result-detail">
                        <div class="label">Doctor</div>
                        <div class="value"><?php echo htmlspecialchars($view_result['doctor_name']); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($view_result['result']): ?>
                    <div class="result-detail" style="grid-column: 1 / -1;">
                        <div class="label">Result</div>
                        <div class="value" style="background: var(--card); padding: 8px 12px; border-radius: var(--radius-sm); border-left: 4px solid <?php echo $view_result['status'] === 'Abnormal' ? 'var(--error)' : 'var(--good)'; ?>;">
                            <?php echo nl2br(htmlspecialchars($view_result['result'])); ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($view_result['normal_range']): ?>
                    <div class="result-detail" style="grid-column: 1 / -1;">
                        <div class="label">Normal Range</div>
                        <div class="value"><?php echo htmlspecialchars($view_result['normal_range']); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($view_result['notes']): ?>
                    <div class="result-detail" style="grid-column: 1 / -1;">
                        <div class="label">Notes</div>
                        <div class="value"><?php echo htmlspecialchars($view_result['notes']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div style="margin-top: 20px; text-align: right; border-top: 1px solid var(--line-soft); padding-top: 16px;">
                <button class="btn btn-secondary" onclick="closeModal()">
                    <i class="fas fa-times"></i> Close
                </button>
                <button class="btn btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-flask"></i>
                <p>Lab result not found.</p>
            </div>
            <?php endif; ?>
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

        <!-- Page Title -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-flask"></i>
                    <div>
                        <h2>Lab Results</h2>
                        <p class="subtitle">View all your laboratory test results</p>
                    </div>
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
                <div class="number"><?php echo $stats['total']; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Pending</h3>
                    <i class="fas fa-clock" style="color: var(--error);"></i>
                </div>
                <div class="number" style="color: var(--error);"><?php echo $stats['pending']; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #856404;">
                <div class="stat-header">
                    <h3><i class="fas fa-play"></i> In Progress</h3>
                    <i class="fas fa-play" style="color: #856404;"></i>
                </div>
                <div class="number" style="color: #856404;"><?php echo $stats['in_progress']; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-check-circle"></i> Completed</h3>
                    <i class="fas fa-check-circle" style="color: var(--good);"></i>
                </div>
                <div class="number" style="color: var(--good);"><?php echo $stats['completed']; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #dc3545;">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Abnormal</h3>
                    <i class="fas fa-exclamation-triangle" style="color: #dc3545;"></i>
                </div>
                <div class="number" style="color: #dc3545;"><?php echo $stats['abnormal']; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> This Month</h3>
                    <i class="fas fa-calendar-alt" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo $stats['this_month']; ?></div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-filter"></i>
                    <div>
                        <h2>Filter Lab Results</h2>
                        <p class="subtitle">Search and filter your test results</p>
                    </div>
                </div>
                <a href="lab-results.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>

            <form method="GET" action="lab-results.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by test name or category..." 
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
                        <label for="date_from"><i class="fas fa-calendar-alt"></i> From</label>
                        <input type="date" name="date_from" id="date_from" 
                               value="<?php echo htmlspecialchars($filter_date_from); ?>">
                    </div>

                    <div class="filter-group">
                        <label for="date_to"><i class="fas fa-calendar-alt"></i> To</label>
                        <input type="date" name="date_to" id="date_to" 
                               value="<?php echo htmlspecialchars($filter_date_to); ?>">
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Lab Results Table -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Test Results</h2>
                        <p class="subtitle">Showing <?php echo count($lab_results); ?> of <?php echo number_format($total_records); ?> records</p>
                    </div>
                </div>
            </div>

            <div class="table-wrapper">
                <?php if (count($lab_results) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Test ID</th>
                            <th>Test Name</th>
                            <th>Category</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lab_results as $result): ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($result['test_id']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($result['test_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($result['category'] ?? '-'); ?></td>
                            <td><?php echo formatDate($result['test_date']); ?></td>
                            <td>
                                <span class="status-badge <?php echo strtolower($result['status']); ?>">
                                    <?php echo htmlspecialchars($result['status']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="lab-results.php?view=<?php echo $result['id']; ?>" 
                                       class="btn btn-primary btn-xs" title="View Details" onclick="openModal(event, <?php echo $result['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-flask"></i>
                    <p>No lab results found matching your criteria.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="lab-results.php" style="color: var(--accent);">Clear filters</a> to see all results.
                    </p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                <a href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>&category=<?php echo urlencode($filter_category); ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>" 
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
                <a href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>&category=<?php echo urlencode($filter_category); ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>" 
                   class="page-btn">
                    Next <i class="fas fa-chevron-right"></i>
                </a>
                <?php else: ?>
                <span class="page-btn disabled">Next <i class="fas fa-chevron-right"></i></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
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
        // MODAL FUNCTIONS
        // ============================================
        function openModal(e, resultId) {
            e.preventDefault();
            const modal = document.getElementById('viewModal');
            modal.classList.add('active');
        }

        function closeModal() {
            const modal = document.getElementById('viewModal');
            modal.classList.remove('active');
        }

        // Close modal on overlay click
        document.getElementById('viewModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Close modal on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });

        // ============================================
        // AUTO-SUBMIT FILTERS
        // ============================================
        document.getElementById('status').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        document.getElementById('category').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        document.getElementById('date_from').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        document.getElementById('date_to').addEventListener('change', function() {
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
        // OPEN MODAL IF VIEW PARAMETER IS SET
        // ============================================
        <?php if (isset($_GET['view']) && $view_result): ?>
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('viewModal').classList.add('active');
        });
        <?php endif; ?>
    </script>
</body>
</html>