<?php
// billing/dashboard.php - Billing Dashboard with full functionality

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

// Get database connection
$pdo = getDBConnection();

// Initialize statistics
$stats = [
    // Invoice Statistics
    'total_invoices' => 0,
    'paid_invoices' => 0,
    'unpaid_invoices' => 0,
    'partial_paid_invoices' => 0,
    'overdue_invoices' => 0,
    'total_revenue' => 0,
    'total_paid_amount' => 0,
    'total_outstanding' => 0,
    'today_collection' => 0,
    
    // Monthly Statistics
    'monthly_revenue' => 0,
    'monthly_invoices' => 0,
    
    // Patient Statistics
    'total_patients' => 0,
    'patients_with_bills' => 0,
    
    // Recent Activity
    'recent_invoices' => [],
    'recent_payments' => [],
    'overdue_invoices_list' => []
];

// Create billing tables if not exists
try {
    // Invoices table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS invoices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_id VARCHAR(20) UNIQUE NOT NULL,
            patient_id INT NOT NULL,
            patient_name VARCHAR(100) NOT NULL,
            patient_phone VARCHAR(20),
            invoice_date DATE NOT NULL,
            due_date DATE NOT NULL,
            subtotal DECIMAL(10,2) DEFAULT 0,
            tax DECIMAL(10,2) DEFAULT 0,
            discount DECIMAL(10,2) DEFAULT 0,
            total_amount DECIMAL(10,2) DEFAULT 0,
            paid_amount DECIMAL(10,2) DEFAULT 0,
            status ENUM('Unpaid', 'Partial', 'Paid', 'Overdue') DEFAULT 'Unpaid',
            payment_method VARCHAR(50),
            notes TEXT,
            created_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_patient (patient_id),
            INDEX idx_status (status),
            INDEX idx_date (invoice_date),
            INDEX idx_due_date (due_date)
        )
    ");
    
    // Invoice items table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS invoice_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_id INT NOT NULL,
            item_description VARCHAR(255) NOT NULL,
            quantity INT DEFAULT 1,
            unit_price DECIMAL(10,2) DEFAULT 0,
            total_price DECIMAL(10,2) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
            INDEX idx_invoice (invoice_id)
        )
    ");
    
    // Payments table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            payment_id VARCHAR(20) UNIQUE NOT NULL,
            invoice_id INT NOT NULL,
            patient_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            payment_date DATETIME DEFAULT CURRENT_TIMESTAMP,
            payment_method ENUM('Cash', 'Card', 'Bank Transfer', 'Insurance', 'Online') NOT NULL,
            reference_number VARCHAR(100),
            notes TEXT,
            created_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
            INDEX idx_invoice (invoice_id),
            INDEX idx_patient (patient_id),
            INDEX idx_date (payment_date)
        )
    ");
} catch (PDOException $e) {
    error_log("Error creating billing tables: " . $e->getMessage());
}

// Get statistics
try {
    // Invoice statistics
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices");
    $stats['total_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Paid'");
    $stats['paid_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Unpaid'");
    $stats['unpaid_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Partial'");
    $stats['partial_paid_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Overdue' OR (due_date < CURDATE() AND status != 'Paid')");
    $stats['overdue_invoices'] = $stmt->fetch()['total'];
    
    // Revenue statistics
    $stmt = $pdo->query("SELECT SUM(total_amount) as total FROM invoices");
    $stats['total_revenue'] = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(paid_amount) as total FROM invoices");
    $stats['total_paid_amount'] = $stmt->fetch()['total'] ?? 0;
    
    $stats['total_outstanding'] = $stats['total_revenue'] - $stats['total_paid_amount'];
    
    // Today's collection
    $stmt = $pdo->query("SELECT SUM(amount) as total FROM payments WHERE DATE(payment_date) = CURDATE()");
    $stats['today_collection'] = $stmt->fetch()['total'] ?? 0;
    
    // Monthly statistics
    $stmt = $pdo->query("
        SELECT 
            SUM(total_amount) as revenue,
            COUNT(*) as invoices
        FROM invoices 
        WHERE MONTH(invoice_date) = MONTH(CURDATE()) AND YEAR(invoice_date) = YEAR(CURDATE())
    ");
    $monthly = $stmt->fetch();
    $stats['monthly_revenue'] = $monthly['revenue'] ?? 0;
    $stats['monthly_invoices'] = $monthly['invoices'] ?? 0;
    
    // Patient statistics
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients");
    $stats['total_patients'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(DISTINCT patient_id) as total FROM invoices");
    $stats['patients_with_bills'] = $stmt->fetch()['total'];
    
    // Recent invoices
    $stmt = $pdo->query("
        SELECT invoice_id, patient_name, total_amount, paid_amount, status, invoice_date 
        FROM invoices 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $stats['recent_invoices'] = $stmt->fetchAll();
    
    // Recent payments
    $stmt = $pdo->query("
        SELECT p.*, inv.invoice_id, inv.patient_name 
        FROM payments p
        JOIN invoices inv ON p.invoice_id = inv.id
        ORDER BY p.created_at DESC 
        LIMIT 10
    ");
    $stats['recent_payments'] = $stmt->fetchAll();
    
    // Overdue invoices
    $stmt = $pdo->query("
        SELECT invoice_id, patient_name, total_amount, due_date, DATEDIFF(CURDATE(), due_date) as days_overdue
        FROM invoices 
        WHERE status != 'Paid' AND due_date < CURDATE()
        ORDER BY due_date ASC
        LIMIT 10
    ");
    $stats['overdue_invoices_list'] = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching billing stats: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing Dashboard - Carepoint HMS</title>
    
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
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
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

        .stat-card .sub-text {
            font-size: 11px;
            color: var(--ink-faint);
            margin-top: 2px;
        }

        .stat-card .amount {
            font-family: var(--font-display);
            font-size: 22px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .chart-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 24px;
        }

        .chart-box {
            background: var(--card);
            border-radius: var(--radius-md);
            padding: 20px 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .chart-box h3 {
            font-family: var(--font-display);
            font-weight: 700;
            color: var(--navy-900);
            font-size: 16px;
            margin-bottom: 16px;
        }

        .chart-box h3 i {
            color: var(--accent);
            margin-right: 8px;
        }

        .chart-container {
            position: relative;
            height: 220px;
        }

        .chart-container-tall {
            position: relative;
            height: 300px;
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
        .status-badge.overdue { background: #dc3545; color: white; }

        .action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
        }

        .action-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            background: var(--navy-900);
            color: white;
            padding: 14px 20px;
            border-radius: var(--radius-sm);
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            transition: background 0.2s, transform 0.1s;
            border: none;
            cursor: pointer;
        }

        .action-btn:hover {
            transform: translateY(-2px);
        }

        .action-btn i { font-size: 16px; }
        .action-btn.green { background: var(--accent-dark); }
        .action-btn.green:hover { background: var(--accent); }
        .action-btn.blue { background: #2a5c9a; }
        .action-btn.blue:hover { background: #1e4a7a; }
        .action-btn.purple { background: #7c4fa3; }
        .action-btn.purple:hover { background: #6a3f8a; }
        .action-btn.orange { background: #c97a2e; }
        .action-btn.orange:hover { background: #b06a26; }
        .action-btn.red { background: #dc3545; }
        .action-btn.red:hover { background: #c82333; }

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

        @media (max-width: 992px) {
            .chart-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .card { padding: 16px 18px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .dialog-buttons { flex-direction: column; }
            .action-grid { grid-template-columns: 1fr; }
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
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- Welcome Card -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-hand-wave"></i>
                    <div>
                        <h2>Welcome, <?php echo htmlspecialchars($billing_name); ?>!</h2>
                        <p class="subtitle">
                            <i class="fas fa-id-card"></i> <?php echo htmlspecialchars($billing_id); ?> · 
                            <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($billing_email); ?>
                        </p>
                    </div>
                </div>
                <div>
                    <span class="status-badge" style="background: var(--accent-soft); color: var(--accent-dark); padding: 6px 16px;">
                        <i class="fas fa-circle" style="color: var(--good); font-size: 10px;"></i> Online
                    </span>
                    <span style="font-size: 13px; color: var(--ink-faint); margin-left: 12px;">
                        <i class="fas fa-clock"></i> <?php echo formatDateTime('now'); ?>
                    </span>
                </div>
            </div>
            <div style="display: flex; gap: 20px; flex-wrap: wrap; margin-top: 4px;">
                <span style="font-size: 14px; color: var(--ink-soft);">
                    <i class="fas fa-file-invoice"></i> Total Invoices: <strong><?php echo number_format($stats['total_invoices']); ?></strong>
                </span>
                <span style="font-size: 14px; color: var(--ink-soft);">
                    <i class="fas fa-clock"></i> System Time: <?php echo formatDateTime('now'); ?> 
                    (<?php echo $settings['timezone'] ?? 'UTC'; ?>)
                </span>
                <span style="font-size: 14px; color: var(--ink-soft);">
                    <i class="fas fa-dollar-sign"></i> Today's Collection: <strong>$<?php echo number_format($stats['today_collection'], 2); ?></strong>
                </span>
            </div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-file-invoice"></i> Total Invoices</h3>
                    <i class="fas fa-file-invoice" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_invoices']); ?></div>
                <div class="sub-text"><?php echo number_format($stats['monthly_invoices']); ?> this month</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-check-circle"></i> Paid</h3>
                    <i class="fas fa-check-circle" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['paid_invoices']); ?></div>
                <div class="sub-text"><?php echo $stats['total_invoices'] > 0 ? round(($stats['paid_invoices'] / $stats['total_invoices']) * 100, 1) : 0; ?>% of total</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Unpaid</h3>
                    <i class="fas fa-clock" style="color: var(--warning);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['unpaid_invoices']); ?></div>
                <div class="sub-text"><?php echo number_format($stats['partial_paid_invoices']); ?> partial</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Overdue</h3>
                    <i class="fas fa-exclamation-triangle" style="color: var(--error);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['overdue_invoices']); ?></div>
                <div class="sub-text">Need immediate attention</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-dollar-sign"></i> Revenue</h3>
                    <i class="fas fa-dollar-sign" style="color: #7c4fa3;"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['total_revenue'], 2); ?></div>
                <div class="sub-text">$<?php echo number_format($stats['monthly_revenue'], 2); ?> this month</div>
            </div>

            <div class="stat-card" style="border-left-color: #c97a2e;">
                <div class="stat-header">
                    <h3><i class="fas fa-hand-holding-usd"></i> Outstanding</h3>
                    <i class="fas fa-hand-holding-usd" style="color: #c97a2e;"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['total_outstanding'], 2); ?></div>
                <div class="sub-text">Pending collection</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-bolt"></i>
                    <div>
                        <h2>Quick Actions</h2>
                        <p class="subtitle">Common billing tasks</p>
                    </div>
                </div>
            </div>
            <div class="action-grid">
                <a href="create-invoice.php" class="action-btn green">
                    <i class="fas fa-file-invoice"></i> Create Invoice
                </a>
                <a href="invoices.php" class="action-btn blue">
                    <i class="fas fa-list"></i> View Invoices
                </a>
                <a href="payments.php" class="action-btn purple">
                    <i class="fas fa-hand-holding-usd"></i> Record Payment
                </a>
                <a href="patients.php" class="action-btn orange">
                    <i class="fas fa-users"></i> Patient Accounts
                </a>
                <a href="reports.php" class="action-btn red">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
                <a href="settings.php" class="action-btn">
                    <i class="fas fa-cog"></i> Settings
                </a>
            </div>
        </div>

        <!-- Recent Invoices & Overdue Invoices -->
        <div class="chart-grid">
            <!-- Recent Invoices -->
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-file-invoice"></i>
                        <div>
                            <h2>Recent Invoices</h2>
                            <p class="subtitle">Latest 10 invoices</p>
                        </div>
                    </div>
                    <a href="invoices.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-right"></i> View All
                    </a>
                </div>
                <div class="table-wrapper">
                    <?php if (count($stats['recent_invoices']) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Invoice ID</th>
                                <th>Patient</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats['recent_invoices'] as $invoice): ?>
                            <tr>
                                <td><span class="code-badge"><?php echo htmlspecialchars($invoice['invoice_id']); ?></span></td>
                                <td><?php echo htmlspecialchars($invoice['patient_name']); ?></td>
                                <td>$<?php echo number_format($invoice['total_amount'], 2); ?></td>
                                <td>
                                    <span class="status-badge <?php echo strtolower($invoice['status']); ?>">
                                        <?php echo htmlspecialchars($invoice['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo formatDate($invoice['invoice_date']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-file-invoice"></i>
                        <p>No invoices found.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Overdue Invoices -->
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-exclamation-triangle"></i>
                        <div>
                            <h2>Overdue Invoices</h2>
                            <p class="subtitle">Invoices past due date</p>
                        </div>
                    </div>
                    <a href="invoices.php?status=overdue" class="btn btn-danger btn-sm">
                        <i class="fas fa-arrow-right"></i> View All
                    </a>
                </div>
                <div class="table-wrapper">
                    <?php if (count($stats['overdue_invoices_list']) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Patient</th>
                                <th>Amount</th>
                                <th>Days Overdue</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats['overdue_invoices_list'] as $invoice): ?>
                            <tr>
                                <td><span class="code-badge"><?php echo htmlspecialchars($invoice['invoice_id']); ?></span></td>
                                <td><?php echo htmlspecialchars($invoice['patient_name']); ?></td>
                                <td>$<?php echo number_format($invoice['total_amount'], 2); ?></td>
                                <td style="color: var(--error); font-weight: 700;">
                                    <?php echo $invoice['days_overdue']; ?> days
                                </td>
                                <td>
                                    <a href="payments.php?invoice=<?php echo $invoice['invoice_id']; ?>" class="btn btn-success btn-xs">
                                        <i class="fas fa-hand-holding-usd"></i> Collect
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-check-circle"></i>
                        <p>No overdue invoices. Great job!</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Payments -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-hand-holding-usd"></i>
                    <div>
                        <h2>Recent Payments</h2>
                        <p class="subtitle">Latest payment transactions</p>
                    </div>
                </div>
                <a href="payments.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-arrow-right"></i> View All
                </a>
            </div>
            <div class="table-wrapper">
                <?php if (count($stats['recent_payments']) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Payment ID</th>
                            <th>Invoice</th>
                            <th>Patient</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats['recent_payments'] as $payment): ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($payment['payment_id']); ?></span></td>
                            <td><?php echo htmlspecialchars($payment['invoice_id']); ?></td>
                            <td><?php echo htmlspecialchars($payment['patient_name']); ?></td>
                            <td><strong>$<?php echo number_format($payment['amount'], 2); ?></strong></td>
                            <td><?php echo htmlspecialchars($payment['payment_method']); ?></td>
                            <td><?php echo formatDateTime($payment['payment_date']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-hand-holding-usd"></i>
                    <p>No payments recorded yet.</p>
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
        // WELCOME TOAST
        // ============================================
        window.addEventListener('DOMContentLoaded', function() {
            const name = '<?php echo htmlspecialchars($billing_name); ?>';
            const overdue = <?php echo $stats['overdue_invoices']; ?>;
            showToast('Welcome Billing Officer', `Welcome back, ${name}! You have ${overdue} overdue invoice${overdue !== 1 ? 's' : ''} that need attention.`, 'success', 4000);
        });
    </script>
</body>
</html>