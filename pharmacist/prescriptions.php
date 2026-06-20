<?php
// pharmacist/prescriptions.php - View Prescriptions with full functionality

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
$pharmacist_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$prescriptions = [];
$filtered_prescriptions = [];
$errors = [];
$success = false;
$success_message = '';
$search_query = '';
$filter_status = '';
$current_page = 1;
$per_page = 15;
$total_pages = 1;
$total_records = 0;
$view_prescription = null;
$view_items = [];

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

// View specific prescription
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $prescription_id = intval($_GET['view']);
    try {
        // Get prescription details
        $stmt = $pdo->prepare("
            SELECT p.*, 
                   pat.patient_id, pat.full_name as patient_name, pat.phone, pat.email,
                   u.full_name as doctor_name,
                   pf.status as fulfillment_status, pf.notes as fulfillment_notes,
                   pf.dispensed_at
            FROM prescriptions p
            JOIN patients pat ON p.patient_id = pat.id
            JOIN users u ON p.doctor_id = u.id
            LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
            WHERE p.id = ?
        ");
        $stmt->execute([$prescription_id]);
        $view_prescription = $stmt->fetch();
        
        if ($view_prescription) {
            // Get prescription items
            $stmt = $pdo->prepare("
                SELECT * FROM prescription_items 
                WHERE prescription_id = ?
                ORDER BY id ASC
            ");
            $stmt->execute([$prescription_id]);
            $view_items = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Error fetching prescription: " . $e->getMessage());
    }
}

// Handle fulfillment status update
if (isset($_GET['update_status']) && is_numeric($_GET['update_status'])) {
    $prescription_id = intval($_GET['update_status']);
    $status = $_GET['status'] ?? '';
    
    $valid_status = ['Pending', 'In Progress', 'Ready', 'Dispensed', 'Cancelled'];
    if (in_array($status, $valid_status)) {
        try {
            // Check if fulfillment record exists
            $stmt = $pdo->prepare("SELECT id FROM prescription_fulfillment WHERE prescription_id = ?");
            $stmt->execute([$prescription_id]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                $stmt = $pdo->prepare("
                    UPDATE prescription_fulfillment 
                    SET status = ?, dispensed_at = ? 
                    WHERE prescription_id = ?
                ");
                $stmt->execute([
                    $status,
                    $status === 'Dispensed' ? date('Y-m-d H:i:s') : null,
                    $prescription_id
                ]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO prescription_fulfillment (fulfillment_id, prescription_id, pharmacist_id, status, dispensed_at)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $fulfillment_id = 'FUL-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
                $stmt->execute([
                    $fulfillment_id,
                    $prescription_id,
                    $pharmacist_user_id,
                    $status,
                    $status === 'Dispensed' ? date('Y-m-d H:i:s') : null
                ]);
            }
            
            $success = true;
            $success_message = "Prescription status updated to '$status'!";
        } catch (PDOException $e) {
            error_log("Error updating prescription status: " . $e->getMessage());
            $errors['general'] = 'Failed to update prescription status.';
        }
    }
}

// Build query for prescriptions list
$query = "
    SELECT p.*, 
           pat.full_name as patient_name, pat.patient_id,
           u.full_name as doctor_name,
           pf.status as fulfillment_status,
           pf.dispensed_at
    FROM prescriptions p
    JOIN patients pat ON p.patient_id = pat.id
    JOIN users u ON p.doctor_id = u.id
    LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
    WHERE 1=1
";
$count_query = "
    SELECT COUNT(*) as total
    FROM prescriptions p
    JOIN patients pat ON p.patient_id = pat.id
    JOIN users u ON p.doctor_id = u.id
    LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
    WHERE 1=1
";
$params = [];

// Apply filters
if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (p.prescription_id LIKE ? OR pat.full_name LIKE ? OR p.diagnosis LIKE ?)";
    $count_query .= " AND (p.prescription_id LIKE ? OR pat.full_name LIKE ? OR p.diagnosis LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
}

if (!empty($filter_status)) {
    if ($filter_status === 'Pending') {
        $query .= " AND (pf.status IS NULL OR pf.status = 'Pending')";
        $count_query .= " AND (pf.status IS NULL OR pf.status = 'Pending')";
    } else {
        $query .= " AND pf.status = ?";
        $count_query .= " AND pf.status = ?";
        $params[] = $filter_status;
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
    
    // Get prescriptions
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $prescriptions = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching prescriptions: " . $e->getMessage());
    $prescriptions = [];
}

// Get statistics
$stats = [
    'total' => 0,
    'pending' => 0,
    'in_progress' => 0,
    'ready' => 0,
    'dispensed' => 0,
    'cancelled' => 0
];

try {
    // Total prescriptions
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM prescriptions");
    $stats['total'] = $stmt->fetch()['total'];
    
    // Pending (no fulfillment or status = Pending)
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM prescriptions p
        LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
        WHERE pf.id IS NULL OR pf.status = 'Pending'
    ");
    $stats['pending'] = $stmt->fetch()['total'];
    
    // In Progress
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM prescription_fulfillment 
        WHERE status = 'In Progress'
    ");
    $stats['in_progress'] = $stmt->fetch()['total'];
    
    // Ready
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM prescription_fulfillment 
        WHERE status = 'Ready'
    ");
    $stats['ready'] = $stmt->fetch()['total'];
    
    // Dispensed
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM prescription_fulfillment 
        WHERE status = 'Dispensed'
    ");
    $stats['dispensed'] = $stmt->fetch()['total'];
    
    // Cancelled
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM prescription_fulfillment 
        WHERE status = 'Cancelled'
    ");
    $stats['cancelled'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching statistics: " . $e->getMessage());
}

// Status colors
$status_colors = [
    'Pending' => '#f8d7da',
    'In Progress' => '#fff3cd',
    'Ready' => '#d1ecf1',
    'Dispensed' => '#d4edda',
    'Cancelled' => '#e2e3e5'
];

$status_text_colors = [
    'Pending' => '#dc3545',
    'In Progress' => '#856404',
    'Ready' => '#0c5460',
    'Dispensed' => '#155724',
    'Cancelled' => '#383d41'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Prescriptions - Pharmacist</title>
    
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
        }

        .status-badge.pending { background: #f8d7da; color: #dc3545; }
        .status-badge.in-progress { background: #fff3cd; color: #856404; }
        .status-badge.ready { background: #d1ecf1; color: #0c5460; }
        .status-badge.dispensed { background: #d4edda; color: #155724; }
        .status-badge.cancelled { background: #e2e3e5; color: #383d41; }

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

        .prescription-detail {
            margin-bottom: 14px;
        }

        .prescription-detail .label {
            font-size: 12px;
            color: var(--ink-soft);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .prescription-detail .value {
            font-size: 15px;
            color: var(--ink);
            margin-top: 2px;
        }

        .prescription-detail .value strong {
            color: var(--navy-900);
        }

        .items-table {
            margin-top: 12px;
        }

        .items-table table {
            font-size: 13px;
        }

        .items-table table th {
            font-size: 11px;
            padding: 8px 12px;
        }

        .items-table table td {
            padding: 8px 12px;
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

    <!-- View Prescription Modal -->
    <div class="modal-overlay" id="viewModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-prescription"></i> Prescription Details</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <?php if ($view_prescription): ?>
            <div style="margin-bottom: 20px; background: var(--surface); padding: 16px; border-radius: var(--radius-sm);">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="prescription-detail">
                        <div class="label">Prescription ID</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_prescription['prescription_id']); ?></strong></div>
                    </div>
                    <div class="prescription-detail">
                        <div class="label">Status</div>
                        <div class="value">
                            <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $view_prescription['fulfillment_status'] ?? 'Pending')); ?>">
                                <?php echo htmlspecialchars($view_prescription['fulfillment_status'] ?? 'Pending'); ?>
                            </span>
                        </div>
                    </div>
                    <div class="prescription-detail">
                        <div class="label">Patient</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_prescription['patient_name']); ?></strong></div>
                    </div>
                    <div class="prescription-detail">
                        <div class="label">Patient ID</div>
                        <div class="value"><span class="code-badge"><?php echo htmlspecialchars($view_prescription['patient_id']); ?></span></div>
                    </div>
                    <div class="prescription-detail">
                        <div class="label">Doctor</div>
                        <div class="value"><?php echo htmlspecialchars($view_prescription['doctor_name']); ?></div>
                    </div>
                    <div class="prescription-detail">
                        <div class="label">Date</div>
                        <div class="value"><?php echo formatDateTime($view_prescription['created_at']); ?></div>
                    </div>
                    <?php if ($view_prescription['dispensed_at']): ?>
                    <div class="prescription-detail">
                        <div class="label">Dispensed At</div>
                        <div class="value"><?php echo formatDateTime($view_prescription['dispensed_at']); ?></div>
                    </div>
                    <?php endif; ?>
                    <div class="prescription-detail">
                        <div class="label">Diagnosis</div>
                        <div class="value"><?php echo htmlspecialchars($view_prescription['diagnosis'] ?? 'N/A'); ?></div>
                    </div>
                </div>
            </div>

            <div class="items-table">
                <h4 style="margin-bottom: 12px; color: var(--navy-900);">Medications</h4>
                <?php if (count($view_items) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Medication</th>
                            <th>Dosage</th>
                            <th>Frequency</th>
                            <th>Duration</th>
                            <th>Instructions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($view_items as $item): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($item['medication_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($item['dosage'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($item['frequency'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($item['duration'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($item['instructions'] ?? '-'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p style="color: var(--ink-faint); text-align: center; padding: 20px;">No medications listed in this prescription.</p>
                <?php endif; ?>
            </div>

            <?php if (!empty($view_prescription['notes'])): ?>
            <div style="margin-top: 16px; padding: 12px; background: var(--surface); border-radius: var(--radius-sm);">
                <div class="label">Notes</div>
                <p style="margin-top: 4px; color: var(--ink);"><?php echo htmlspecialchars($view_prescription['notes']); ?></p>
            </div>
            <?php endif; ?>

            <?php if (!empty($view_prescription['fulfillment_notes'])): ?>
            <div style="margin-top: 16px; padding: 12px; background: var(--surface); border-radius: var(--radius-sm);">
                <div class="label">Pharmacist Notes</div>
                <p style="margin-top: 4px; color: var(--ink);"><?php echo htmlspecialchars($view_prescription['fulfillment_notes']); ?></p>
            </div>
            <?php endif; ?>

            <div style="margin-top: 20px; text-align: right; border-top: 1px solid var(--line-soft); padding-top: 16px; display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap;">
                <?php if (($view_prescription['fulfillment_status'] ?? 'Pending') === 'Pending'): ?>
                <a href="prescriptions.php?update_status=<?php echo $view_prescription['id']; ?>&status=In%20Progress" class="btn btn-warning">
                    <i class="fas fa-play"></i> Start Processing
                </a>
                <?php endif; ?>
                <?php if (($view_prescription['fulfillment_status'] ?? '') === 'In Progress'): ?>
                <a href="prescriptions.php?update_status=<?php echo $view_prescription['id']; ?>&status=Ready" class="btn btn-info">
                    <i class="fas fa-check"></i> Mark Ready
                </a>
                <?php endif; ?>
                <?php if (($view_prescription['fulfillment_status'] ?? '') === 'Ready'): ?>
                <a href="prescriptions.php?update_status=<?php echo $view_prescription['id']; ?>&status=Dispensed" class="btn btn-success">
                    <i class="fas fa-check-double"></i> Dispense
                </a>
                <?php endif; ?>
                <button class="btn btn-secondary" onclick="closeModal()">
                    <i class="fas fa-times"></i> Close
                </button>
                <button class="btn btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-prescription"></i>
                <p>Prescription not found.</p>
            </div>
            <?php endif; ?>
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

        <!-- Page Title -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-prescription"></i>
                    <div>
                        <h2>Prescriptions</h2>
                        <p class="subtitle">View and manage all prescriptions</p>
                    </div>
                </div>
                <div>
                    <a href="prescriptions.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </a>
                </div>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-prescription"></i> Total</h3>
                    <i class="fas fa-prescription" style="color: #2a5c9a;"></i>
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

            <div class="stat-card" style="border-left-color: #856404;">
                <div class="stat-header">
                    <h3><i class="fas fa-play"></i> In Progress</h3>
                    <i class="fas fa-play" style="color: #856404;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['in_progress']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #0c5460;">
                <div class="stat-header">
                    <h3><i class="fas fa-check"></i> Ready</h3>
                    <i class="fas fa-check" style="color: #0c5460;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['ready']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #155724;">
                <div class="stat-header">
                    <h3><i class="fas fa-check-double"></i> Dispensed</h3>
                    <i class="fas fa-check-double" style="color: #155724;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['dispensed']); ?></div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-filter"></i>
                    <div>
                        <h2>Filter Prescriptions</h2>
                        <p class="subtitle">Search and filter prescriptions</p>
                    </div>
                </div>
                <a href="prescriptions.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>

            <form method="GET" action="prescriptions.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by ID, patient, or diagnosis..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>

                    <div class="filter-group">
                        <label for="status"><i class="fas fa-circle"></i> Status</label>
                        <select name="status" id="status">
                            <option value="">All Status</option>
                            <option value="Pending" <?php echo $filter_status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="In Progress" <?php echo $filter_status === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="Ready" <?php echo $filter_status === 'Ready' ? 'selected' : ''; ?>>Ready</option>
                            <option value="Dispensed" <?php echo $filter_status === 'Dispensed' ? 'selected' : ''; ?>>Dispensed</option>
                            <option value="Cancelled" <?php echo $filter_status === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Prescriptions Table -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Prescription List</h2>
                        <p class="subtitle">Showing <?php echo count($prescriptions); ?> of <?php echo number_format($total_records); ?> records</p>
                    </div>
                </div>
            </div>

            <div class="table-wrapper">
                <?php if (count($prescriptions) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Patient</th>
                            <th>Doctor</th>
                            <th>Diagnosis</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($prescriptions as $prescription): 
                            $status = $prescription['fulfillment_status'] ?? 'Pending';
                        ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($prescription['prescription_id']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($prescription['patient_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($prescription['doctor_name']); ?></td>
                            <td><?php echo htmlspecialchars($prescription['diagnosis'] ?? 'N/A'); ?></td>
                            <td><?php echo formatDate($prescription['created_at']); ?></td>
                            <td>
                                <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $status)); ?>">
                                    <?php echo htmlspecialchars($status); ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="prescriptions.php?view=<?php echo $prescription['id']; ?>" 
                                       class="btn btn-primary btn-xs" title="View Details" onclick="openModal(event, <?php echo $prescription['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <?php if ($status === 'Pending'): ?>
                                    <a href="prescriptions.php?update_status=<?php echo $prescription['id']; ?>&status=In%20Progress" 
                                       class="btn btn-warning btn-xs" title="Start Processing">
                                        <i class="fas fa-play"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($status === 'In Progress'): ?>
                                    <a href="prescriptions.php?update_status=<?php echo $prescription['id']; ?>&status=Ready" 
                                       class="btn btn-info btn-xs" title="Mark Ready">
                                        <i class="fas fa-check"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($status === 'Ready'): ?>
                                    <a href="prescriptions.php?update_status=<?php echo $prescription['id']; ?>&status=Dispensed" 
                                       class="btn btn-success btn-xs" title="Dispense">
                                        <i class="fas fa-check-double"></i>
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
                    <i class="fas fa-prescription"></i>
                    <p>No prescriptions found matching your criteria.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="prescriptions.php" style="color: var(--accent);">Clear filters</a> to see all prescriptions.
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
        function openModal(e, prescriptionId) {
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
        // SHOW SUCCESS TOAST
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

        // ============================================
        // OPEN MODAL IF VIEW PARAMETER IS SET
        // ============================================
        <?php if (isset($_GET['view']) && $view_prescription): ?>
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('viewModal').classList.add('active');
        });
        <?php endif; ?>
    </script>
</body>
</html>