<?php
// billing/reports.php - Complete Billing Reports with Charts and Analytics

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

// Initialize statistics
$stats = [
    // Revenue Statistics
    'total_revenue' => 0,
    'total_paid' => 0,
    'total_outstanding' => 0,
    'monthly_revenue' => 0,
    'weekly_revenue' => 0,
    'daily_revenue' => 0,
    
    // Invoice Statistics
    'total_invoices' => 0,
    'paid_invoices' => 0,
    'unpaid_invoices' => 0,
    'partial_invoices' => 0,
    'overdue_invoices' => 0,
    
    // Payment Method Statistics
    'cash_payments' => 0,
    'card_payments' => 0,
    'bank_transfer_payments' => 0,
    'insurance_payments' => 0,
    'online_payments' => 0,
    
    // Trends
    'daily_trend' => [],
    'weekly_trend' => [],
    'monthly_trend' => [],
    'yearly_trend' => [],
    
    // Top Patients
    'top_patients' => [],
    
    // Status Distribution
    'status_distribution' => [],
    
    // Payment Method Distribution
    'method_distribution' => [],
    
    // Monthly Overview
    'monthly_overview' => []
];

// Fetch all statistics
try {
    // ===== REVENUE STATISTICS =====
    $stmt = $pdo->query("SELECT SUM(total_amount) as total FROM invoices");
    $stats['total_revenue'] = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(paid_amount) as total FROM invoices");
    $stats['total_paid'] = $stmt->fetch()['total'] ?? 0;
    
    $stats['total_outstanding'] = $stats['total_revenue'] - $stats['total_paid'];
    
    // Monthly revenue
    $stmt = $pdo->query("
        SELECT SUM(total_amount) as total 
        FROM invoices 
        WHERE MONTH(invoice_date) = MONTH(CURDATE()) AND YEAR(invoice_date) = YEAR(CURDATE())
    ");
    $stats['monthly_revenue'] = $stmt->fetch()['total'] ?? 0;
    
    // Weekly revenue
    $stmt = $pdo->query("
        SELECT SUM(total_amount) as total 
        FROM invoices 
        WHERE YEARWEEK(invoice_date) = YEARWEEK(CURDATE())
    ");
    $stats['weekly_revenue'] = $stmt->fetch()['total'] ?? 0;
    
    // Daily revenue
    $stmt = $pdo->query("
        SELECT SUM(total_amount) as total 
        FROM invoices 
        WHERE DATE(invoice_date) = CURDATE()
    ");
    $stats['daily_revenue'] = $stmt->fetch()['total'] ?? 0;
    
    // ===== INVOICE STATISTICS =====
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices");
    $stats['total_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Paid'");
    $stats['paid_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Unpaid'");
    $stats['unpaid_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Partial'");
    $stats['partial_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE status = 'Overdue'");
    $stats['overdue_invoices'] = $stmt->fetch()['total'];
    
    // ===== PAYMENT METHOD STATISTICS =====
    $stmt = $pdo->query("SELECT SUM(amount) as total FROM payments WHERE payment_method = 'Cash'");
    $stats['cash_payments'] = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(amount) as total FROM payments WHERE payment_method = 'Card'");
    $stats['card_payments'] = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(amount) as total FROM payments WHERE payment_method = 'Bank Transfer'");
    $stats['bank_transfer_payments'] = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(amount) as total FROM payments WHERE payment_method = 'Insurance'");
    $stats['insurance_payments'] = $stmt->fetch()['total'] ?? 0;
    
    $stmt = $pdo->query("SELECT SUM(amount) as total FROM payments WHERE payment_method = 'Online'");
    $stats['online_payments'] = $stmt->fetch()['total'] ?? 0;
    
    // ===== DAILY TREND (Last 30 days) =====
    $stmt = $pdo->query("
        SELECT 
            DATE(invoice_date) as date,
            COUNT(*) as count,
            SUM(total_amount) as revenue,
            SUM(paid_amount) as paid,
            SUM(total_amount - paid_amount) as outstanding
        FROM invoices 
        WHERE invoice_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY DATE(invoice_date)
        ORDER BY date ASC
    ");
    $stats['daily_trend'] = $stmt->fetchAll();
    
    // ===== WEEKLY TREND (Last 12 weeks) =====
    $stmt = $pdo->query("
        SELECT 
            YEARWEEK(invoice_date) as week,
            DATE_MIN(invoice_date) as week_start,
            COUNT(*) as count,
            SUM(total_amount) as revenue
        FROM invoices 
        WHERE invoice_date >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK)
        GROUP BY YEARWEEK(invoice_date)
        ORDER BY week ASC
    ");
    $stats['weekly_trend'] = $stmt->fetchAll();
    
    // ===== MONTHLY TREND (Last 12 months) =====
    $stmt = $pdo->query("
        SELECT 
            DATE_FORMAT(invoice_date, '%Y-%m') as month,
            COUNT(*) as count,
            SUM(total_amount) as revenue,
            SUM(paid_amount) as paid,
            SUM(total_amount - paid_amount) as outstanding
        FROM invoices 
        WHERE invoice_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        GROUP BY DATE_FORMAT(invoice_date, '%Y-%m')
        ORDER BY month ASC
    ");
    $stats['monthly_trend'] = $stmt->fetchAll();
    
    // ===== YEARLY TREND =====
    $stmt = $pdo->query("
        SELECT 
            YEAR(invoice_date) as year,
            COUNT(*) as count,
            SUM(total_amount) as revenue,
            SUM(paid_amount) as paid
        FROM invoices 
        GROUP BY YEAR(invoice_date)
        ORDER BY year ASC
    ");
    $stats['yearly_trend'] = $stmt->fetchAll();
    
    // ===== TOP PATIENTS =====
    $stmt = $pdo->query("
        SELECT 
            patient_name,
            COUNT(*) as invoice_count,
            SUM(total_amount) as total_billed,
            SUM(paid_amount) as total_paid,
            SUM(total_amount - paid_amount) as outstanding
        FROM invoices 
        GROUP BY patient_name
        ORDER BY total_billed DESC
        LIMIT 10
    ");
    $stats['top_patients'] = $stmt->fetchAll();
    
    // ===== STATUS DISTRIBUTION =====
    $stats['status_distribution'] = [
        ['status' => 'Paid', 'count' => $stats['paid_invoices']],
        ['status' => 'Unpaid', 'count' => $stats['unpaid_invoices']],
        ['status' => 'Partial', 'count' => $stats['partial_invoices']],
        ['status' => 'Overdue', 'count' => $stats['overdue_invoices']]
    ];
    
    // ===== PAYMENT METHOD DISTRIBUTION =====
    $stats['method_distribution'] = [
        ['method' => 'Cash', 'amount' => $stats['cash_payments']],
        ['method' => 'Card', 'amount' => $stats['card_payments']],
        ['method' => 'Bank Transfer', 'amount' => $stats['bank_transfer_payments']],
        ['method' => 'Insurance', 'amount' => $stats['insurance_payments']],
        ['method' => 'Online', 'amount' => $stats['online_payments']]
    ];
    
    // ===== MONTHLY OVERVIEW =====
    $months = [];
    for ($i = 0; $i < 6; $i++) {
        $month = date('Y-m', strtotime("-$i months"));
        $months[] = $month;
    }
    $months = array_reverse($months);
    
    foreach ($months as $month) {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as invoices,
                SUM(total_amount) as revenue,
                SUM(paid_amount) as paid,
                SUM(total_amount - paid_amount) as outstanding
            FROM invoices 
            WHERE DATE_FORMAT(invoice_date, '%Y-%m') = ?
        ");
        $stmt->execute([$month]);
        $data = $stmt->fetch();
        $stats['monthly_overview'][] = [
            'month' => $month,
            'month_label' => date('M Y', strtotime($month . '-01')),
            'invoices' => $data['invoices'] ?? 0,
            'revenue' => $data['revenue'] ?? 0,
            'paid' => $data['paid'] ?? 0,
            'outstanding' => $data['outstanding'] ?? 0
        ];
    }
    
} catch (PDOException $e) {
    error_log("Error fetching report data: " . $e->getMessage());
}

// Calculate collection rate
$collection_rate = $stats['total_revenue'] > 0 
    ? round(($stats['total_paid'] / $stats['total_revenue']) * 100, 1) 
    : 0;

// Get date range for report
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Billing Reports - Carepoint HMS</title>
    
    <link rel="icon" type="image/x-icon" href="../favicon.ico">
    <link rel="shortcut icon" href="../favicon.ico">
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

        .btn-primary { background: var(--accent-dark); color: #fff; }
        .btn-primary:hover { background: var(--accent); }
        .btn-secondary { background: #5c6770; color: #fff; }
        .btn-secondary:hover { background: #4a545c; }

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
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- Page Title -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-chart-pie"></i>
                    <div>
                        <h2>Billing Reports & Analytics</h2>
                        <p class="subtitle">Comprehensive financial insights and analytics</p>
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" onclick="window.location.reload()">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
            </div>
        </div>

        <!-- Summary Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-file-invoice"></i> Total Invoices</h3>
                    <i class="fas fa-file-invoice" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_invoices']); ?></div>
                <div class="sub-text">All time</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-dollar-sign"></i> Total Revenue</h3>
                    <i class="fas fa-dollar-sign" style="color: var(--good);"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['total_revenue'], 2); ?></div>
                <div class="sub-text">All invoices</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--accent);">
                <div class="stat-header">
                    <h3><i class="fas fa-hand-holding-usd"></i> Total Collected</h3>
                    <i class="fas fa-hand-holding-usd" style="color: var(--accent);"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['total_paid'], 2); ?></div>
                <div class="sub-text"><?php echo $collection_rate; ?>% collection rate</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Outstanding</h3>
                    <i class="fas fa-exclamation-triangle" style="color: var(--error);"></i>
                </div>
                <div class="amount" style="color: var(--error);">$<?php echo number_format($stats['total_outstanding'], 2); ?></div>
                <div class="sub-text">Pending collection</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> This Month</h3>
                    <i class="fas fa-calendar-alt" style="color: #7c4fa3;"></i>
                </div>
                <div class="amount">$<?php echo number_format($stats['monthly_revenue'], 2); ?></div>
                <div class="sub-text">Current month revenue</div>
            </div>
        </div>

        <!-- Charts Row 1 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-line"></i> Revenue Trend (Last 30 Days)</h3>
                <div class="chart-container-tall">
                    <canvas id="revenueTrendChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-doughnut"></i> Invoice Status Distribution</h3>
                <div class="chart-container-tall">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Charts Row 2 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-bar"></i> Monthly Revenue (Last 6 Months)</h3>
                <div class="chart-container">
                    <canvas id="monthlyChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-pie"></i> Payment Methods</h3>
                <div class="chart-container">
                    <canvas id="methodChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Charts Row 3 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-bar"></i> Weekly Revenue Trend</h3>
                <div class="chart-container">
                    <canvas id="weeklyChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-line"></i> Yearly Revenue</h3>
                <div class="chart-container">
                    <canvas id="yearlyChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Patients -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-user-cog"></i>
                    <div>
                        <h2>Top Patients by Revenue</h2>
                        <p class="subtitle">Highest billing patients</p>
                    </div>
                </div>
                <a href="patients.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-arrow-right"></i> View All Patients
                </a>
            </div>
            <div class="table-wrapper">
                <?php if (count($stats['top_patients']) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Patient Name</th>
                            <th>Invoices</th>
                            <th>Total Billed</th>
                            <th>Total Paid</th>
                            <th>Outstanding</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $counter = 1; foreach ($stats['top_patients'] as $patient): ?>
                        <tr>
                            <td><?php echo $counter++; ?></td>
                            <td><strong><?php echo htmlspecialchars($patient['patient_name']); ?></strong></td>
                            <td><?php echo $patient['invoice_count']; ?></td>
                            <td>$<?php echo number_format($patient['total_billed'], 2); ?></td>
                            <td>$<?php echo number_format($patient['total_paid'], 2); ?></td>
                            <td style="color: <?php echo $patient['outstanding'] > 0 ? 'var(--error)' : 'var(--good)'; ?>; font-weight: 700;">
                                $<?php echo number_format($patient['outstanding'], 2); ?>
                            </td>
                            <td>
                                <a href="patients.php?view=<?php echo $patient['patient_name']; ?>" class="btn btn-primary btn-xs">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-user-cog"></i>
                    <p>No patient data available.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Monthly Overview -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-calendar-alt"></i>
                    <div>
                        <h2>Monthly Overview</h2>
                        <p class="subtitle">Last 6 months performance</p>
                    </div>
                </div>
            </div>
            <div class="table-wrapper">
                <?php if (count($stats['monthly_overview']) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th>Invoices</th>
                            <th>Revenue</th>
                            <th>Collected</th>
                            <th>Outstanding</th>
                            <th>Collection Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats['monthly_overview'] as $month): 
                            $rate = $month['revenue'] > 0 ? round(($month['paid'] / $month['revenue']) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td><strong><?php echo $month['month_label']; ?></strong></td>
                            <td><?php echo $month['invoices']; ?></td>
                            <td>$<?php echo number_format($month['revenue'], 2); ?></td>
                            <td>$<?php echo number_format($month['paid'], 2); ?></td>
                            <td style="color: <?php echo $month['outstanding'] > 0 ? 'var(--error)' : 'var(--good)'; ?>;">
                                $<?php echo number_format($month['outstanding'], 2); ?>
                            </td>
                            <td>
                                <span class="status-badge" style="background: <?php echo $rate >= 80 ? '#d4edda' : ($rate >= 50 ? '#fff3cd' : '#f8d7da'); ?>; color: <?php echo $rate >= 80 ? '#155724' : ($rate >= 50 ? '#856404' : '#721c24'); ?>;">
                                    <?php echo $rate; ?>%
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-alt"></i>
                    <p>No monthly data available.</p>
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
        // CHARTS
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            // ===== 1. Revenue Trend Chart =====
            const trendData = <?php 
                $labels = [];
                $revenue = [];
                $paid = [];
                $outstanding = [];
                foreach ($stats['daily_trend'] as $day) {
                    $labels[] = date('M d', strtotime($day['date']));
                    $revenue[] = $day['revenue'];
                    $paid[] = $day['paid'];
                    $outstanding[] = $day['outstanding'];
                }
                echo json_encode(['labels' => $labels, 'revenue' => $revenue, 'paid' => $paid, 'outstanding' => $outstanding]);
            ?>;
            
            if (trendData.labels.length > 0) {
                new Chart(document.getElementById('revenueTrendChart'), {
                    type: 'line',
                    data: {
                        labels: trendData.labels,
                        datasets: [
                            {
                                label: 'Revenue',
                                data: trendData.revenue,
                                borderColor: '#0e7c7b',
                                backgroundColor: 'rgba(14, 124, 123, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#0e7c7b'
                            },
                            {
                                label: 'Collected',
                                data: trendData.paid,
                                borderColor: '#2f9e64',
                                backgroundColor: 'rgba(47, 158, 100, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#2f9e64'
                            },
                            {
                                label: 'Outstanding',
                                data: trendData.outstanding,
                                borderColor: '#dc3545',
                                backgroundColor: 'rgba(220, 53, 69, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#dc3545'
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                                labels: { usePointStyle: true, pointStyle: 'circle', padding: 10 }
                            }
                        },
                        scales: {
                            y: { beginAtZero: true },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }

            // ===== 2. Status Distribution Chart =====
            const statusData = <?php 
                $labels = [];
                $data = [];
                $colors = [];
                foreach ($stats['status_distribution'] as $status) {
                    if ($status['count'] > 0) {
                        $labels[] = $status['status'];
                        $data[] = $status['count'];
                        $colors[] = $status['status'] === 'Paid' ? '#2f9e64' : 
                                    ($status['status'] === 'Unpaid' ? '#dc3545' : 
                                    ($status['status'] === 'Partial' ? '#f0ad4e' : '#dc3545'));
                    }
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => $colors]);
            ?>;
            
            if (statusData.labels.length > 0) {
                new Chart(document.getElementById('statusChart'), {
                    type: 'doughnut',
                    data: {
                        labels: statusData.labels,
                        datasets: [{
                            data: statusData.data,
                            backgroundColor: statusData.colors,
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { padding: 12, usePointStyle: true, pointStyle: 'circle' }
                            }
                        }
                    }
                });
            }

            // ===== 3. Monthly Revenue Chart =====
            const monthlyData = <?php 
                $labels = [];
                $revenue = [];
                $paid = [];
                $outstanding = [];
                foreach ($stats['monthly_overview'] as $month) {
                    $labels[] = $month['month_label'];
                    $revenue[] = $month['revenue'];
                    $paid[] = $month['paid'];
                    $outstanding[] = $month['outstanding'];
                }
                echo json_encode(['labels' => $labels, 'revenue' => $revenue, 'paid' => $paid, 'outstanding' => $outstanding]);
            ?>;
            
            if (monthlyData.labels.length > 0) {
                new Chart(document.getElementById('monthlyChart'), {
                    type: 'bar',
                    data: {
                        labels: monthlyData.labels,
                        datasets: [
                            {
                                label: 'Revenue',
                                data: monthlyData.revenue,
                                backgroundColor: 'rgba(14, 124, 123, 0.7)',
                                borderColor: '#0e7c7b',
                                borderWidth: 1,
                                borderRadius: 4
                            },
                            {
                                label: 'Collected',
                                data: monthlyData.paid,
                                backgroundColor: 'rgba(47, 158, 100, 0.7)',
                                borderColor: '#2f9e64',
                                borderWidth: 1,
                                borderRadius: 4
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                                labels: { usePointStyle: true, pointStyle: 'rect', padding: 10 }
                            }
                        },
                        scales: {
                            y: { beginAtZero: true },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }

            // ===== 4. Payment Methods Chart =====
            const methodData = <?php 
                $labels = [];
                $data = [];
                $colors = ['#2f9e64', '#0e7c7b', '#7c4fa3', '#c97a2e', '#17a2b8'];
                foreach ($stats['method_distribution'] as $method) {
                    if ($method['amount'] > 0) {
                        $labels[] = $method['method'];
                        $data[] = $method['amount'];
                    }
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => array_slice($colors, 0, count($labels))]);
            ?>;
            
            if (methodData.labels.length > 0) {
                new Chart(document.getElementById('methodChart'), {
                    type: 'pie',
                    data: {
                        labels: methodData.labels,
                        datasets: [{
                            data: methodData.data,
                            backgroundColor: methodData.colors,
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { padding: 10, usePointStyle: true, pointStyle: 'circle' }
                            }
                        }
                    }
                });
            }

            // ===== 5. Weekly Revenue Chart =====
            const weeklyData = <?php 
                $labels = [];
                $revenue = [];
                foreach ($stats['weekly_trend'] as $week) {
                    $labels[] = 'Week ' . substr($week['week'], 4);
                    $revenue[] = $week['revenue'];
                }
                echo json_encode(['labels' => $labels, 'revenue' => $revenue]);
            ?>;
            
            if (weeklyData.labels.length > 0) {
                new Chart(document.getElementById('weeklyChart'), {
                    type: 'bar',
                    data: {
                        labels: weeklyData.labels,
                        datasets: [{
                            label: 'Revenue',
                            data: weeklyData.revenue,
                            backgroundColor: 'rgba(14, 124, 123, 0.7)',
                            borderColor: '#0e7c7b',
                            borderWidth: 1,
                            borderRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false }
                        },
                        scales: {
                            y: { beginAtZero: true },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }

            // ===== 6. Yearly Revenue Chart =====
            const yearlyData = <?php 
                $labels = [];
                $revenue = [];
                $paid = [];
                foreach ($stats['yearly_trend'] as $year) {
                    $labels[] = $year['year'];
                    $revenue[] = $year['revenue'];
                    $paid[] = $year['paid'];
                }
                echo json_encode(['labels' => $labels, 'revenue' => $revenue, 'paid' => $paid]);
            ?>;
            
            if (yearlyData.labels.length > 0) {
                new Chart(document.getElementById('yearlyChart'), {
                    type: 'line',
                    data: {
                        labels: yearlyData.labels,
                        datasets: [
                            {
                                label: 'Revenue',
                                data: yearlyData.revenue,
                                borderColor: '#0e7c7b',
                                backgroundColor: 'rgba(14, 124, 123, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 4,
                                pointBackgroundColor: '#0e7c7b'
                            },
                            {
                                label: 'Collected',
                                data: yearlyData.paid,
                                borderColor: '#2f9e64',
                                backgroundColor: 'rgba(47, 158, 100, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 4,
                                pointBackgroundColor: '#2f9e64'
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                                labels: { usePointStyle: true, pointStyle: 'circle', padding: 10 }
                            }
                        },
                        scales: {
                            y: { beginAtZero: true },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }

            // Welcome toast
            showToast('Reports Loaded', 'All billing reports have been loaded successfully.', 'success', 3000);
        });
    </script>
</body>
</html>