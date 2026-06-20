<?php
// pharmacist/reports.php - Complete Pharmacy Reports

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
$reports = [];
$errors = [];
$success = false;
$success_message = '';
$report_type = isset($_GET['type']) ? $_GET['type'] : 'overview';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

// =============================================
// FETCH REPORT DATA
// =============================================

// 1. Inventory Summary
$inventory_summary = [
    'total_items' => 0,
    'total_quantity' => 0,
    'low_stock_items' => 0,
    'expiring_items' => 0,
    'total_value' => 0,
    'categories' => []
];

try {
    // Total items
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM pharmacy_inventory WHERE status = 'Active'");
    $inventory_summary['total_items'] = $stmt->fetch()['total'];
    
    // Total quantity
    $stmt = $pdo->query("SELECT SUM(quantity) as total FROM pharmacy_inventory WHERE status = 'Active'");
    $inventory_summary['total_quantity'] = $stmt->fetch()['total'] ?? 0;
    
    // Low stock items
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM pharmacy_inventory WHERE status = 'Active' AND quantity <= reorder_level");
    $inventory_summary['low_stock_items'] = $stmt->fetch()['total'];
    
    // Expiring items
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM pharmacy_inventory 
        WHERE status = 'Active' AND expiry_date IS NOT NULL 
        AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ");
    $inventory_summary['expiring_items'] = $stmt->fetch()['total'];
    
    // Total value
    $stmt = $pdo->query("SELECT SUM(quantity * unit_price) as total FROM pharmacy_inventory WHERE status = 'Active'");
    $inventory_summary['total_value'] = $stmt->fetch()['total'] ?? 0;
    
    // Categories breakdown
    $stmt = $pdo->query("
        SELECT category, COUNT(*) as count, SUM(quantity) as quantity 
        FROM pharmacy_inventory 
        WHERE status = 'Active' 
        GROUP BY category 
        ORDER BY count DESC
    ");
    $inventory_summary['categories'] = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching inventory summary: " . $e->getMessage());
}

// 2. Prescription Statistics
$prescription_stats = [
    'total' => 0,
    'pending' => 0,
    'dispensed' => 0,
    'cancelled' => 0,
    'daily' => [],
    'by_doctor' => [],
    'by_medication' => []
];

try {
    // Total prescriptions
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM prescriptions");
    $prescription_stats['total'] = $stmt->fetch()['total'];
    
    // Pending
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM prescriptions p
        LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
        WHERE pf.id IS NULL OR pf.status = 'Pending'
    ");
    $prescription_stats['pending'] = $stmt->fetch()['total'];
    
    // Dispensed
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM prescription_fulfillment WHERE status = 'Dispensed'");
    $prescription_stats['dispensed'] = $stmt->fetch()['total'];
    
    // Cancelled
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM prescription_fulfillment WHERE status = 'Cancelled'");
    $prescription_stats['cancelled'] = $stmt->fetch()['total'];
    
    // Daily prescription trend (last 30 days)
    $stmt = $pdo->query("
        SELECT 
            DATE(p.created_at) as date,
            COUNT(*) as total,
            COUNT(CASE WHEN pf.status = 'Dispensed' THEN 1 END) as dispensed
        FROM prescriptions p
        LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
        WHERE p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY DATE(p.created_at)
        ORDER BY date ASC
    ");
    $prescription_stats['daily'] = $stmt->fetchAll();
    
    // By doctor
    $stmt = $pdo->query("
        SELECT 
            u.full_name as doctor_name,
            COUNT(p.id) as total,
            COUNT(CASE WHEN pf.status = 'Dispensed' THEN 1 END) as dispensed
        FROM prescriptions p
        JOIN users u ON p.doctor_id = u.id
        LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
        GROUP BY u.id, u.full_name
        ORDER BY total DESC
        LIMIT 10
    ");
    $prescription_stats['by_doctor'] = $stmt->fetchAll();
    
    // By medication (most prescribed)
    $stmt = $pdo->query("
        SELECT 
            pi.medication_name,
            COUNT(pi.id) as count
        FROM prescription_items pi
        JOIN prescriptions p ON pi.prescription_id = p.id
        GROUP BY pi.medication_name
        ORDER BY count DESC
        LIMIT 10
    ");
    $prescription_stats['by_medication'] = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching prescription stats: " . $e->getMessage());
}

// 3. Inventory Movement (if we had a movement log table, we'd use it)
$inventory_movement = [
    'top_selling' => [],
    'low_stock' => [],
    'expiring_soon' => []
];

try {
    // Top selling medications (based on prescription frequency)
    $stmt = $pdo->query("
        SELECT 
            pi.medication_name,
            COUNT(pi.id) as prescription_count
        FROM prescription_items pi
        GROUP BY pi.medication_name
        ORDER BY prescription_count DESC
        LIMIT 10
    ");
    $inventory_movement['top_selling'] = $stmt->fetchAll();
    
    // Low stock items
    $stmt = $pdo->query("
        SELECT medication_name, quantity, reorder_level 
        FROM pharmacy_inventory 
        WHERE status = 'Active' AND quantity <= reorder_level
        ORDER BY (quantity / reorder_level) ASC
    ");
    $inventory_movement['low_stock'] = $stmt->fetchAll();
    
    // Expiring soon
    $stmt = $pdo->query("
        SELECT medication_name, expiry_date, quantity 
        FROM pharmacy_inventory 
        WHERE status = 'Active' AND expiry_date IS NOT NULL 
        AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        ORDER BY expiry_date ASC
    ");
    $inventory_movement['expiring_soon'] = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching inventory movement: " . $e->getMessage());
}

// 4. Financial Summary
$financial_summary = [
    'total_revenue' => 0,
    'total_cost' => 0,
    'profit_margin' => 0,
    'avg_price' => 0
];

try {
    // Total revenue (based on selling price * quantity for dispensed items)
    $stmt = $pdo->query("
        SELECT 
            SUM(pi.quantity * inv.selling_price) as revenue,
            SUM(pi.quantity * inv.unit_price) as cost
        FROM prescription_items pi
        JOIN pharmacy_inventory inv ON inv.medication_name = pi.medication_name
        JOIN prescriptions p ON pi.prescription_id = p.id
        JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
        WHERE pf.status = 'Dispensed'
    ");
    $financial = $stmt->fetch();
    $financial_summary['total_revenue'] = $financial['revenue'] ?? 0;
    $financial_summary['total_cost'] = $financial['cost'] ?? 0;
    $financial_summary['profit_margin'] = $financial_summary['total_revenue'] > 0 
        ? (($financial_summary['total_revenue'] - $financial_summary['total_cost']) / $financial_summary['total_revenue']) * 100 
        : 0;
    
    // Average price
    $stmt = $pdo->query("SELECT AVG(selling_price) as avg FROM pharmacy_inventory WHERE status = 'Active' AND selling_price > 0");
    $financial_summary['avg_price'] = $stmt->fetch()['avg'] ?? 0;
    
} catch (PDOException $e) {
    error_log("Error fetching financial summary: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pharmacy Reports - Pharmacist</title>
    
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

        .dashboard-container { max-width: 1400px; margin: 0 auto; padding: 20px; }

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
        .header-left { display: flex; align-items: center; gap: 16px; }
        .header-left .brand-icon { font-size: 28px; color: #0e7c7b; }
        .header-left h1 { font-family: var(--font-display); font-size: 24px; font-weight: 800; }
        .header-left h1 span { color: #8fb9b6; font-weight: 500; }
        .header-right { display: flex; align-items: center; gap: 20px; flex-wrap: wrap; }
        .header-right .user-info { font-size: 14px; opacity: 0.8; display: flex; align-items: center; gap: 8px; }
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
        .btn-success { background: var(--good); color: #fff; }
        .btn-success:hover { background: #218838; }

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
        .card-header .left { display: flex; align-items: center; gap: 12px; }
        .card-header .left i { font-size: 24px; color: var(--accent); }
        .card-header h2 { font-family: var(--font-display); font-weight: 700; color: var(--navy-900); font-size: 20px; }
        .card-header .subtitle { color: var(--ink-soft); font-size: 13px; }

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
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.1); }
        .stat-card .stat-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 2px; }
        .stat-card .stat-header i { font-size: 18px; color: var(--accent); opacity: 0.6; }
        .stat-card h3 { color: var(--ink-soft); font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card .number { font-family: var(--font-display); font-size: 24px; font-weight: 800; color: var(--navy-900); }
        .stat-card .sub-text { font-size: 11px; color: var(--ink-faint); margin-top: 2px; }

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
        .chart-box h3 { font-family: var(--font-display); font-weight: 700; color: var(--navy-900); font-size: 16px; margin-bottom: 16px; }
        .chart-box h3 i { color: var(--accent); margin-right: 8px; }
        .chart-container { position: relative; height: 220px; }
        .chart-container-tall { position: relative; height: 300px; }

        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        table th {
            text-align: left;
            padding: 8px 12px;
            background: var(--surface);
            color: var(--ink-soft);
            font-weight: 600;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid var(--line);
        }
        table td { padding: 8px 12px; border-bottom: 1px solid var(--line-soft); color: var(--ink); vertical-align: middle; }
        table tr:hover td { background: var(--surface); }
        .code-badge { font-family: var(--font-mono); background: var(--surface); padding: 2px 8px; border-radius: 4px; font-size: 11px; }
        .empty-state { text-align: center; padding: 40px 20px; color: var(--ink-faint); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; display: block; }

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
            box-shadow: 0 8px 32px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            gap: 14px;
            transform: translateY(-20px);
            opacity: 0;
            transition: transform 0.4s cubic-bezier(0.34,1.56,0.64,1), opacity 0.3s ease;
            pointer-events: auto;
            border-left: 5px solid var(--good);
            position: relative;
        }
        .toast.show { transform: translateY(0); opacity: 1; }
        .toast.hide { transform: translateY(-20px); opacity: 0; }
        .toast.error { border-left-color: var(--error); }
        .toast.success { border-left-color: var(--good); }
        .toast.warning { border-left-color: var(--warning); }
        .toast-icon { flex-shrink: 0; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 16px; }
        .toast.error .toast-icon { background: #f8d7da; color: var(--error); }
        .toast.success .toast-icon { background: #d4edda; color: var(--good); }
        .toast.warning .toast-icon { background: #fff3cd; color: #856404; }
        .toast-content { flex: 1; }
        .toast-title { font-weight: 700; font-size: 14px; color: var(--ink); margin-bottom: 2px; }
        .toast-message { font-size: 13px; color: var(--ink-soft); }
        .toast-close { background: none; border: none; color: var(--ink-faint); cursor: pointer; padding: 4px; font-size: 18px; }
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
            background: rgba(0,0,0,0.5);
            backdrop-filter: blur(4px);
            z-index: 10000;
            justify-content: center;
            align-items: center;
            animation: fadeIn 0.3s ease;
        }
        .dialog-overlay.active { display: flex !important; }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .dialog-box {
            background: var(--card);
            border-radius: var(--radius-lg);
            padding: 32px;
            max-width: 440px;
            width: 90%;
            box-shadow: 0 24px 80px rgba(0,0,0,0.3);
        }
        .dialog-icon { width: 56px; height: 56px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; font-size: 28px; }
        .dialog-icon.warning { background: #fff3cd; color: #856404; }
        .dialog-icon.success { background: #d4edda; color: var(--good); }
        .dialog-icon.error { background: #f8d7da; color: var(--error); }
        .dialog-icon.info { background: #d1ecf1; color: #0c5460; }
        .dialog-title { font-family: var(--font-display); font-weight: 700; font-size: 20px; text-align: center; margin-bottom: 8px; color: var(--ink); }
        .dialog-message { text-align: center; color: var(--ink-soft); font-size: 14px; line-height: 1.6; margin-bottom: 20px; }
        .dialog-buttons { display: flex; gap: 12px; }
        .dialog-btn { flex: 1; padding: 11px; border: none; border-radius: var(--radius-sm); font-size: 14px; font-weight: 600; cursor: pointer; transition: background .15s, transform .1s; }
        .dialog-btn:hover { transform: translateY(-1px); }
        .dialog-btn.primary { background: var(--accent-dark); color: #fff; }
        .dialog-btn.primary:hover { background: var(--accent); }
        .dialog-btn.danger { background: var(--error); color: #fff; }
        .dialog-btn.danger:hover { background: #c82333; }
        .dialog-btn.secondary { background: var(--line); color: var(--ink); }
        .dialog-btn.secondary:hover { background: var(--line-soft); }

        @media (max-width: 992px) { .chart-grid { grid-template-columns: 1fr; } }
        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .card { padding: 16px 18px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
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
                    <i class="fas fa-chart-pie"></i>
                    <div>
                        <h2>Pharmacy Reports</h2>
                        <p class="subtitle">Comprehensive analytics and insights</p>
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" onclick="window.location.reload()">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
            </div>
        </div>

        <!-- Inventory Summary Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-boxes"></i> Total Items</h3>
                    <i class="fas fa-boxes" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($inventory_summary['total_items']); ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-cubes"></i> Total Quantity</h3>
                    <i class="fas fa-cubes" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo number_format($inventory_summary['total_quantity']); ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Low Stock</h3>
                    <i class="fas fa-exclamation-triangle" style="color: var(--error);"></i>
                </div>
                <div class="number"><?php echo number_format($inventory_summary['low_stock_items']); ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> Expiring Soon</h3>
                    <i class="fas fa-calendar-alt" style="color: var(--warning);"></i>
                </div>
                <div class="number"><?php echo number_format($inventory_summary['expiring_items']); ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-dollar-sign"></i> Inventory Value</h3>
                    <i class="fas fa-dollar-sign" style="color: #7c4fa3;"></i>
                </div>
                <div class="number">$<?php echo number_format($inventory_summary['total_value'], 2); ?></div>
            </div>
        </div>

        <!-- Charts Row 1 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-bar"></i> Prescription Trend (Last 30 Days)</h3>
                <div class="chart-container-tall">
                    <canvas id="prescriptionTrend"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-doughnut"></i> Prescription Status</h3>
                <div class="chart-container-tall">
                    <canvas id="prescriptionStatus"></canvas>
                </div>
            </div>
        </div>

        <!-- Charts Row 2 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-pie"></i> Inventory by Category</h3>
                <div class="chart-container">
                    <canvas id="categoryChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-line"></i> Financial Summary</h3>
                <div class="chart-container">
                    <canvas id="financialChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Prescribed Medications -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-prescription"></i>
                    <div>
                        <h2>Most Prescribed Medications</h2>
                        <p class="subtitle">Top 10 medications by prescription frequency</p>
                    </div>
                </div>
            </div>
            <div class="table-wrapper">
                <?php if (count($prescription_stats['by_medication']) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Medication Name</th>
                            <th>Prescription Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $counter = 1; foreach ($prescription_stats['by_medication'] as $med): ?>
                        <tr>
                            <td><?php echo $counter++; ?></td>
                            <td><strong><?php echo htmlspecialchars($med['medication_name']); ?></strong></td>
                            <td><?php echo number_format($med['count']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-prescription"></i>
                    <p>No prescription data available.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Low Stock & Expiring Items -->
        <div class="chart-grid">
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-exclamation-triangle"></i>
                        <div>
                            <h2>Low Stock Items</h2>
                            <p class="subtitle">Items below reorder level</p>
                        </div>
                    </div>
                    <a href="inventory.php?status=low" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-right"></i> View All
                    </a>
                </div>
                <div class="table-wrapper">
                    <?php if (count($inventory_movement['low_stock']) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Medication</th>
                                <th>Quantity</th>
                                <th>Reorder Level</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inventory_movement['low_stock'] as $item): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($item['medication_name']); ?></strong></td>
                                <td style="color: var(--error); font-weight: 700;"><?php echo $item['quantity']; ?></td>
                                <td><?php echo $item['reorder_level']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-check-circle"></i>
                        <p>No low stock items.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-calendar-alt"></i>
                        <div>
                            <h2>Expiring Soon</h2>
                            <p class="subtitle">Items expiring within 30 days</p>
                        </div>
                    </div>
                    <a href="inventory.php?expiring=1" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-right"></i> View All
                    </a>
                </div>
                <div class="table-wrapper">
                    <?php if (count($inventory_movement['expiring_soon']) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Medication</th>
                                <th>Expiry Date</th>
                                <th>Quantity</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inventory_movement['expiring_soon'] as $item): 
                                $days_left = (strtotime($item['expiry_date']) - time()) / 86400;
                                $color = $days_left <= 7 ? 'var(--error)' : 'var(--warning)';
                            ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($item['medication_name']); ?></strong></td>
                                <td style="color: <?php echo $color; ?>; font-weight: 600;">
                                    <?php echo formatDate($item['expiry_date']); ?>
                                    (<?php echo max(0, round($days_left)); ?> days)
                                </td>
                                <td><?php echo $item['quantity']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-check"></i>
                        <p>No items expiring soon.</p>
                    </div>
                    <?php endif; ?>
                </div>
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
                <button class="toast-close">×</button>
                <div class="toast-progress"></div>
            `;
            container.appendChild(toast);
            requestAnimationFrame(() => toast.classList.add('show'));
            const progress = toast.querySelector('.toast-progress');
            progress.style.transition = `width ${duration}ms linear`;
            progress.style.width = '0%';
            let timeoutId = setTimeout(() => dismissToast(toast), duration);
            toast.querySelector('.toast-close').addEventListener('click', () => {
                clearTimeout(timeoutId);
                dismissToast(toast);
            });
            return toast;
        }

        function dismissToast(toast) {
            if (toast.classList.contains('hide')) return;
            toast.classList.remove('show');
            toast.classList.add('hide');
            setTimeout(() => { if (toast.parentNode) toast.parentNode.removeChild(toast); }, 400);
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
            if (overlay.classList.contains('active')) { overlay.classList.remove('active'); }
            showDialog('Confirm Logout', 'Are you sure you want to logout?', 'warning', 'Logout', 'Cancel').then((confirmed) => {
                if (confirmed) { window.location.href = '../logout.php'; }
            });
        });

        // ============================================
        // CHARTS
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            // ===== 1. Prescription Trend Chart =====
            const trendData = <?php 
                $labels = [];
                $total = [];
                $dispensed = [];
                foreach ($prescription_stats['daily'] as $day) {
                    $labels[] = date('M d', strtotime($day['date']));
                    $total[] = $day['total'];
                    $dispensed[] = $day['dispensed'] ?? 0;
                }
                echo json_encode(['labels' => $labels, 'total' => $total, 'dispensed' => $dispensed]);
            ?>;
            
            if (trendData.labels.length > 0) {
                new Chart(document.getElementById('prescriptionTrend'), {
                    type: 'bar',
                    data: {
                        labels: trendData.labels,
                        datasets: [
                            {
                                label: 'Total Prescriptions',
                                data: trendData.total,
                                backgroundColor: 'rgba(14, 124, 123, 0.6)',
                                borderColor: '#0e7c7b',
                                borderWidth: 1,
                                borderRadius: 4
                            },
                            {
                                label: 'Dispensed',
                                data: trendData.dispensed,
                                backgroundColor: 'rgba(47, 158, 100, 0.6)',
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
                                labels: { usePointStyle: true, pointStyle: 'circle', padding: 12 }
                            }
                        },
                        scales: {
                            y: { beginAtZero: true, ticks: { stepSize: 1 } },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }

            // ===== 2. Prescription Status Chart =====
            const statusData = <?php 
                echo json_encode([
                    'labels' => ['Pending', 'Dispensed', 'Cancelled'],
                    'data' => [
                        $prescription_stats['pending'],
                        $prescription_stats['dispensed'],
                        $prescription_stats['cancelled']
                    ],
                    'colors' => ['#dc3545', '#2f9e64', '#6c757d']
                ]);
            ?>;
            
            if (statusData.data.some(v => v > 0)) {
                new Chart(document.getElementById('prescriptionStatus'), {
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

            // ===== 3. Category Chart =====
            const categoryData = <?php 
                $labels = [];
                $data = [];
                $colors = ['#0e7c7b', '#2a5c9a', '#3e8e5a', '#7c4fa3', '#c97a2e', '#1b8aa0', '#5c6770', '#c9534f', '#f0ad4e', '#5cb85c'];
                $i = 0;
                foreach ($inventory_summary['categories'] as $cat) {
                    if ($cat['category']) {
                        $labels[] = $cat['category'];
                        $data[] = $cat['count'];
                        $i++;
                    }
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => array_slice($colors, 0, count($labels))]);
            ?>;
            
            if (categoryData.labels.length > 0) {
                new Chart(document.getElementById('categoryChart'), {
                    type: 'pie',
                    data: {
                        labels: categoryData.labels,
                        datasets: [{
                            data: categoryData.data,
                            backgroundColor: categoryData.colors,
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'right',
                                labels: { padding: 10, usePointStyle: true, pointStyle: 'circle' }
                            }
                        }
                    }
                });
            }

            // ===== 4. Financial Chart =====
            const financialData = <?php 
                echo json_encode([
                    'revenue' => $financial_summary['total_revenue'],
                    'cost' => $financial_summary['total_cost'],
                    'profit' => $financial_summary['total_revenue'] - $financial_summary['total_cost'],
                    'avg_price' => $financial_summary['avg_price']
                ]);
            ?>;
            
            new Chart(document.getElementById('financialChart'), {
                type: 'bar',
                data: {
                    labels: ['Revenue', 'Cost', 'Profit', 'Avg Price'],
                    datasets: [{
                        label: 'Amount ($)',
                        data: [
                            financialData.revenue,
                            financialData.cost,
                            financialData.profit,
                            financialData.avg_price
                        ],
                        backgroundColor: [
                            'rgba(47, 158, 100, 0.7)',
                            'rgba(220, 53, 69, 0.7)',
                            'rgba(14, 124, 123, 0.7)',
                            'rgba(42, 92, 154, 0.7)'
                        ],
                        borderColor: ['#2f9e64', '#dc3545', '#0e7c7b', '#2a5c9a'],
                        borderWidth: 2,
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
                        y: { beginAtZero: true }
                    }
                }
            });

            // Welcome toast
            showToast('Reports Loaded', 'All pharmacy reports have been loaded successfully.', 'success', 3000);
        });
    </script>
</body>
</html>