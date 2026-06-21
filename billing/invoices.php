<?php
// billing/invoices.php - View Invoices with full functionality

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
$invoices = [];
$filtered_invoices = [];
$errors = [];
$success = false;
$success_message = '';
$search_query = '';
$filter_status = '';
$filter_date_from = '';
$filter_date_to = '';
$current_page = 1;
$per_page = 15;
$total_pages = 1;
$total_records = 0;
$view_invoice = null;
$view_items = [];
$edit_invoice = null;

// Get filters from GET
if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
}
if (isset($_GET['status'])) {
    $filter_status = trim($_GET['status']);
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

// View specific invoice
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $invoice_id = intval($_GET['view']);
    try {
        // Get invoice details
        $stmt = $pdo->prepare("
            SELECT i.*, 
                   (SELECT COUNT(*) FROM invoice_items WHERE invoice_id = i.id) as item_count
            FROM invoices i
            WHERE i.id = ?
        ");
        $stmt->execute([$invoice_id]);
        $view_invoice = $stmt->fetch();
        
        if ($view_invoice) {
            // Get invoice items
            $stmt = $pdo->prepare("
                SELECT * FROM invoice_items 
                WHERE invoice_id = ?
                ORDER BY id ASC
            ");
            $stmt->execute([$invoice_id]);
            $view_items = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Error fetching invoice: " . $e->getMessage());
    }
}

// Edit invoice - get data
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT i.*, 
                   (SELECT COUNT(*) FROM invoice_items WHERE invoice_id = i.id) as item_count
            FROM invoices i
            WHERE i.id = ?
        ");
        $stmt->execute([$_GET['edit']]);
        $edit_invoice = $stmt->fetch();
        
        if ($edit_invoice) {
            // Get items for editing
            $stmt = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id = ?");
            $stmt->execute([$_GET['edit']]);
            $edit_items = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Error fetching invoice for edit: " . $e->getMessage());
    }
}

// Handle status update
if (isset($_GET['update_status']) && is_numeric($_GET['update_status'])) {
    $invoice_id = intval($_GET['update_status']);
    $status = $_GET['status'] ?? '';
    
    $valid_status = ['Unpaid', 'Partial', 'Paid', 'Overdue'];
    if (in_array($status, $valid_status)) {
        try {
            $stmt = $pdo->prepare("UPDATE invoices SET status = ? WHERE id = ?");
            $stmt->execute([$status, $invoice_id]);
            $success = true;
            $success_message = "Invoice status updated to '$status'!";
        } catch (PDOException $e) {
            error_log("Error updating invoice status: " . $e->getMessage());
            $errors['general'] = 'Failed to update invoice status.';
        }
    }
}

// Handle delete invoice
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = intval($_GET['delete']);
    try {
        // Check if there are payments associated
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM payments WHERE invoice_id = ?");
        $stmt->execute([$delete_id]);
        $payments = $stmt->fetch()['count'];
        
        if ($payments > 0) {
            $errors['general'] = "Cannot delete invoice with existing payments. Please void it instead.";
        } else {
            $stmt = $pdo->prepare("DELETE FROM invoices WHERE id = ?");
            $stmt->execute([$delete_id]);
            $success = true;
            $success_message = "Invoice deleted successfully!";
        }
    } catch (PDOException $e) {
        error_log("Error deleting invoice: " . $e->getMessage());
        $errors['general'] = 'Failed to delete invoice. Please try again.';
    }
}

// Handle invoice update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_invoice') {
        $id = intval($_POST['id'] ?? 0);
        $patient_id = intval($_POST['patient_id'] ?? 0);
        $patient_name = trim($_POST['patient_name'] ?? '');
        $patient_phone = trim($_POST['patient_phone'] ?? '');
        $invoice_date = trim($_POST['invoice_date'] ?? '');
        $due_date = trim($_POST['due_date'] ?? '');
        $subtotal = floatval($_POST['subtotal'] ?? 0);
        $tax = floatval($_POST['tax'] ?? 0);
        $discount = floatval($_POST['discount'] ?? 0);
        $total_amount = floatval($_POST['total_amount'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        
        // Validate
        if ($patient_id <= 0) {
            $errors['patient_id'] = 'Please select a patient';
        }
        if (empty($patient_name)) {
            $errors['patient_name'] = 'Patient name is required';
        }
        if (empty($invoice_date)) {
            $errors['invoice_date'] = 'Invoice date is required';
        }
        if (empty($due_date)) {
            $errors['due_date'] = 'Due date is required';
        } elseif (strtotime($due_date) < strtotime($invoice_date)) {
            $errors['due_date'] = 'Due date cannot be before invoice date';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE invoices 
                    SET patient_id = ?, patient_name = ?, patient_phone = ?,
                        invoice_date = ?, due_date = ?, subtotal = ?, tax = ?,
                        discount = ?, total_amount = ?, notes = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $patient_id, $patient_name, $patient_phone,
                    $invoice_date, $due_date, $subtotal, $tax,
                    $discount, $total_amount, $notes,
                    $id
                ]);
                
                $success = true;
                $success_message = "Invoice updated successfully!";
                $edit_invoice = null;
            } catch (PDOException $e) {
                error_log("Error updating invoice: " . $e->getMessage());
                $errors['general'] = 'Failed to update invoice. Please try again.';
            }
        }
    }
}

// Build query for invoices list
$query = "
    SELECT i.*, 
           (SELECT COUNT(*) FROM invoice_items WHERE invoice_id = i.id) as item_count,
           (SELECT SUM(amount) FROM payments WHERE invoice_id = i.id) as total_paid
    FROM invoices i
    WHERE 1=1
";
$count_query = "SELECT COUNT(*) as total FROM invoices WHERE 1=1";
$params = [];

// Apply filters
if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (i.invoice_id LIKE ? OR i.patient_name LIKE ? OR i.patient_phone LIKE ?)";
    $count_query .= " AND (invoice_id LIKE ? OR patient_name LIKE ? OR patient_phone LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
}

if (!empty($filter_status)) {
    $query .= " AND i.status = ?";
    $count_query .= " AND status = ?";
    $params[] = $filter_status;
}

if (!empty($filter_date_from)) {
    $query .= " AND DATE(i.invoice_date) >= ?";
    $count_query .= " AND DATE(invoice_date) >= ?";
    $params[] = $filter_date_from;
}

if (!empty($filter_date_to)) {
    $query .= " AND DATE(i.invoice_date) <= ?";
    $count_query .= " AND DATE(invoice_date) <= ?";
    $params[] = $filter_date_to;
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
    $query .= " ORDER BY i.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $per_page;
    $params[] = $offset;
    
    // Get invoices
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $invoices = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching invoices: " . $e->getMessage());
    $invoices = [];
}

// Get statistics
$stats = [
    'total' => 0,
    'paid' => 0,
    'unpaid' => 0,
    'partial' => 0,
    'overdue' => 0,
    'total_amount' => 0,
    'total_paid' => 0,
    'outstanding' => 0
];

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices");
    $stats['total'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Paid'");
    $stats['paid'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Unpaid'");
    $stats['unpaid'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Partial'");
    $stats['partial'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Overdue'");
    $stats['overdue'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT SUM(total_amount) as total FROM invoices");
    $stats['total_amount'] = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(paid_amount) as total FROM invoices");
    $stats['total_paid'] = $stmt->fetch()['total'] ?? 0;
    
    $stats['outstanding'] = $stats['total_amount'] - $stats['total_paid'];
    
} catch (PDOException $e) {
    error_log("Error fetching statistics: " . $e->getMessage());
}

// Status colors
$status_colors = [
    'Paid' => '#155724',
    'Unpaid' => '#721c24',
    'Partial' => '#856404',
    'Overdue' => '#dc3545'
];

$status_bg_colors = [
    'Paid' => '#d4edda',
    'Unpaid' => '#f8d7da',
    'Partial' => '#fff3cd',
    'Overdue' => '#dc3545'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Invoices - Billing</title>
    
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

        .stat-card .sub-text {
            font-size: 11px;
            color: var(--ink-faint);
            margin-top: 2px;
        }
        
        .stat-card .amount {
            font-family: var(--font-display);
            font-size: 20px;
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

        .status-badge.paid { background: #2f9e64; }
        .status-badge.unpaid { background: #dc3545; }
        .status-badge.partial { background: #f0ad4e; color: #856404; }
        .status-badge.overdue { background: #dc3545; }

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

        /* Modal Styles */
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
            max-width: 800px;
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

        .invoice-detail {
            margin-bottom: 14px;
        }

        .invoice-detail .label {
            font-size: 12px;
            color: var(--ink-soft);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .invoice-detail .value {
            font-size: 15px;
            color: var(--ink);
            margin-top: 2px;
        }

        .invoice-detail .value strong {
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

    <!-- View Invoice Modal -->
    <div class="modal-overlay" id="viewModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-file-invoice"></i> Invoice Details</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <?php if ($view_invoice): ?>
            <div style="margin-bottom: 20px; background: var(--surface); padding: 16px; border-radius: var(--radius-sm);">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="invoice-detail">
                        <div class="label">Invoice ID</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_invoice['invoice_id']); ?></strong></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Status</div>
                        <div class="value">
                            <span class="status-badge <?php echo strtolower($view_invoice['status']); ?>">
                                <?php echo htmlspecialchars($view_invoice['status']); ?>
                            </span>
                        </div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Patient</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_invoice['patient_name']); ?></strong></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Phone</div>
                        <div class="value"><?php echo htmlspecialchars($view_invoice['patient_phone'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Invoice Date</div>
                        <div class="value"><?php echo formatDate($view_invoice['invoice_date']); ?></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Due Date</div>
                        <div class="value"><?php echo formatDate($view_invoice['due_date']); ?></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Subtotal</div>
                        <div class="value">$<?php echo number_format($view_invoice['subtotal'], 2); ?></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Tax</div>
                        <div class="value">$<?php echo number_format($view_invoice['tax'], 2); ?></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Discount</div>
                        <div class="value">$<?php echo number_format($view_invoice['discount'], 2); ?></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Total Amount</div>
                        <div class="value"><strong style="font-size: 18px; color: var(--navy-900);">$<?php echo number_format($view_invoice['total_amount'], 2); ?></strong></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Paid Amount</div>
                        <div class="value"><strong style="color: var(--good);">$<?php echo number_format($view_invoice['paid_amount'], 2); ?></strong></div>
                    </div>
                    <div class="invoice-detail">
                        <div class="label">Balance Due</div>
                        <div class="value"><strong style="color: <?php echo ($view_invoice['total_amount'] - $view_invoice['paid_amount']) > 0 ? 'var(--error)' : 'var(--good)'; ?>;">
                            $<?php echo number_format($view_invoice['total_amount'] - $view_invoice['paid_amount'], 2); ?>
                        </strong></div>
                    </div>
                    <?php if ($view_invoice['notes']): ?>
                    <div class="invoice-detail" style="grid-column: 1 / -1;">
                        <div class="label">Notes</div>
                        <div class="value"><?php echo htmlspecialchars($view_invoice['notes']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="items-table">
                <h4 style="margin-bottom: 12px; color: var(--navy-900);">Invoice Items</h4>
                <?php if (count($view_items) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th>Qty</th>
                            <th>Unit Price</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($view_items as $item): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($item['item_description']); ?></strong></td>
                            <td><?php echo $item['quantity']; ?></td>
                            <td>$<?php echo number_format($item['unit_price'], 2); ?></td>
                            <td><strong>$<?php echo number_format($item['total_price'], 2); ?></strong></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p style="color: var(--ink-faint); text-align: center; padding: 20px;">No items found for this invoice.</p>
                <?php endif; ?>
            </div>

            <div style="margin-top: 20px; text-align: right; border-top: 1px solid var(--line-soft); padding-top: 16px; display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap;">
                <?php if ($view_invoice['status'] !== 'Paid'): ?>
                <a href="payments.php?invoice=<?php echo $view_invoice['id']; ?>" class="btn btn-success">
                    <i class="fas fa-hand-holding-usd"></i> Record Payment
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
                <i class="fas fa-file-invoice"></i>
                <p>Invoice not found.</p>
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
                    <i class="fas fa-file-invoice"></i>
                    <div>
                        <h2>Invoices</h2>
                        <p class="subtitle">View and manage all invoices</p>
                    </div>
                </div>
                <div>
                    <a href="invoices.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </a>
                </div>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-file-invoice"></i> Total</h3>
                    <i class="fas fa-file-invoice" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total']); ?></div>
                <div class="sub-text">All invoices</div>
            </div>

            <div class="stat-card" style="border-left-color: #2f9e64;">
                <div class="stat-header">
                    <h3><i class="fas fa-check-circle"></i> Paid</h3>
                    <i class="fas fa-check-circle" style="color: #2f9e64;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['paid']); ?></div>
                <div class="sub-text"><?php echo $stats['total'] > 0 ? round(($stats['paid'] / $stats['total']) * 100, 1) : 0; ?>%</div>
            </div>

            <div class="stat-card" style="border-left-color: #dc3545;">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Unpaid</h3>
                    <i class="fas fa-clock" style="color: #dc3545;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['unpaid']); ?></div>
                <div class="sub-text">Pending payment</div>
            </div>

            <div class="stat-card" style="border-left-color: #f0ad4e;">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Overdue</h3>
                    <i class="fas fa-exclamation-triangle" style="color: #f0ad4e;"></i>
                </div>
                <div class="number" style="color: #dc3545;"><?php echo number_format($stats['overdue']); ?></div>
                <div class="sub-text">Past due date</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-dollar-sign"></i> Total Amount</h3>
                    <i class="fas fa-dollar-sign" style="color: #7c4fa3;"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['total_amount'], 2); ?></div>
                <div class="sub-text">All invoices</div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-filter"></i>
                    <div>
                        <h2>Filter Invoices</h2>
                        <p class="subtitle">Search and filter by various criteria</p>
                    </div>
                </div>
                <a href="invoices.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>

            <form method="GET" action="invoices.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by invoice ID, patient name, or phone..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>

                    <div class="filter-group">
                        <label for="status"><i class="fas fa-circle"></i> Status</label>
                        <select name="status" id="status">
                            <option value="">All Status</option>
                            <option value="Paid" <?php echo $filter_status === 'Paid' ? 'selected' : ''; ?>>Paid</option>
                            <option value="Unpaid" <?php echo $filter_status === 'Unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                            <option value="Partial" <?php echo $filter_status === 'Partial' ? 'selected' : ''; ?>>Partial</option>
                            <option value="Overdue" <?php echo $filter_status === 'Overdue' ? 'selected' : ''; ?>>Overdue</option>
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

        <!-- Invoices Table -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Invoice List</h2>
                        <p class="subtitle">Showing <?php echo count($invoices); ?> of <?php echo number_format($total_records); ?> records</p>
                    </div>
                </div>
            </div>

            <div class="table-wrapper">
                <?php if (count($invoices) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Invoice ID</th>
                            <th>Patient</th>
                            <th>Amount</th>
                            <th>Paid</th>
                            <th>Balance</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($invoices as $invoice): 
                            $balance = $invoice['total_amount'] - $invoice['paid_amount'];
                        ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($invoice['invoice_id']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($invoice['patient_name']); ?></strong></td>
                            <td>$<?php echo number_format($invoice['total_amount'], 2); ?></td>
                            <td>$<?php echo number_format($invoice['paid_amount'], 2); ?></td>
                            <td>
                                <span style="color: <?php echo $balance > 0 ? 'var(--error)' : 'var(--good)'; ?>; font-weight: 700;">
                                    $<?php echo number_format($balance, 2); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge <?php echo strtolower($invoice['status']); ?>">
                                    <?php echo htmlspecialchars($invoice['status']); ?>
                                </span>
                            </td>
                            <td><?php echo formatDate($invoice['invoice_date']); ?></td>
                            <td>
                                <div class="actions">
                                    <a href="invoices.php?view=<?php echo $invoice['id']; ?>" 
                                       class="btn btn-primary btn-xs" title="View Details" onclick="openModal(event, <?php echo $invoice['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <?php if ($invoice['status'] !== 'Paid'): ?>
                                    <a href="payments.php?invoice=<?php echo $invoice['id']; ?>" 
                                       class="btn btn-success btn-xs" title="Record Payment">
                                        <i class="fas fa-hand-holding-usd"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($invoice['status'] !== 'Paid' && $invoice['status'] !== 'Overdue'): ?>
                                    <a href="invoices.php?update_status=<?php echo $invoice['id']; ?>&status=Paid" 
                                       class="btn btn-info btn-xs" title="Mark as Paid" 
                                       onclick="return confirm('Mark this invoice as paid?')">
                                        <i class="fas fa-check"></i>
                                    </a>
                                    <?php endif; ?>
                                    <a href="invoices.php?edit=<?php echo $invoice['id']; ?>" 
                                       class="btn btn-warning btn-xs" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($invoice['paid_amount'] == 0): ?>
                                    <button onclick="confirmDelete(<?php echo $invoice['id']; ?>, '<?php echo addslashes($invoice['invoice_id']); ?>')" 
                                            class="btn btn-danger btn-xs" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-file-invoice"></i>
                    <p>No invoices found matching your criteria.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="invoices.php" style="color: var(--accent);">Clear filters</a> or 
                        <a href="create-invoice.php" style="color: var(--accent);">create a new invoice</a>
                    </p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                <a href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>" 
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
                <a href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>" 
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
        function openModal(e, invoiceId) {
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
        // DELETE CONFIRMATION
        // ============================================
        function confirmDelete(id, invoiceId) {
            showDialog(
                'Delete Invoice',
                `Are you sure you want to delete invoice "<strong>${invoiceId}</strong>"?<br><br>This action cannot be undone. Only invoices with no payments can be deleted.`,
                'danger',
                'Delete',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    window.location.href = `invoices.php?delete=${id}`;
                }
            });
        }

        // ============================================
        // AUTO-SUBMIT FILTERS
        // ============================================
        document.getElementById('status').addEventListener('change', function() {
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
        <?php if (isset($_GET['view']) && $view_invoice): ?>
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('viewModal').classList.add('active');
        });
        <?php endif; ?>
    </script>
</body>
</html>