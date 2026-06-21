<?php
// reception/reports.php - Complete Front Desk Reports with Charts and Analytics

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'reception') {
    header("Location: ../dashboard.php");
    exit;
}

$reception_name = $_SESSION['full_name'] ?? 'Receptionist';
$reception_id = $_SESSION['user_identifier'] ?? 'FD-0000';
$reception_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize statistics
$stats = [
    // Patient Statistics
    'total_patients' => 0,
    'patients_today' => 0,
    'patients_this_week' => 0,
    'patients_this_month' => 0,
    'patients_by_gender' => [],
    
    // Appointment Statistics
    'total_appointments' => 0,
    'appointments_today' => 0,
    'appointments_this_week' => 0,
    'appointments_this_month' => 0,
    'appointments_by_status' => [],
    'appointments_by_type' => [],
    'appointments_by_doctor' => [],
    'appointments_trend' => [],
    
    // Daily Statistics
    'daily_appointments' => [],
    'weekly_appointments' => [],
    'monthly_appointments' => [],
    
    // Performance Metrics
    'check_in_rate' => 0,
    'no_show_rate' => 0,
    'completion_rate' => 0,
    'avg_patients_per_day' => 0
];

// Fetch all statistics
try {
    // ===== PATIENT STATISTICS =====
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients");
    $stats['total_patients'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients WHERE DATE(created_at) = CURDATE()");
    $stats['patients_today'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $stats['patients_this_week'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
    $stats['patients_this_month'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT gender, COUNT(*) as count FROM patients GROUP BY gender ORDER BY count DESC");
    $stats['patients_by_gender'] = $stmt->fetchAll();
    
    // ===== APPOINTMENT STATISTICS =====
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM appointments");
    $stats['total_appointments'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM appointments WHERE appointment_date = CURDATE()");
    $stats['appointments_today'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM appointments WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
    $stats['appointments_this_week'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM appointments WHERE MONTH(appointment_date) = MONTH(CURDATE()) AND YEAR(appointment_date) = YEAR(CURDATE())");
    $stats['appointments_this_month'] = $stmt->fetch()['total'];
    
    // ===== APPOINTMENTS BY STATUS =====
    $stmt = $pdo->query("
        SELECT status, COUNT(*) as count 
        FROM appointments 
        GROUP BY status 
        ORDER BY count DESC
    ");
    $stats['appointments_by_status'] = $stmt->fetchAll();
    
    // ===== APPOINTMENTS BY TYPE =====
    $stmt = $pdo->query("
        SELECT type, COUNT(*) as count 
        FROM appointments 
        GROUP BY type 
        ORDER BY count DESC
        LIMIT 10
    ");
    $stats['appointments_by_type'] = $stmt->fetchAll();
    
    // ===== APPOINTMENTS BY DOCTOR =====
    $stmt = $pdo->query("
        SELECT u.full_name as doctor_name, COUNT(a.id) as count 
        FROM appointments a
        JOIN users u ON a.doctor_id = u.id
        GROUP BY u.id, u.full_name
        ORDER BY count DESC
        LIMIT 10
    ");
    $stats['appointments_by_doctor'] = $stmt->fetchAll();
    
    // ===== APPOINTMENTS TREND (Last 30 days) =====
    $stmt = $pdo->query("
        SELECT 
            DATE(appointment_date) as date,
            COUNT(*) as total,
            SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'No Show' THEN 1 ELSE 0 END) as no_show
        FROM appointments 
        WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY DATE(appointment_date)
        ORDER BY date ASC
    ");
    $stats['daily_appointments'] = $stmt->fetchAll();
    
    // ===== PERFORMANCE METRICS =====
    // Check-in rate (Completed / Total)
    if ($stats['total_appointments'] > 0) {
        $completed = 0;
        foreach ($stats['appointments_by_status'] as $status) {
            if ($status['status'] === 'Completed') {
                $completed = $status['count'];
                break;
            }
        }
        $stats['completion_rate'] = round(($completed / $stats['total_appointments']) * 100, 1);
    }
    
    // No Show rate
    if ($stats['total_appointments'] > 0) {
        $no_show = 0;
        foreach ($stats['appointments_by_status'] as $status) {
            if ($status['status'] === 'No Show') {
                $no_show = $status['count'];
                break;
            }
        }
        $stats['no_show_rate'] = round(($no_show / $stats['total_appointments']) * 100, 1);
    }
    
    // Check-in rate (In Progress + Completed) / Total
    if ($stats['total_appointments'] > 0) {
        $checked_in = 0;
        foreach ($stats['appointments_by_status'] as $status) {
            if ($status['status'] === 'In Progress' || $status['status'] === 'Completed') {
                $checked_in += $status['count'];
            }
        }
        $stats['check_in_rate'] = round(($checked_in / $stats['total_appointments']) * 100, 1);
    }
    
    // Average patients per day (last 30 days)
    $stats['avg_patients_per_day'] = round($stats['patients_this_month'] / 30, 1);
    
} catch (PDOException $e) {
    error_log("Error fetching report data: " . $e->getMessage());
}

// Status colors for charts
$status_colors = [
    'Scheduled' => '#0c5460',
    'In Progress' => '#856404',
    'Completed' => '#155724',
    'Cancelled' => '#721c24',
    'No Show' => '#383d41'
];

$status_bg_colors = [
    'Scheduled' => '#d1ecf1',
    'In Progress' => '#fff3cd',
    'Completed' => '#d4edda',
    'Cancelled' => '#f8d7da',
    'No Show' => '#e2e3e5'
];

$chart_colors = ['#0e7c7b', '#2a5c9a', '#3e8e5a', '#7c4fa3', '#c97a2e', '#1b8aa0', '#5c6770', '#c9534f', '#f0ad4e', '#5cb85c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Front Desk Reports - Carepoint HMS</title>
    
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
                <h1>Carepoint <span>Front Desk</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-headset"></i>
                    <?php echo htmlspecialchars($reception_name); ?> · <?php echo htmlspecialchars($reception_id); ?>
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
                        <h2>Front Desk Reports</h2>
                        <p class="subtitle">Comprehensive analytics and insights</p>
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
                    <h3><i class="fas fa-users"></i> Total Patients</h3>
                    <i class="fas fa-users" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_patients']); ?></div>
                <div class="sub-text"><?php echo number_format($stats['patients_today']); ?> today</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--accent);">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> Total Appointments</h3>
                    <i class="fas fa-calendar-alt" style="color: var(--accent);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_appointments']); ?></div>
                <div class="sub-text"><?php echo number_format($stats['appointments_today']); ?> today</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-check-circle"></i> Completion Rate</h3>
                    <i class="fas fa-check-circle" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo $stats['completion_rate']; ?>%</div>
                <div class="sub-text">Appointments completed</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-user-slash"></i> No Show Rate</h3>
                    <i class="fas fa-user-slash" style="color: var(--error);"></i>
                </div>
                <div class="number"><?php echo $stats['no_show_rate']; ?>%</div>
                <div class="sub-text">Patients who didn't show</div>
            </div>

            <div class="stat-card" style="border-left-color: #c97a2e;">
                <div class="stat-header">
                    <h3><i class="fas fa-user-check"></i> Check-in Rate</h3>
                    <i class="fas fa-user-check" style="color: #c97a2e;"></i>
                </div>
                <div class="number"><?php echo $stats['check_in_rate']; ?>%</div>
                <div class="sub-text">Patients checked in</div>
            </div>
        </div>

        <!-- Charts Row 1 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-line"></i> Appointment Trend (Last 30 Days)</h3>
                <div class="chart-container-tall">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-doughnut"></i> Appointment Status</h3>
                <div class="chart-container-tall">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Charts Row 2 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-bar"></i> Appointments by Doctor</h3>
                <div class="chart-container">
                    <canvas id="doctorChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-pie"></i> Patients by Gender</h3>
                <div class="chart-container">
                    <canvas id="genderChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Charts Row 3 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-bar"></i> Appointments by Type</h3>
                <div class="chart-container">
                    <canvas id="typeChart"></canvas>
                </div>
            </div>
            <div class="chart-box">
                <h3><i class="fas fa-chart-doughnut"></i> Monthly Overview</h3>
                <div class="chart-container">
                    <canvas id="monthlyChart"></canvas>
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
            const statusColors = <?php echo json_encode($status_colors); ?>;
            const statusBgColors = <?php echo json_encode($status_bg_colors); ?>;
            const chartColors = <?php echo json_encode($chart_colors); ?>;

            // ===== 1. Appointment Trend Chart =====
            const trendData = <?php 
                $labels = [];
                $total = [];
                $completed = [];
                $no_show = [];
                foreach ($stats['daily_appointments'] as $day) {
                    $labels[] = date('M d', strtotime($day['date']));
                    $total[] = $day['total'];
                    $completed[] = $day['completed'];
                    $no_show[] = $day['no_show'];
                }
                echo json_encode(['labels' => $labels, 'total' => $total, 'completed' => $completed, 'no_show' => $no_show]);
            ?>;
            
            if (trendData.labels.length > 0) {
                new Chart(document.getElementById('trendChart'), {
                    type: 'line',
                    data: {
                        labels: trendData.labels,
                        datasets: [
                            {
                                label: 'Total Appointments',
                                data: trendData.total,
                                borderColor: '#2a5c9a',
                                backgroundColor: 'rgba(42, 92, 154, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#2a5c9a'
                            },
                            {
                                label: 'Completed',
                                data: trendData.completed,
                                borderColor: '#2f9e64',
                                backgroundColor: 'rgba(47, 158, 100, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#2f9e64'
                            },
                            {
                                label: 'No Show',
                                data: trendData.no_show,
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
                $bgColors = [];
                foreach ($stats['appointments_by_status'] as $status) {
                    if ($status['count'] > 0) {
                        $labels[] = $status['status'];
                        $data[] = $status['count'];
                        $colors[] = $status_colors[$status['status']] ?? '#6c757d';
                        $bgColors[] = $status_bg_colors[$status['status']] ?? '#e9ecef';
                    }
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => $colors, 'bgColors' => $bgColors]);
            ?>;
            
            if (statusData.labels.length > 0) {
                new Chart(document.getElementById('statusChart'), {
                    type: 'doughnut',
                    data: {
                        labels: statusData.labels,
                        datasets: [{
                            data: statusData.data,
                            backgroundColor: statusData.bgColors,
                            borderColor: statusData.colors,
                            borderWidth: 2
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

            // ===== 3. Appointments by Doctor Chart =====
            const doctorData = <?php 
                $labels = [];
                $data = [];
                $colors = array_slice($chart_colors, 0, 10);
                foreach ($stats['appointments_by_doctor'] as $doctor) {
                    $labels[] = $doctor['doctor_name'];
                    $data[] = $doctor['count'];
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => $colors]);
            ?>;
            
            if (doctorData.labels.length > 0) {
                new Chart(document.getElementById('doctorChart'), {
                    type: 'bar',
                    data: {
                        labels: doctorData.labels,
                        datasets: [{
                            label: 'Appointments',
                            data: doctorData.data,
                            backgroundColor: doctorData.colors,
                            borderColor: doctorData.colors,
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

            // ===== 4. Patients by Gender Chart =====
            const genderData = <?php 
                $labels = [];
                $data = [];
                $colors = ['#0c5460', '#721c24', '#6c3483'];
                foreach ($stats['patients_by_gender'] as $gender) {
                    if ($gender['gender']) {
                        $labels[] = $gender['gender'];
                        $data[] = $gender['count'];
                    }
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => $colors]);
            ?>;
            
            if (genderData.labels.length > 0) {
                new Chart(document.getElementById('genderChart'), {
                    type: 'pie',
                    data: {
                        labels: genderData.labels,
                        datasets: [{
                            data: genderData.data,
                            backgroundColor: genderData.colors,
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

            // ===== 5. Appointments by Type Chart =====
            const typeData = <?php 
                $labels = [];
                $data = [];
                $colors = array_slice($chart_colors, 0, 10);
                foreach ($stats['appointments_by_type'] as $type) {
                    if ($type['type']) {
                        $labels[] = $type['type'];
                        $data[] = $type['count'];
                    }
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => $colors]);
            ?>;
            
            if (typeData.labels.length > 0) {
                new Chart(document.getElementById('typeChart'), {
                    type: 'bar',
                    data: {
                        labels: typeData.labels,
                        datasets: [{
                            label: 'Appointments',
                            data: typeData.data,
                            backgroundColor: typeData.colors,
                            borderColor: typeData.colors,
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

            // ===== 6. Monthly Overview Chart =====
            const monthlyData = <?php 
                echo json_encode([
                    'labels' => ['Patients', 'Appointments'],
                    'data' => [
                        $stats['patients_this_month'],
                        $stats['appointments_this_month']
                    ],
                    'colors' => ['#2a5c9a', '#0e7c7b']
                ]);
            ?>;
            
            new Chart(document.getElementById('monthlyChart'), {
                type: 'doughnut',
                data: {
                    labels: monthlyData.labels,
                    datasets: [{
                        data: monthlyData.data,
                        backgroundColor: monthlyData.colors,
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

            // Welcome toast
            showToast('Reports Loaded', 'All front desk reports have been loaded successfully.', 'success', 3000);
        });
    </script>
</body>
</html>