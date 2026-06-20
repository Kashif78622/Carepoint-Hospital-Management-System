<?php
// lab/reports.php - Complete Lab Reports with Charts and Analytics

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

// Initialize statistics
$stats = [
    // Test Statistics
    'total_tests' => 0,
    'pending_tests' => 0,
    'in_progress_tests' => 0,
    'completed_tests' => 0,
    'abnormal_tests' => 0,
    
    // Test Trends
    'daily_tests' => [],
    'weekly_tests' => [],
    'monthly_tests' => [],
    
    // Category Distribution
    'tests_by_category' => [],
    'status_distribution' => [],
    
    // Equipment Statistics
    'total_equipment' => 0,
    'equipment_active' => 0,
    'equipment_maintenance' => 0,
    'equipment_inactive' => 0,
    
    // Inventory Statistics
    'total_inventory' => 0,
    'inventory_low_stock' => 0,
    'inventory_expiring' => 0,
    'inventory_by_type' => [],
    
    // Performance Metrics
    'avg_processing_time' => 0,
    'tests_per_day' => 0,
    'completion_rate' => 0,
    'abnormal_rate' => 0
];

// Fetch all statistics
try {
    // ===== TEST STATISTICS =====
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ?");
    $stmt->execute([$lab_user_id]);
    $stats['total_tests'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ? AND status = 'Pending'");
    $stmt->execute([$lab_user_id]);
    $stats['pending_tests'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ? AND status = 'In Progress'");
    $stmt->execute([$lab_user_id]);
    $stats['in_progress_tests'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ? AND status = 'Completed'");
    $stmt->execute([$lab_user_id]);
    $stats['completed_tests'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_tests WHERE lab_technician_id = ? AND status = 'Abnormal'");
    $stmt->execute([$lab_user_id]);
    $stats['abnormal_tests'] = $stmt->fetch()['total'];
    
    // ===== DAILY TESTS (Last 30 days) =====
    $stmt = $pdo->prepare("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as total,
            SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'Abnormal' THEN 1 ELSE 0 END) as abnormal
        FROM lab_tests 
        WHERE lab_technician_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date ASC
    ");
    $stmt->execute([$lab_user_id]);
    $stats['daily_tests'] = $stmt->fetchAll();
    
    // ===== WEEKLY TESTS (Last 7 days) =====
    $stmt = $pdo->prepare("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as total
        FROM lab_tests 
        WHERE lab_technician_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date ASC
    ");
    $stmt->execute([$lab_user_id]);
    $stats['weekly_tests'] = $stmt->fetchAll();
    
    // ===== MONTHLY TESTS (Last 12 months) =====
    $stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(created_at, '%Y-%m') as month,
            COUNT(*) as total
        FROM lab_tests 
        WHERE lab_technician_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY month ASC
    ");
    $stmt->execute([$lab_user_id]);
    $stats['monthly_tests'] = $stmt->fetchAll();
    
    // ===== TESTS BY CATEGORY =====
    $stmt = $pdo->prepare("
        SELECT category, COUNT(*) as count 
        FROM lab_tests 
        WHERE lab_technician_id = ? 
        GROUP BY category 
        ORDER BY count DESC
    ");
    $stmt->execute([$lab_user_id]);
    $stats['tests_by_category'] = $stmt->fetchAll();
    
    // ===== STATUS DISTRIBUTION =====
    $stats['status_distribution'] = [
        ['status' => 'Pending', 'count' => $stats['pending_tests']],
        ['status' => 'In Progress', 'count' => $stats['in_progress_tests']],
        ['status' => 'Completed', 'count' => $stats['completed_tests']],
        ['status' => 'Abnormal', 'count' => $stats['abnormal_tests']]
    ];
    
    // ===== EQUIPMENT STATISTICS =====
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM lab_equipment");
    $stats['total_equipment'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM lab_equipment WHERE status = 'Active'");
    $stats['equipment_active'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM lab_equipment WHERE status = 'Under Maintenance'");
    $stats['equipment_maintenance'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM lab_equipment WHERE status = 'Inactive'");
    $stats['equipment_inactive'] = $stmt->fetch()['total'];
    
    // ===== INVENTORY STATISTICS =====
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM lab_inventory WHERE status = 'Active'");
    $stats['total_inventory'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM lab_inventory WHERE status = 'Active' AND quantity <= reorder_level");
    $stats['inventory_low_stock'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM lab_inventory 
        WHERE status = 'Active' AND expiry_date IS NOT NULL 
        AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ");
    $stats['inventory_expiring'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("
        SELECT item_type, COUNT(*) as count 
        FROM lab_inventory 
        WHERE status = 'Active' 
        GROUP BY item_type 
        ORDER BY count DESC
    ");
    $stats['inventory_by_type'] = $stmt->fetchAll();
    
    // ===== PERFORMANCE METRICS =====
    // Completion rate
    if ($stats['total_tests'] > 0) {
        $stats['completion_rate'] = round(($stats['completed_tests'] / $stats['total_tests']) * 100, 1);
    }
    
    // Abnormal rate
    if ($stats['total_tests'] > 0) {
        $stats['abnormal_rate'] = round(($stats['abnormal_tests'] / $stats['total_tests']) * 100, 1);
    }
    
    // Average processing time (in hours, simplified)
    $stats['avg_processing_time'] = 0;
    $stmt = $pdo->prepare("
        SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, updated_at)) as avg_time
        FROM lab_tests 
        WHERE lab_technician_id = ? AND status IN ('Completed', 'Abnormal')
    ");
    $stmt->execute([$lab_user_id]);
    $avg = $stmt->fetch();
    if ($avg && $avg['avg_time']) {
        $stats['avg_processing_time'] = round($avg['avg_time'], 1);
    }
    
    // Tests per day (last 30 days)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total 
        FROM lab_tests 
        WHERE lab_technician_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ");
    $stmt->execute([$lab_user_id]);
    $last_30 = $stmt->fetch()['total'] ?? 0;
    $stats['tests_per_day'] = round($last_30 / 30, 1);
    
} catch (PDOException $e) {
    error_log("Error fetching report data: " . $e->getMessage());
}

// Test categories for display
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab Reports - Lab Technician</title>
    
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
                    <i class="fas fa-chart-pie"></i>
                    <div>
                        <h2>Lab Reports & Analytics</h2>
                        <p class="subtitle">Comprehensive laboratory performance insights</p>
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
                    <h3><i class="fas fa-flask"></i> Total Tests</h3>
                    <i class="fas fa-flask" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_tests']); ?></div>
                <div class="sub-text">All time</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-check-circle"></i> Completion Rate</h3>
                    <i class="fas fa-check-circle" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo $stats['completion_rate']; ?>%</div>
                <div class="sub-text"><?php echo $stats['completed_tests']; ?> completed</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Abnormal Rate</h3>
                    <i class="fas fa-exclamation-triangle" style="color: var(--error);"></i>
                </div>
                <div class="number"><?php echo $stats['abnormal_rate']; ?>%</div>
                <div class="sub-text"><?php echo $stats['abnormal_tests']; ?> abnormal</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Avg. Processing</h3>
                    <i class="fas fa-clock" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo $stats['avg_processing_time']; ?>h</div>
                <div class="sub-text">Average time per test</div>
            </div>

            <div class="stat-card" style="border-left-color: #c97a2e;">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-day"></i> Tests/Day</h3>
                    <i class="fas fa-calendar-day" style="color: #c97a2e;"></i>
                </div>
                <div class="number"><?php echo $stats['tests_per_day']; ?></div>
                <div class="sub-text">Last 30 days average</div>
            </div>
        </div>

        <!-- Charts Row 1 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-line"></i> Daily Test Trend (Last 30 Days)</h3>
                <div class="chart-container-tall">
                    <canvas id="dailyTrendChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-doughnut"></i> Test Status Distribution</h3>
                <div class="chart-container-tall">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Charts Row 2 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-bar"></i> Tests by Category</h3>
                <div class="chart-container">
                    <canvas id="categoryChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-pie"></i> Equipment Status</h3>
                <div class="chart-container">
                    <canvas id="equipmentChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Charts Row 3 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-bar"></i> Monthly Test Trend</h3>
                <div class="chart-container">
                    <canvas id="monthlyChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-doughnut"></i> Inventory by Type</h3>
                <div class="chart-container">
                    <canvas id="inventoryChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Equipment & Inventory Summary -->
        <div class="chart-grid">
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-microchip"></i>
                        <div>
                            <h2>Equipment Summary</h2>
                            <p class="subtitle">Laboratory equipment status</p>
                        </div>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(100px, 1fr)); gap: 12px;">
                    <div style="background: var(--surface); padding: 12px; border-radius: var(--radius-sm); text-align: center; border-left: 3px solid #2a5c9a;">
                        <div style="font-size: 20px; font-weight: 800; color: var(--navy-900);"><?php echo $stats['total_equipment']; ?></div>
                        <div style="font-size: 11px; color: var(--ink-soft);">Total</div>
                    </div>
                    <div style="background: var(--surface); padding: 12px; border-radius: var(--radius-sm); text-align: center; border-left: 3px solid var(--good);">
                        <div style="font-size: 20px; font-weight: 800; color: var(--good);"><?php echo $stats['equipment_active']; ?></div>
                        <div style="font-size: 11px; color: var(--ink-soft);">Active</div>
                    </div>
                    <div style="background: var(--surface); padding: 12px; border-radius: var(--radius-sm); text-align: center; border-left: 3px solid var(--warning);">
                        <div style="font-size: 20px; font-weight: 800; color: var(--warning);"><?php echo $stats['equipment_maintenance']; ?></div>
                        <div style="font-size: 11px; color: var(--ink-soft);">Maintenance</div>
                    </div>
                    <div style="background: var(--surface); padding: 12px; border-radius: var(--radius-sm); text-align: center; border-left: 3px solid #6c757d;">
                        <div style="font-size: 20px; font-weight: 800; color: #6c757d;"><?php echo $stats['equipment_inactive']; ?></div>
                        <div style="font-size: 11px; color: var(--ink-soft);">Inactive</div>
                    </div>
                </div>
            </div>

            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-boxes"></i>
                        <div>
                            <h2>Inventory Summary</h2>
                            <p class="subtitle">Lab supplies and reagents</p>
                        </div>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(100px, 1fr)); gap: 12px;">
                    <div style="background: var(--surface); padding: 12px; border-radius: var(--radius-sm); text-align: center; border-left: 3px solid #2a5c9a;">
                        <div style="font-size: 20px; font-weight: 800; color: var(--navy-900);"><?php echo $stats['total_inventory']; ?></div>
                        <div style="font-size: 11px; color: var(--ink-soft);">Total Items</div>
                    </div>
                    <div style="background: var(--surface); padding: 12px; border-radius: var(--radius-sm); text-align: center; border-left: 3px solid var(--error);">
                        <div style="font-size: 20px; font-weight: 800; color: var(--error);"><?php echo $stats['inventory_low_stock']; ?></div>
                        <div style="font-size: 11px; color: var(--ink-soft);">Low Stock</div>
                    </div>
                    <div style="background: var(--surface); padding: 12px; border-radius: var(--radius-sm); text-align: center; border-left: 3px solid var(--warning);">
                        <div style="font-size: 20px; font-weight: 800; color: var(--warning);"><?php echo $stats['inventory_expiring']; ?></div>
                        <div style="font-size: 11px; color: var(--ink-soft);">Expiring Soon</div>
                    </div>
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
            // Chart colors
            const colors = {
                pending: '#dc3545',
                inProgress: '#f0ad4e',
                completed: '#2f9e64',
                abnormal: '#dc3545',
                active: '#2f9e64',
                maintenance: '#f0ad4e',
                inactive: '#6c757d'
            };

            // ===== 1. Daily Trend Chart =====
            const dailyData = <?php 
                $labels = [];
                $total = [];
                $completed = [];
                $abnormal = [];
                foreach ($stats['daily_tests'] as $day) {
                    $labels[] = date('M d', strtotime($day['date']));
                    $total[] = $day['total'];
                    $completed[] = $day['completed'];
                    $abnormal[] = $day['abnormal'];
                }
                echo json_encode(['labels' => $labels, 'total' => $total, 'completed' => $completed, 'abnormal' => $abnormal]);
            ?>;
            
            if (dailyData.labels.length > 0) {
                new Chart(document.getElementById('dailyTrendChart'), {
                    type: 'line',
                    data: {
                        labels: dailyData.labels,
                        datasets: [
                            {
                                label: 'Total Tests',
                                data: dailyData.total,
                                borderColor: '#2a5c9a',
                                backgroundColor: 'rgba(42, 92, 154, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#2a5c9a'
                            },
                            {
                                label: 'Completed',
                                data: dailyData.completed,
                                borderColor: '#2f9e64',
                                backgroundColor: 'rgba(47, 158, 100, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#2f9e64'
                            },
                            {
                                label: 'Abnormal',
                                data: dailyData.abnormal,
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
                            y: { beginAtZero: true, ticks: { stepSize: 1 } },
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
                        $colors[] = $status['status'] === 'Pending' ? '#dc3545' : 
                                    ($status['status'] === 'In Progress' ? '#f0ad4e' : 
                                    ($status['status'] === 'Completed' ? '#2f9e64' : '#dc3545'));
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

            // ===== 3. Category Chart =====
            const categoryData = <?php 
                $labels = [];
                $data = [];
                $colors = ['#0e7c7b', '#2a5c9a', '#3e8e5a', '#7c4fa3', '#c97a2e', '#1b8aa0', '#5c6770', '#c9534f', '#f0ad4e', '#5cb85c'];
                $i = 0;
                foreach ($stats['tests_by_category'] as $cat) {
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
                    type: 'bar',
                    data: {
                        labels: categoryData.labels,
                        datasets: [{
                            label: 'Tests',
                            data: categoryData.data,
                            backgroundColor: categoryData.colors,
                            borderColor: categoryData.colors,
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
                            y: { beginAtZero: true, ticks: { stepSize: 1 } },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }

            // ===== 4. Equipment Status Chart =====
            const equipData = <?php 
                echo json_encode([
                    'labels' => ['Active', 'Maintenance', 'Inactive'],
                    'data' => [
                        $stats['equipment_active'],
                        $stats['equipment_maintenance'],
                        $stats['equipment_inactive']
                    ],
                    'colors' => ['#2f9e64', '#f0ad4e', '#6c757d']
                ]);
            ?>;
            
            if (equipData.data.some(v => v > 0)) {
                new Chart(document.getElementById('equipmentChart'), {
                    type: 'pie',
                    data: {
                        labels: equipData.labels,
                        datasets: [{
                            data: equipData.data,
                            backgroundColor: equipData.colors,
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

            // ===== 5. Monthly Trend Chart =====
            const monthlyData = <?php 
                $labels = [];
                $data = [];
                foreach ($stats['monthly_tests'] as $month) {
                    $labels[] = date('M Y', strtotime($month['month'] . '-01'));
                    $data[] = $month['total'];
                }
                echo json_encode(['labels' => $labels, 'data' => $data]);
            ?>;
            
            if (monthlyData.labels.length > 0) {
                new Chart(document.getElementById('monthlyChart'), {
                    type: 'bar',
                    data: {
                        labels: monthlyData.labels,
                        datasets: [{
                            label: 'Tests',
                            data: monthlyData.data,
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
                            y: { beginAtZero: true, ticks: { stepSize: 1 } },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }

            // ===== 6. Inventory by Type Chart =====
            const inventoryData = <?php 
                $labels = [];
                $data = [];
                $colors = ['#0e7c7b', '#2a5c9a', '#3e8e5a', '#7c4fa3', '#c97a2e', '#1b8aa0', '#5c6770'];
                $i = 0;
                foreach ($stats['inventory_by_type'] as $type) {
                    if ($type['item_type']) {
                        $labels[] = $type['item_type'];
                        $data[] = $type['count'];
                        $i++;
                    }
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => array_slice($colors, 0, count($labels))]);
            ?>;
            
            if (inventoryData.labels.length > 0) {
                new Chart(document.getElementById('inventoryChart'), {
                    type: 'doughnut',
                    data: {
                        labels: inventoryData.labels,
                        datasets: [{
                            data: inventoryData.data,
                            backgroundColor: inventoryData.colors,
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

            // Welcome toast
            showToast('Reports Loaded', 'All lab reports have been loaded successfully.', 'success', 3000);
        });
    </script>
</body>
</html>