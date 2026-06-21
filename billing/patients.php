<?php
// billing/patients.php - Patient Accounts with billing history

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
$billing_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$patients = [];
$filtered_patients = [];
$errors = [];
$success = false;
$success_message = '';
$search_query = '';
$filter_status = '';
$current_page = 1;
$per_page = 15;
$total_pages = 1;
$total_records = 0;
$view_patient = null;
$patient_invoices = [];
$patient_payments = [];

// Get filters from GET
if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
}
if (isset($_GET['status'])) {
    $filter_status = trim($_GET['status']);
}
if (isset($_GET['page']) && is_numeric($_GET['page'])) {
    $current_page = intval($_GET['page']);
}

// View specific patient
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $patient_id = intval($_GET['view']);
    try {
        // Get patient details
        $stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
        $stmt->execute([$patient_id]);
        $view_patient = $stmt->fetch();
        
        if ($view_patient) {
            // Get patient invoices
            $stmt = $pdo->prepare("
                SELECT * FROM invoices 
                WHERE patient_id = ? 
                ORDER BY created_at DESC
            ");
            $stmt->execute([$patient_id]);
            $patient_invoices = $stmt->fetchAll();
            
            // Get patient payments
            $stmt = $pdo->prepare("
                SELECT p.*, i.invoice_id 
                FROM payments p
                JOIN invoices i ON p.invoice_id = i.id
                WHERE p.patient_id = ? 
                ORDER BY p.created_at DESC
            ");
            $stmt->execute([$patient_id]);
            $patient_payments = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Error fetching patient: " . $e->getMessage());
    }
}

// Build query for patients list
$query = "
    SELECT p.*,
           (SELECT COUNT(*) FROM invoices WHERE patient_id = p.id) as invoice_count,
           (SELECT COUNT(*) FROM invoices WHERE patient_id = p.id AND status != 'Paid') as unpaid_count,
           (SELECT SUM(total_amount - paid_amount) FROM invoices WHERE patient_id = p.id AND status != 'Paid') as outstanding_balance,
           (SELECT SUM(paid_amount) FROM invoices WHERE patient_id = p.id) as total_paid,
           (SELECT SUM(total_amount) FROM invoices WHERE patient_id = p.id) as total_billed
    FROM patients p
    WHERE 1=1
";
$count_query = "SELECT COUNT(*) as total FROM patients WHERE 1=1";
$params = [];

// Apply filters
if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (p.patient_id LIKE ? OR p.full_name LIKE ? OR p.email LIKE ? OR p.phone LIKE ?)";
    $count_query .= " AND (patient_id LIKE ? OR full_name LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
}

if (!empty($filter_status)) {
    if ($filter_status === 'has_balance') {
        $query .= " AND (SELECT SUM(total_amount - paid_amount) FROM invoices WHERE patient_id = p.id AND status != 'Paid') > 0";
        $count_query .= " AND (SELECT SUM(total_amount - paid_amount) FROM invoices WHERE patient_id = id AND status != 'Paid') > 0";
    } elseif ($filter_status === 'no_balance') {
        $query .= " AND ((SELECT SUM(total_amount - paid_amount) FROM invoices WHERE patient_id = p.id AND status != 'Paid') IS NULL OR (SELECT SUM(total_amount - paid_amount) FROM invoices WHERE patient_id = p.id AND status != 'Paid') = 0)";
        $count_query .= " AND ((SELECT SUM(total_amount - paid_amount) FROM invoices WHERE patient_id = id AND status != 'Paid') IS NULL OR (SELECT SUM(total_amount - paid_amount) FROM invoices WHERE patient_id = id AND status != 'Paid') = 0)";
    } elseif ($filter_status === 'has_invoices') {
        $query .= " AND (SELECT COUNT(*) FROM invoices WHERE patient_id = p.id) > 0";
        $count_query .= " AND (SELECT COUNT(*) FROM invoices WHERE patient_id = id) > 0";
    } elseif ($filter_status === 'no_invoices') {
        $query .= " AND (SELECT COUNT(*) FROM invoices WHERE patient_id = p.id) = 0";
        $count_query .= " AND (SELECT COUNT(*) FROM invoices WHERE patient_id = id) = 0";
    }
}

// Get total records
try {
    $stmt = $pdo->prepare($count_query);
    $stmt->execute($params);
    $result = $stmt->fetch();
    $total_records = $result['total'] ?? 0;
    $total_pages = ceil($total_records / $per_page);
    
    // Add ordering and pagination
    $offset = ($current_page - 1) * $per_page;
    $query .= " ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $per_page;
    $params[] = $offset;
    
    // Get patients
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $patients = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
    $patients = [];
}

// Get statistics
$stats = [
    'total_patients' => 0,
    'patients_with_balance' => 0,
    'patients_with_invoices' => 0,
    'total_outstanding' => 0,
    'total_paid' => 0,
    'total_billed' => 0,
    'zero_balance' => 0
];

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients");
    $stats['total_patients'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("
        SELECT COUNT(DISTINCT patient_id) as total 
        FROM invoices 
        WHERE status != 'Paid'
    ");
    $stats['patients_with_balance'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(DISTINCT patient_id) as total FROM invoices");
    $stats['patients_with_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT SUM(total_amount - paid_amount) as total FROM invoices WHERE status != 'Paid'");
    $stats['total_outstanding'] = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(paid_amount) as total FROM invoices");
    $stats['total_paid'] = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(total_amount) as total FROM invoices");
    $stats['total_billed'] = $stmt->fetch()['total'] ?? 0;
    
    $stats['zero_balance'] = $stats['total_patients'] - $stats['patients_with_balance'];
    
} catch (PDOException $e) {
    error_log("Error fetching statistics: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Accounts - Billing</title>
    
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
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: var(--card);
            padding: 16px 20px;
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
            margin-bottom: 4px;
        }

        .stat-card .stat-header i {
            font-size: 20px;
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
            font-size: 28px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .stat-card .amount {
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .stat-card .sub-text {
            font-size: 11px;
            color: var(--ink-faint);
            margin-top: 2px;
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
            min-width: 150px;
        }

        .filter-group select:focus,
        .filter-group input:focus {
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
        }

        .status-badge.has-balance { background: #f8d7da; color: #721c24; }
        .status-badge.no-balance { background: #d4edda; color: #155724; }
        .status-badge.no-invoices { background: #e2e3e5; color: #383d41; }

        .amount-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .amount-badge.high { background: #f8d7da; color: #721c24; }
        .amount-badge.medium { background: #fff3cd; color: #856404; }
        .amount-badge.low { background: #d4edda; color: #155724; }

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
            max-width: 900px;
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

        .patient-info {
            background: var(--surface);
            padding: 16px;
            border-radius: var(--radius-sm);
            margin-bottom: 20px;
        }

        .patient-info .row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px 24px;
        }

        .patient-info .detail .label {
            font-size: 11px;
            color: var(--ink-soft);
            text-transform: uppercase;
            font-weight: 600;
            letter-spacing: 0.5px;
        }

        .patient-info .detail .value {
            font-size: 14px;
            font-weight: 600;
            color: var(--ink);
        }

        .sub-table {
            margin-top: 16px;
        }

        .sub-table h4 {
            font-family: var(--font-display);
            font-weight: 700;
            color: var(--navy-900);
            font-size: 16px;
            margin-bottom: 12px;
        }

        .sub-table table {
            font-size: 13px;
        }

        .sub-table table th {
            font-size: 11px;
            padding: 8px 12px;
        }

        .sub-table table td {
            padding: 8px 12px;
        }

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 12px;
            margin-top: 16px;
        }

        .summary-card {
            background: var(--surface);
            padding: 12px;
            border-radius: var(--radius-sm);
            text-align: center;
        }

        .summary-card .number {
            font-family: var(--font-display);
            font-size: 22px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .summary-card .label {
            font-size: 11px;
            color: var(--ink-soft);
            text-transform: uppercase;
            letter-spacing: 0.5px;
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
            .patient-info .row { grid-template-columns: 1fr; }
            .summary-cards { grid-template-columns: 1fr; }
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

    <!-- View Patient Modal -->
    <div class="modal-overlay" id="viewModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-user"></i> Patient Account Details</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <?php if ($view_patient): ?>
            <!-- Patient Info -->
            <div class="patient-info">
                <div class="row">
                    <div class="detail">
                        <div class="label">Patient ID</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['patient_id']); ?></div>
                    </div>
                    <div class="detail">
                        <div class="label">Full Name</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_patient['full_name']); ?></strong></div>
                    </div>
                    <div class="detail">
                        <div class="label">Email</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['email'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="detail">
                        <div class="label">Phone</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['phone'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="detail">
                        <div class="label">Gender</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['gender'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="detail">
                        <div class="label">Date of Birth</div>
                        <div class="value"><?php echo $view_patient['date_of_birth'] ? formatDate($view_patient['date_of_birth']) : 'N/A'; ?></div>
                    </div>
                    <div class="detail" style="grid-column: 1 / -1;">
                        <div class="label">Address</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['address'] ?? 'N/A'); ?></div>
                    </div>
                </div>
            </div>

            <!-- Summary Cards -->
            <?php
            $total_billed = 0;
            $total_paid = 0;
            $total_outstanding = 0;
            foreach ($patient_invoices as $inv) {
                $total_billed += $inv['total_amount'];
                $total_paid += $inv['paid_amount'];
                $total_outstanding += ($inv['total_amount'] - $inv['paid_amount']);
            }
            ?>
            <div class="summary-cards">
                <div class="summary-card">
                    <div class="number"><?php echo count($patient_invoices); ?></div>
                    <div class="label">Invoices</div>
                </div>
                <div class="summary-card">
                    <div class="number">$<?php echo number_format($total_billed, 2); ?></div>
                    <div class="label">Total Billed</div>
                </div>
                <div class="summary-card">
                    <div class="number" style="color: var(--good);">$<?php echo number_format($total_paid, 2); ?></div>
                    <div class="label">Total Paid</div>
                </div>
                <div class="summary-card">
                    <div class="number" style="color: <?php echo $total_outstanding > 0 ? 'var(--error)' : 'var(--good)'; ?>;">
                        $<?php echo number_format($total_outstanding, 2); ?>
                    </div>
                    <div class="label">Outstanding</div>
                </div>
            </div>

            <!-- Invoices -->
            <div class="sub-table">
                <h4><i class="fas fa-file-invoice"></i> Invoices</h4>
                <?php if (count($patient_invoices) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Invoice ID</th>
                            <th>Date</th>
                            <th>Due Date</th>
                            <th>Total</th>
                            <th>Paid</th>
                            <th>Balance</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($patient_invoices as $inv): 
                            $balance = $inv['total_amount'] - $inv['paid_amount'];
                        ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($inv['invoice_id']); ?></span></td>
                            <td><?php echo formatDate($inv['invoice_date']); ?></td>
                            <td><?php echo formatDate($inv['due_date']); ?></td>
                            <td>$<?php echo number_format($inv['total_amount'], 2); ?></td>
                            <td>$<?php echo number_format($inv['paid_amount'], 2); ?></td>
                            <td style="color: <?php echo $balance > 0 ? 'var(--error)' : 'var(--good)'; ?>; font-weight: 700;">
                                $<?php echo number_format($balance, 2); ?>
                            </td>
                            <td>
                                <span class="status-badge <?php echo strtolower($inv['status']); ?>">
                                    <?php echo htmlspecialchars($inv['status']); ?>
                                </span>
                            </td>
                            <td>
                                <a href="invoices.php?view=<?php echo $inv['id']; ?>" class="btn btn-primary btn-xs" target="_blank">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if ($balance > 0): ?>
                                <a href="payments.php?invoice=<?php echo $inv['id']; ?>" class="btn btn-success btn-xs">
                                    <i class="fas fa-hand-holding-usd"></i>
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p style="color: var(--ink-faint); text-align: center; padding: 20px;">No invoices found for this patient.</p>
                <?php endif; ?>
            </div>

            <!-- Payments -->
            <div class="sub-table">
                <h4><i class="fas fa-hand-holding-usd"></i> Payment History</h4>
                <?php if (count($patient_payments) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>Invoice</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($patient_payments as $payment): ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($payment['payment_id']); ?></span></td>
                            <td><?php echo htmlspecialchars($payment['invoice_id']); ?></td>
                            <td><strong>$<?php echo number_format($payment['amount'], 2); ?></strong></td>
                            <td><?php echo htmlspecialchars($payment['payment_method']); ?></td>
                            <td><?php echo formatDateTime($payment['payment_date']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p style="color: var(--ink-faint); text-align: center; padding: 20px;">No payments found for this patient.</p>
                <?php endif; ?>
            </div>

            <div style="margin-top: 20px; text-align: right; border-top: 1px solid var(--line-soft); padding-top: 16px; display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap;">
                <a href="create-invoice.php?patient=<?php echo $view_patient['id']; ?>" class="btn btn-primary">
                    <i class="fas fa-file-invoice"></i> Create Invoice
                </a>
                <button class="btn btn-secondary" onclick="closeModal()">
                    <i class="fas fa-times"></i> Close
                </button>
                <button class="btn btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-user"></i>
                <p>Patient not found.</p>
            </div>
            <?php endif; ?>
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
                <a href="create-invoice.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Create Invoice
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
                    <i class="fas fa-user-circle"></i>
                    <div>
                        <h2>Patient Accounts</h2>
                        <p class="subtitle">View patient billing history and account status</p>
                    </div>
                </div>
                <div>
                    <a href="patients.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </a>
                </div>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-users"></i> Total Patients</h3>
                    <i class="fas fa-users" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_patients']); ?></div>
                <div class="sub-text">Registered patients</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> With Balance</h3>
                    <i class="fas fa-exclamation-triangle" style="color: var(--error);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['patients_with_balance']); ?></div>
                <div class="sub-text">Have outstanding balance</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-check-circle"></i> Zero Balance</h3>
                    <i class="fas fa-check-circle" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['zero_balance']); ?></div>
                <div class="sub-text">No outstanding balance</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-dollar-sign"></i> Outstanding</h3>
                    <i class="fas fa-dollar-sign" style="color: #7c4fa3;"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['total_outstanding'], 2); ?></div>
                <div class="sub-text">Total outstanding balance</div>
            </div>

            <div class="stat-card" style="border-left-color: #c97a2e;">
                <div class="stat-header">
                    <h3><i class="fas fa-file-invoice"></i> With Invoices</h3>
                    <i class="fas fa-file-invoice" style="color: #c97a2e;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['patients_with_invoices']); ?></div>
                <div class="sub-text">Have at least one invoice</div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-filter"></i>
                    <div>
                        <h2>Filter Patients</h2>
                        <p class="subtitle">Search and filter patient accounts</p>
                    </div>
                </div>
                <a href="patients.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>

            <form method="GET" action="patients.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by ID, name, email, or phone..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>

                    <div class="filter-group">
                        <label for="status"><i class="fas fa-circle"></i> Account Status</label>
                        <select name="status" id="status">
                            <option value="">All Patients</option>
                            <option value="has_balance" <?php echo $filter_status === 'has_balance' ? 'selected' : ''; ?>>Has Balance</option>
                            <option value="no_balance" <?php echo $filter_status === 'no_balance' ? 'selected' : ''; ?>>Zero Balance</option>
                            <option value="has_invoices" <?php echo $filter_status === 'has_invoices' ? 'selected' : ''; ?>>Has Invoices</option>
                            <option value="no_invoices" <?php echo $filter_status === 'no_invoices' ? 'selected' : ''; ?>>No Invoices</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Patients Table -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Patient Accounts</h2>
                        <p class="subtitle">Showing <?php echo count($patients); ?> of <?php echo number_format($total_records); ?> records</p>
                    </div>
                </div>
            </div>

            <div class="table-wrapper">
                <?php if (count($patients) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Patient ID</th>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>Invoices</th>
                            <th>Total Billed</th>
                            <th>Total Paid</th>
                            <th>Outstanding</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($patients as $patient): 
                            $outstanding = $patient['outstanding_balance'] ?? 0;
                            $invoice_count = $patient['invoice_count'] ?? 0;
                            $status_class = $outstanding > 0 ? 'has-balance' : ($invoice_count > 0 ? 'no-balance' : 'no-invoices');
                            $status_label = $outstanding > 0 ? 'Has Balance' : ($invoice_count > 0 ? 'Zero Balance' : 'No Invoices');
                        ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($patient['patient_id']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($patient['full_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($patient['phone'] ?? '-'); ?></td>
                            <td><?php echo $invoice_count; ?></td>
                            <td>$<?php echo number_format($patient['total_billed'] ?? 0, 2); ?></td>
                            <td>$<?php echo number_format($patient['total_paid'] ?? 0, 2); ?></td>
                            <td style="color: <?php echo $outstanding > 0 ? 'var(--error)' : 'var(--good)'; ?>; font-weight: 700;">
                                $<?php echo number_format($outstanding, 2); ?>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $status_class; ?>">
                                    <?php echo $status_label; ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="patients.php?view=<?php echo $patient['id']; ?>" 
                                       class="btn btn-primary btn-xs" title="View Account" onclick="openModal(event, <?php echo $patient['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <?php if ($outstanding > 0): ?>
                                    <a href="payments.php?patient=<?php echo $patient['id']; ?>" 
                                       class="btn btn-success btn-xs" title="Record Payment">
                                        <i class="fas fa-hand-holding-usd"></i>
                                    </a>
                                    <?php endif; ?>
                                    <a href="create-invoice.php?patient=<?php echo $patient['id']; ?>" 
                                       class="btn btn-warning btn-xs" title="Create Invoice">
                                        <i class="fas fa-file-invoice"></i>
                                    </a>
                                    <a href="../reception/register-patient.php?edit=<?php echo $patient['id']; ?>" 
                                       class="btn btn-info btn-xs" title="Edit Patient">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-users"></i>
                    <p>No patients found matching your criteria.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="patients.php" style="color: var(--accent);">Clear filters</a> to see all patients.
                    </p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                <a href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>" 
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
                <a href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>" 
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
        function openModal(e, patientId) {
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
        <?php if (isset($_GET['view']) && $view_patient): ?>
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('viewModal').classList.add('active');
        });
        <?php endif; ?>
    </script>
</body>
</html>