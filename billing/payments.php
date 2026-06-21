<?php
// billing/payments.php - Record Payment with full functionality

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
$errors = [];
$success = false;
$success_message = '';
$payments = [];
$filtered_payments = [];
$search_query = '';
$filter_method = '';
$filter_date_from = '';
$filter_date_to = '';
$current_page = 1;
$per_page = 15;
$total_pages = 1;
$total_records = 0;
$view_payment = null;
$selected_invoice = null;
$selected_invoice_id = 0;

// Get filters from GET
if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
}
if (isset($_GET['method'])) {
    $filter_method = trim($_GET['method']);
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

// Check if invoice is selected from URL
if (isset($_GET['invoice']) && is_numeric($_GET['invoice'])) {
    $selected_invoice_id = intval($_GET['invoice']);
    try {
        $stmt = $pdo->prepare("
            SELECT i.*, 
                   (i.total_amount - i.paid_amount) as balance_due
            FROM invoices i
            WHERE i.id = ? AND i.status != 'Paid'
        ");
        $stmt->execute([$selected_invoice_id]);
        $selected_invoice = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching invoice: " . $e->getMessage());
    }
}

// View specific payment
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $payment_id = intval($_GET['view']);
    try {
        $stmt = $pdo->prepare("
            SELECT p.*, i.invoice_id, i.patient_name, i.total_amount, i.paid_amount as invoice_paid
            FROM payments p
            JOIN invoices i ON p.invoice_id = i.id
            WHERE p.id = ?
        ");
        $stmt->execute([$payment_id]);
        $view_payment = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching payment: " . $e->getMessage());
    }
}

// Get invoices for dropdown (unpaid or partial)
$invoices_list = [];
try {
    $stmt = $pdo->query("
        SELECT id, invoice_id, patient_name, total_amount, paid_amount,
               (total_amount - paid_amount) as balance_due
        FROM invoices 
        WHERE status != 'Paid'
        ORDER BY created_at DESC
    ");
    $invoices_list = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching invoices: " . $e->getMessage());
}

// Get the next payment ID
function getNextPaymentId($pdo) {
    try {
        $stmt = $pdo->query("SELECT payment_id FROM payments ORDER BY payment_id DESC LIMIT 1");
        $last = $stmt->fetch();
        
        if ($last) {
            $num = intval(substr($last['payment_id'], 4)) + 1;
        } else {
            $num = 1;
        }
        
        return 'PAY-' . str_pad($num, 6, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        error_log("Failed to generate payment ID: " . $e->getMessage());
        return 'PAY-' . str_pad(rand(1, 999999), 6, '0', STR_PAD_LEFT);
    }
}

// Handle payment recording
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'record_payment') {
        $invoice_id = intval($_POST['invoice_id'] ?? 0);
        $amount = floatval($_POST['amount'] ?? 0);
        $payment_method = trim($_POST['payment_method'] ?? 'Cash');
        $reference_number = trim($_POST['reference_number'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        
        // Validate
        if ($invoice_id <= 0) {
            $errors['invoice_id'] = 'Please select an invoice';
        }
        
        if ($amount <= 0) {
            $errors['amount'] = 'Please enter a valid payment amount';
        }
        
        if (empty($payment_method)) {
            $errors['payment_method'] = 'Please select a payment method';
        }
        
        // Check if amount exceeds balance
        if (empty($errors) && $invoice_id > 0) {
            try {
                $stmt = $pdo->prepare("
                    SELECT id, total_amount, paid_amount, (total_amount - paid_amount) as balance_due
                    FROM invoices 
                    WHERE id = ?
                ");
                $stmt->execute([$invoice_id]);
                $invoice = $stmt->fetch();
                
                if ($invoice) {
                    if ($amount > $invoice['balance_due']) {
                        $errors['amount'] = 'Payment amount exceeds the balance due ($' . number_format($invoice['balance_due'], 2) . ')';
                    }
                } else {
                    $errors['invoice_id'] = 'Invoice not found';
                }
            } catch (PDOException $e) {
                error_log("Error checking invoice: " . $e->getMessage());
            }
        }
        
        if (empty($errors)) {
            try {
                // Start transaction
                $pdo->beginTransaction();
                
                // Generate payment ID
                $payment_id = getNextPaymentId($pdo);
                
                // Insert payment
                $stmt = $pdo->prepare("
                    INSERT INTO payments (
                        payment_id, invoice_id, patient_id, amount, 
                        payment_method, reference_number, notes, created_by
                    ) VALUES (?, ?, (SELECT patient_id FROM invoices WHERE id = ?), ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $payment_id,
                    $invoice_id,
                    $invoice_id,
                    $amount,
                    $payment_method,
                    $reference_number ?: null,
                    $notes ?: null,
                    $billing_user_id
                ]);
                
                // Update invoice paid amount and status
                $stmt = $pdo->prepare("
                    UPDATE invoices 
                    SET paid_amount = paid_amount + ?,
                        status = CASE 
                            WHEN paid_amount + ? >= total_amount THEN 'Paid'
                            WHEN paid_amount + ? > 0 THEN 'Partial'
                            ELSE 'Unpaid'
                        END
                    WHERE id = ?
                ");
                $stmt->execute([$amount, $amount, $amount, $invoice_id]);
                
                $pdo->commit();
                $success = true;
                $success_message = "Payment of <strong>$" . number_format($amount, 2) . "</strong> recorded successfully!";
                
                // Clear selected invoice
                $selected_invoice = null;
                $selected_invoice_id = 0;
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log("Error recording payment: " . $e->getMessage());
                $errors['general'] = 'Failed to record payment. Please try again.';
            }
        }
    }
}

// Handle delete payment
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = intval($_GET['delete']);
    try {
        // Get payment details
        $stmt = $pdo->prepare("SELECT invoice_id, amount FROM payments WHERE id = ?");
        $stmt->execute([$delete_id]);
        $payment = $stmt->fetch();
        
        if ($payment) {
            // Start transaction
            $pdo->beginTransaction();
            
            // Delete payment
            $stmt = $pdo->prepare("DELETE FROM payments WHERE id = ?");
            $stmt->execute([$delete_id]);
            
            // Update invoice paid amount and status
            $stmt = $pdo->prepare("
                UPDATE invoices 
                SET paid_amount = paid_amount - ?,
                    status = CASE 
                        WHEN paid_amount - ? <= 0 THEN 'Unpaid'
                        WHEN paid_amount - ? >= total_amount THEN 'Paid'
                        ELSE 'Partial'
                    END
                WHERE id = ?
            ");
            $stmt->execute([$payment['amount'], $payment['amount'], $payment['amount'], $payment['invoice_id']]);
            
            $pdo->commit();
            $success = true;
            $success_message = "Payment reversed successfully!";
        }
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("Error deleting payment: " . $e->getMessage());
        $errors['general'] = 'Failed to delete payment. Please try again.';
    }
}

// Build query for payments list
$query = "
    SELECT p.*, i.invoice_id, i.patient_name, i.total_amount
    FROM payments p
    JOIN invoices i ON p.invoice_id = i.id
    WHERE 1=1
";
$count_query = "
    SELECT COUNT(*) as total
    FROM payments p
    JOIN invoices i ON p.invoice_id = i.id
    WHERE 1=1
";
$params = [];

// Apply filters
if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (p.payment_id LIKE ? OR i.patient_name LIKE ? OR i.invoice_id LIKE ?)";
    $count_query .= " AND (payment_id LIKE ? OR patient_name LIKE ? OR invoice_id LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
}

if (!empty($filter_method)) {
    $query .= " AND p.payment_method = ?";
    $count_query .= " AND payment_method = ?";
    $params[] = $filter_method;
}

if (!empty($filter_date_from)) {
    $query .= " AND DATE(p.payment_date) >= ?";
    $count_query .= " AND DATE(payment_date) >= ?";
    $params[] = $filter_date_from;
}

if (!empty($filter_date_to)) {
    $query .= " AND DATE(p.payment_date) <= ?";
    $count_query .= " AND DATE(payment_date) <= ?";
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
    $query .= " ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $per_page;
    $params[] = $offset;
    
    // Get payments
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $payments = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching payments: " . $e->getMessage());
    $payments = [];
}

// Get statistics
$stats = [
    'total_payments' => 0,
    'total_amount' => 0,
    'today_amount' => 0,
    'this_month' => 0,
    'cash' => 0,
    'card' => 0,
    'bank_transfer' => 0,
    'insurance' => 0,
    'online' => 0
];

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total, SUM(amount) as amount FROM payments");
    $result = $stmt->fetch();
    $stats['total_payments'] = $result['total'] ?? 0;
    $stats['total_amount'] = $result['amount'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(amount) as amount FROM payments WHERE DATE(payment_date) = CURDATE()");
    $stats['today_amount'] = $stmt->fetch()['amount'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(amount) as amount FROM payments WHERE MONTH(payment_date) = MONTH(CURDATE()) AND YEAR(payment_date) = YEAR(CURDATE())");
    $stats['this_month'] = $stmt->fetch()['amount'] ?? 0;
    
    $methods = ['Cash', 'Card', 'Bank Transfer', 'Insurance', 'Online'];
    foreach ($methods as $method) {
        $stmt = $pdo->prepare("SELECT SUM(amount) as amount FROM payments WHERE payment_method = ?");
        $stmt->execute([$method]);
        $stats[strtolower(str_replace(' ', '_', $method))] = $stmt->fetch()['amount'] ?? 0;
    }
    
} catch (PDOException $e) {
    error_log("Error fetching statistics: " . $e->getMessage());
}

// Payment methods
$payment_methods = ['Cash', 'Card', 'Bank Transfer', 'Insurance', 'Online'];

// Get all patients for dropdown
$patients = [];
try {
    $stmt = $pdo->query("SELECT id, patient_id, full_name FROM patients ORDER BY full_name ASC");
    $patients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Record Payment - Billing</title>
    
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

        .stat-card .amount {
            font-family: var(--font-display);
            font-size: 20px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .stat-card .sub-text {
            font-size: 11px;
            color: var(--ink-faint);
            margin-top: 2px;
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
        }

        .status-badge.paid { background: #d4edda; color: #155724; }
        .status-badge.unpaid { background: #f8d7da; color: #721c24; }
        .status-badge.partial { background: #fff3cd; color: #856404; }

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

        /* Invoice Preview */
        .invoice-preview {
            background: var(--surface);
            padding: 16px;
            border-radius: var(--radius-sm);
            margin-bottom: 16px;
            border-left: 4px solid var(--accent);
        }

        .invoice-preview .row {
            display: flex;
            justify-content: space-between;
            padding: 4px 0;
        }

        .invoice-preview .row .label {
            color: var(--ink-soft);
            font-weight: 600;
        }

        .invoice-preview .row .value {
            font-weight: 700;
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
            .form-grid { grid-template-columns: 1fr; }
            .filters-section { flex-direction: column; align-items: stretch; }
            .filter-group { flex-wrap: wrap; }
            .search-wrapper { min-width: 100%; }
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

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-hand-holding-usd"></i> Total Payments</h3>
                    <i class="fas fa-hand-holding-usd" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_payments']); ?></div>
                <div class="sub-text">All time</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-dollar-sign"></i> Total Amount</h3>
                    <i class="fas fa-dollar-sign" style="color: var(--good);"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['total_amount'], 2); ?></div>
                <div class="sub-text">All payments</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--accent);">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-day"></i> Today</h3>
                    <i class="fas fa-calendar-day" style="color: var(--accent);"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['today_amount'], 2); ?></div>
                <div class="sub-text">Today's collection</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> This Month</h3>
                    <i class="fas fa-calendar-alt" style="color: #7c4fa3;"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['this_month'], 2); ?></div>
                <div class="sub-text">Monthly collection</div>
            </div>
        </div>

        <!-- Record Payment Form -->
        <div class="card" id="paymentForm">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-hand-holding-usd"></i>
                    <div>
                        <h2>Record Payment</h2>
                        <p class="subtitle">Process a payment against an invoice</p>
                    </div>
                </div>
                <span style="font-size: 13px; color: var(--ink-soft);">
                    <i class="fas fa-info-circle"></i> New payment ID: <strong><?php echo getNextPaymentId($pdo); ?></strong>
                </span>
            </div>

            <?php if ($success && isset($success_message)): ?>
            <div style="background: #d4edda; padding: 16px; border-radius: var(--radius-sm); margin-bottom: 20px; border-left: 4px solid var(--good);">
                <p style="color: var(--good); font-weight: 600;">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </p>
                <p style="font-size: 13px; color: var(--ink-soft); margin-top: 4px;">
                    <a href="payments.php" style="color: var(--accent);">View all payments</a> or 
                    <a href="payments.php" style="color: var(--accent);">record another payment</a>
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

            <?php if ($selected_invoice): ?>
            <div class="invoice-preview">
                <div class="row">
                    <span class="label">Invoice ID:</span>
                    <span class="value"><?php echo htmlspecialchars($selected_invoice['invoice_id']); ?></span>
                </div>
                <div class="row">
                    <span class="label">Patient:</span>
                    <span class="value"><?php echo htmlspecialchars($selected_invoice['patient_name']); ?></span>
                </div>
                <div class="row">
                    <span class="label">Total Amount:</span>
                    <span class="value">$<?php echo number_format($selected_invoice['total_amount'], 2); ?></span>
                </div>
                <div class="row">
                    <span class="label">Amount Paid:</span>
                    <span class="value">$<?php echo number_format($selected_invoice['paid_amount'], 2); ?></span>
                </div>
                <div class="row">
                    <span class="label">Balance Due:</span>
                    <span class="value" style="color: var(--error);">$<?php echo number_format($selected_invoice['balance_due'], 2); ?></span>
                </div>
            </div>
            <?php endif; ?>

            <form method="POST" id="paymentFormSubmit" novalidate>
                <input type="hidden" name="action" value="record_payment">

                <div class="form-grid">
                    <!-- Payment ID (auto-generated) -->
                    <div class="form-group">
                        <label for="payment_id_display">Payment ID</label>
                        <input type="text" id="payment_id_display" 
                               value="<?php echo getNextPaymentId($pdo); ?>" 
                               disabled style="background: var(--surface); font-weight: 600;">
                    </div>

                    <!-- Select Invoice -->
                    <div class="form-group">
                        <label for="invoice_id">Select Invoice <span class="required">*</span></label>
                        <select id="invoice_id" name="invoice_id" <?php echo $selected_invoice ? 'disabled' : ''; ?>>
                            <option value="">Select an invoice</option>
                            <?php foreach ($invoices_list as $invoice): ?>
                            <option value="<?php echo $invoice['id']; ?>" 
                                    <?php echo ($selected_invoice && $selected_invoice['id'] == $invoice['id']) ? 'selected' : ''; ?>
                                    <?php echo $selected_invoice_id == $invoice['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($invoice['invoice_id'] . ' - ' . $invoice['patient_name'] . ' ($' . number_format($invoice['balance_due'], 2) . ' due)'); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($selected_invoice): ?>
                        <input type="hidden" name="invoice_id" value="<?php echo $selected_invoice['id']; ?>">
                        <?php endif; ?>
                        <div class="field-error" id="invoice_id_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <?php if (count($invoices_list) === 0): ?>
                        <div class="field-hint" style="color: var(--warning);">
                            <i class="fas fa-exclamation-triangle"></i> 
                            No unpaid invoices found. <a href="create-invoice.php" style="color: var(--accent);">Create an invoice</a> first.
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Patient Name (auto-filled) -->
                    <div class="form-group">
                        <label for="patient_name_display">Patient Name</label>
                        <input type="text" id="patient_name_display" 
                               value="<?php echo $selected_invoice ? htmlspecialchars($selected_invoice['patient_name']) : ''; ?>" 
                               disabled style="background: var(--surface);">
                    </div>

                    <!-- Balance Due (auto-filled) -->
                    <div class="form-group">
                        <label for="balance_due_display">Balance Due</label>
                        <input type="text" id="balance_due_display" 
                               value="<?php echo $selected_invoice ? '$' . number_format($selected_invoice['balance_due'], 2) : '$0.00'; ?>" 
                               disabled style="background: var(--surface); font-weight: 700; color: var(--error);">
                    </div>

                    <!-- Payment Amount -->
                    <div class="form-group">
                        <label for="amount">Payment Amount <span class="required">*</span></label>
                        <input type="number" step="0.01" id="amount" name="amount" 
                               placeholder="Enter amount" min="0.01" 
                               value="<?php echo $selected_invoice ? number_format($selected_invoice['balance_due'], 2) : ''; ?>" 
                               required>
                        <div class="field-error" id="amount_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">Enter the amount being paid</div>
                    </div>

                    <!-- Payment Method -->
                    <div class="form-group">
                        <label for="payment_method">Payment Method <span class="required">*</span></label>
                        <select id="payment_method" name="payment_method" required>
                            <option value="">Select Method</option>
                            <?php foreach ($payment_methods as $method): ?>
                            <option value="<?php echo $method; ?>"><?php echo $method; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="field-error" id="payment_method_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Reference Number -->
                    <div class="form-group">
                        <label for="reference_number">Reference Number</label>
                        <input type="text" id="reference_number" name="reference_number" 
                               placeholder="Check number, transaction ID, etc.">
                        <div class="field-hint">Optional reference for tracking</div>
                    </div>

                    <!-- Notes -->
                    <div class="form-group full-width">
                        <label for="notes">Notes</label>
                        <textarea id="notes" name="notes" rows="2" 
                                  placeholder="Additional notes about this payment"></textarea>
                    </div>

                    <?php if (isset($errors['invoice_id']) || isset($errors['amount']) || isset($errors['payment_method'])): ?>
                    <div class="form-group full-width">
                        <div style="color: var(--error); background: var(--error-bg); padding: 10px 14px; border-radius: var(--radius-sm);">
                            <?php 
                            if (isset($errors['invoice_id'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['invoice_id']) . '</p>';
                            if (isset($errors['amount'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['amount']) . '</p>';
                            if (isset($errors['payment_method'])) echo '<p><i class="fas fa-exclamation-circle"></i> ' . htmlspecialchars($errors['payment_method']) . '</p>';
                            ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-success" id="submitBtn">
                            <span class="btn-text"><i class="fas fa-hand-holding-usd"></i> Record Payment</span>
                            <span class="spinner"></span>
                        </button>
                        <button type="reset" class="btn btn-secondary" id="resetBtn">
                            <i class="fas fa-undo"></i> Reset
                        </button>
                        <a href="dashboard.php" class="btn btn-secondary" style="text-decoration: none;">
                            <i class="fas fa-times"></i> Cancel
                        </a>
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
                        <h2>Filter Payments</h2>
                        <p class="subtitle">Search and filter payment history</p>
                    </div>
                </div>
                <a href="payments.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>

            <form method="GET" action="payments.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by payment ID, patient, or invoice..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>

                    <div class="filter-group">
                        <label for="method"><i class="fas fa-credit-card"></i> Method</label>
                        <select name="method" id="method">
                            <option value="">All Methods</option>
                            <?php foreach ($payment_methods as $method): ?>
                            <option value="<?php echo $method; ?>" <?php echo $filter_method === $method ? 'selected' : ''; ?>>
                                <?php echo $method; ?>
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

        <!-- Payments Table -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Payment History</h2>
                        <p class="subtitle">Showing <?php echo count($payments); ?> of <?php echo number_format($total_records); ?> records</p>
                    </div>
                </div>
            </div>

            <div class="table-wrapper">
                <?php if (count($payments) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>Invoice</th>
                            <th>Patient</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($payment['payment_id']); ?></span></td>
                            <td><span class="code-badge"><?php echo htmlspecialchars($payment['invoice_id']); ?></span></td>
                            <td><?php echo htmlspecialchars($payment['patient_name']); ?></td>
                            <td><strong>$<?php echo number_format($payment['amount'], 2); ?></strong></td>
                            <td><?php echo htmlspecialchars($payment['payment_method']); ?></td>
                            <td><?php echo formatDateTime($payment['payment_date']); ?></td>
                            <td>
                                <div class="actions">
                                    <a href="payments.php?view=<?php echo $payment['id']; ?>" 
                                       class="btn btn-primary btn-xs" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <button onclick="confirmDelete(<?php echo $payment['id']; ?>, '<?php echo addslashes($payment['payment_id']); ?>')" 
                                            class="btn btn-danger btn-xs" title="Delete/Reverse">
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
                    <i class="fas fa-hand-holding-usd"></i>
                    <p>No payments found matching your criteria.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="payments.php" style="color: var(--accent);">Clear filters</a> or 
                        <a href="#" onclick="document.getElementById('paymentForm').scrollIntoView({behavior:'smooth'}); return false;" 
                           style="color: var(--accent);">record a payment</a>
                    </p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                <a href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>&method=<?php echo urlencode($filter_method); ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>" 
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
                <a href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>&method=<?php echo urlencode($filter_method); ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>" 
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
        // INVOICE SELECT - AUTO FILL
        // ============================================
        document.getElementById('invoice_id').addEventListener('change', function() {
            const invoiceId = this.value;
            const patientDisplay = document.getElementById('patient_name_display');
            const balanceDisplay = document.getElementById('balance_due_display');
            const amountInput = document.getElementById('amount');

            if (!invoiceId) {
                patientDisplay.value = '';
                balanceDisplay.value = '$0.00';
                amountInput.value = '';
                return;
            }

            // Get invoice details via AJAX
            fetch(`get-invoice-details.php?id=${invoiceId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        patientDisplay.value = data.patient_name;
                        balanceDisplay.value = '$' + parseFloat(data.balance_due).toFixed(2);
                        balanceDisplay.style.color = data.balance_due > 0 ? 'var(--error)' : 'var(--good)';
                        amountInput.value = data.balance_due > 0 ? data.balance_due.toFixed(2) : '';
                        
                        // Show balance hint
                        const hint = document.querySelector('#amount + .field-hint');
                        if (hint) {
                            hint.textContent = `Balance due: $${parseFloat(data.balance_due).toFixed(2)}`;
                        }
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                });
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

        document.getElementById('invoice_id').addEventListener('change', function() {
            if (this.value) {
                clearFieldError('invoice_id');
            }
        });

        document.getElementById('amount').addEventListener('blur', function() {
            const value = parseFloat(this.value);
            if (!this.value || isNaN(value) || value <= 0) {
                showFieldError('amount', 'Please enter a valid payment amount');
            } else {
                clearFieldError('amount');
            }
        });

        document.getElementById('amount').addEventListener('input', function() {
            const value = parseFloat(this.value);
            if (!isNaN(value) && value > 0) {
                clearFieldError('amount');
            }
        });

        document.getElementById('payment_method').addEventListener('change', function() {
            if (this.value) {
                clearFieldError('payment_method');
            }
        });

        // Form submission
        document.getElementById('paymentFormSubmit').addEventListener('submit', function(e) {
            let isValid = true;
            
            const invoiceId = document.getElementById('invoice_id').value;
            const amount = parseFloat(document.getElementById('amount').value);
            const paymentMethod = document.getElementById('payment_method').value;
            
            if (!invoiceId) {
                showFieldError('invoice_id', 'Please select an invoice');
                isValid = false;
            }
            
            if (!amount || isNaN(amount) || amount <= 0) {
                showFieldError('amount', 'Please enter a valid payment amount');
                isValid = false;
            }
            
            if (!paymentMethod) {
                showFieldError('payment_method', 'Please select a payment method');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
                
                const firstError = document.querySelector('.field-error.visible');
                if (firstError) {
                    firstError.closest('.form-group').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            } else {
                const submitBtn = document.getElementById('submitBtn');
                submitBtn.disabled = true;
                submitBtn.classList.add('loading');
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
                    window.location.reload();
                }
            });
        });

        // ============================================
        // AUTO-SUBMIT FILTERS
        // ============================================
        document.getElementById('method').addEventListener('change', function() {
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
        // DELETE CONFIRMATION
        // ============================================
        function confirmDelete(id, paymentId) {
            showDialog(
                'Delete/Reverse Payment',
                `Are you sure you want to delete payment "<strong>${paymentId}</strong>"?<br><br>This will reverse the payment and update the invoice balance. This action cannot be undone.`,
                'danger',
                'Delete Payment',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    window.location.href = `payments.php?delete=${id}`;
                }
            });
        }

        // ============================================
        // SHOW SUCCESS TOAST
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
            document.getElementById('submitBtn').disabled = false;
            document.getElementById('submitBtn').classList.remove('loading');
        });
        <?php endif; ?>

        <?php if (!empty($errors) && isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Error', '<?php echo addslashes($errors['general']); ?>', 'error');
            document.getElementById('submitBtn').disabled = false;
            document.getElementById('submitBtn').classList.remove('loading');
        });
        <?php endif; ?>
    </script>
</body>
</html>