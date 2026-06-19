<?php
// admin/analytics.php - Complete System Analytics

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../dashboard.php");
    exit;
}

$admin_name = $_SESSION['full_name'] ?? 'Administrator';
$admin_id = $_SESSION['user_identifier'] ?? 'ADM-0001';

require_once __DIR__ . '/../config.php';

// Get database connection
$pdo = getDBConnection();

// Initialize statistics
$stats = [
    // User Statistics
    'total_users' => 0,
    'active_users' => 0,
    'inactive_users' => 0,
    'new_users_today' => 0,
    'new_users_week' => 0,
    'new_users_month' => 0,
    
    // Department Statistics
    'total_departments' => 0,
    'active_departments' => 0,
    
    // Login Statistics
    'total_logins' => 0,
    'successful_logins' => 0,
    'failed_logins' => 0,
    'login_success_rate' => 0,
    
    // Activity Statistics
    'total_activity' => 0,
    'activity_today' => 0,
    'activity_week' => 0,
    'activity_month' => 0,
    
    // Charts Data
    'user_growth' => [],
    'login_activity' => [],
    'role_distribution' => [],
    'department_distribution' => [],
    'hourly_activity' => [],
    'weekly_activity' => [],
    'monthly_growth' => []
];

if ($pdo) {
    try {
        // ===== USER STATISTICS =====
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM users");
        $stats['total_users'] = $stmt->fetch()['total'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as active FROM users WHERE is_active = 1");
        $stats['active_users'] = $stmt->fetch()['active'];
        
        $stats['inactive_users'] = $stats['total_users'] - $stats['active_users'];
        
        // New users
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE DATE(created_at) = CURDATE()");
        $stats['new_users_today'] = $stmt->fetch()['count'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $stats['new_users_week'] = $stmt->fetch()['count'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $stats['new_users_month'] = $stmt->fetch()['count'];
        
        // ===== DEPARTMENT STATISTICS =====
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM departments");
        $stats['total_departments'] = $stmt->fetch()['total'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as active FROM departments WHERE is_active = 1");
        $stats['active_departments'] = $stmt->fetch()['active'];
        
        // ===== LOGIN STATISTICS =====
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM login_attempts");
        $stats['total_logins'] = $stmt->fetch()['total'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM login_attempts WHERE success = 1");
        $stats['successful_logins'] = $stmt->fetch()['count'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM login_attempts WHERE success = 0");
        $stats['failed_logins'] = $stmt->fetch()['count'];
        
        if ($stats['total_logins'] > 0) {
            $stats['login_success_rate'] = round(($stats['successful_logins'] / $stats['total_logins']) * 100, 2);
        }
        
        // ===== ACTIVITY STATISTICS =====
        $stats['total_activity'] = $stats['total_logins'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM login_attempts WHERE DATE(attempt_time) = CURDATE()");
        $stats['activity_today'] = $stmt->fetch()['count'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM login_attempts WHERE attempt_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $stats['activity_week'] = $stmt->fetch()['count'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM login_attempts WHERE attempt_time >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $stats['activity_month'] = $stmt->fetch()['count'];
        
        // ===== USER GROWTH (Last 30 Days) =====
        $stmt = $pdo->query("
            SELECT 
                DATE(created_at) as date,
                COUNT(*) as count
            FROM users 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date ASC
        ");
        $user_growth = $stmt->fetchAll();
        
        // Fill in missing dates
        $start_date = new DateTime('-30 days');
        $end_date = new DateTime('today');
        $date_range = [];
        $current = clone $start_date;
        
        while ($current <= $end_date) {
            $date_key = $current->format('Y-m-d');
            $date_range[$date_key] = 0;
            $current->modify('+1 day');
        }
        
        foreach ($user_growth as $row) {
            if (isset($date_range[$row['date']])) {
                $date_range[$row['date']] = (int)$row['count'];
            }
        }
        
        $cumulative = 0;
        foreach ($date_range as $date => $count) {
            $cumulative += $count;
            $stats['user_growth'][] = [
                'date' => $date,
                'date_label' => date('M d', strtotime($date)),
                'new_users' => $count,
                'total_users' => $cumulative
            ];
        }
        
        // ===== LOGIN ACTIVITY (Last 7 Days) =====
        $stmt = $pdo->query("
            SELECT 
                DATE(attempt_time) as date,
                COUNT(*) as total,
                SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful,
                SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failed
            FROM login_attempts 
            WHERE attempt_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY DATE(attempt_time)
            ORDER BY date ASC
        ");
        $login_activity = $stmt->fetchAll();
        
        // Fill in missing dates
        $start_date = new DateTime('-7 days');
        $end_date = new DateTime('today');
        $login_range = [];
        $current = clone $start_date;
        
        while ($current <= $end_date) {
            $date_key = $current->format('Y-m-d');
            $login_range[$date_key] = ['total' => 0, 'successful' => 0, 'failed' => 0];
            $current->modify('+1 day');
        }
        
        foreach ($login_activity as $row) {
            if (isset($login_range[$row['date']])) {
                $login_range[$row['date']] = [
                    'total' => (int)$row['total'],
                    'successful' => (int)$row['successful'],
                    'failed' => (int)$row['failed']
                ];
            }
        }
        
        foreach ($login_range as $date => $data) {
            $stats['login_activity'][] = [
                'date' => $date,
                'date_label' => date('M d', strtotime($date)),
                'total' => $data['total'],
                'successful' => $data['successful'],
                'failed' => $data['failed']
            ];
        }
        
        // ===== ROLE DISTRIBUTION =====
        $stmt = $pdo->query("
            SELECT role, COUNT(*) as count 
            FROM users 
            GROUP BY role 
            ORDER BY count DESC
        ");
        $stats['role_distribution'] = $stmt->fetchAll();
        
        // ===== DEPARTMENT DISTRIBUTION =====
        $stmt = $pdo->query("
            SELECT 
                COALESCE(department, 'Unassigned') as department,
                COUNT(*) as count 
            FROM users 
            GROUP BY department 
            ORDER BY count DESC 
            LIMIT 10
        ");
        $stats['department_distribution'] = $stmt->fetchAll();
        
        // ===== HOURLY ACTIVITY =====
        $stmt = $pdo->query("
            SELECT 
                HOUR(attempt_time) as hour,
                COUNT(*) as count,
                SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful,
                SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failed
            FROM login_attempts 
            WHERE attempt_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY HOUR(attempt_time)
            ORDER BY hour ASC
        ");
        $hourly_activity = $stmt->fetchAll();
        
        // Fill in all 24 hours
        $hourly_data = [];
        for ($i = 0; $i < 24; $i++) {
            $hourly_data[$i] = ['total' => 0, 'successful' => 0, 'failed' => 0];
        }
        
        foreach ($hourly_activity as $row) {
            $hour = (int)$row['hour'];
            $hourly_data[$hour] = [
                'total' => (int)$row['count'],
                'successful' => (int)$row['successful'],
                'failed' => (int)$row['failed']
            ];
        }
        
        foreach ($hourly_data as $hour => $data) {
            $stats['hourly_activity'][] = [
                'hour' => $hour,
                'hour_label' => date('h A', mktime($hour, 0, 0, 1, 1, 2024)),
                'total' => $data['total'],
                'successful' => $data['successful'],
                'failed' => $data['failed']
            ];
        }
        
        // ===== WEEKLY ACTIVITY =====
        $stmt = $pdo->query("
            SELECT 
                DAYNAME(attempt_time) as day,
                COUNT(*) as count,
                SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful,
                SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failed
            FROM login_attempts 
            WHERE attempt_time >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DAYNAME(attempt_time)
            ORDER BY 
                FIELD(DAYNAME(attempt_time), 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')
        ");
        $weekly_activity = $stmt->fetchAll();
        
        $day_order = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $weekly_data = [];
        foreach ($day_order as $day) {
            $weekly_data[$day] = ['total' => 0, 'successful' => 0, 'failed' => 0];
        }
        
        foreach ($weekly_activity as $row) {
            if (isset($weekly_data[$row['day']])) {
                $weekly_data[$row['day']] = [
                    'total' => (int)$row['count'],
                    'successful' => (int)$row['successful'],
                    'failed' => (int)$row['failed']
                ];
            }
        }
        
        foreach ($weekly_data as $day => $data) {
            $stats['weekly_activity'][] = [
                'day' => $day,
                'total' => $data['total'],
                'successful' => $data['successful'],
                'failed' => $data['failed']
            ];
        }
        
        // ===== MONTHLY GROWTH =====
        $stmt = $pdo->query("
            SELECT 
                DATE_FORMAT(created_at, '%Y-%m') as month,
                COUNT(*) as count
            FROM users 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
            GROUP BY DATE_FORMAT(created_at, '%Y-%m')
            ORDER BY month ASC
        ");
        $monthly_growth = $stmt->fetchAll();
        
        $monthly_data = [];
        $current = new DateTime('-11 months');
        $end = new DateTime('now');
        $current->modify('first day of this month');
        
        while ($current <= $end) {
            $month_key = $current->format('Y-m');
            $monthly_data[$month_key] = 0;
            $current->modify('+1 month');
        }
        
        foreach ($monthly_growth as $row) {
            if (isset($monthly_data[$row['month']])) {
                $monthly_data[$row['month']] = (int)$row['count'];
            }
        }
        
        $cumulative_monthly = 0;
        foreach ($monthly_data as $month => $count) {
            $cumulative_monthly += $count;
            $stats['monthly_growth'][] = [
                'month' => $month,
                'month_label' => date('M Y', strtotime($month . '-01')),
                'new_users' => $count,
                'total_users' => $cumulative_monthly
            ];
        }
        
    } catch (PDOException $e) {
        error_log("Error fetching analytics data: " . $e->getMessage());
    }
}

// Role labels for display
$roleLabels = [
    'admin' => 'Administrator',
    'doctor' => 'Doctor',
    'nurse' => 'Nurse',
    'pharmacist' => 'Pharmacist',
    'lab' => 'Lab Technician',
    'reception' => 'Receptionist',
    'billing' => 'Billing Officer',
    'patient' => 'Patient'
];

$roleColors = [
    'admin' => '#2a5c9a',
    'doctor' => '#0e7c7b',
    'nurse' => '#3e8e5a',
    'pharmacist' => '#7c4fa3',
    'lab' => '#1b8aa0',
    'reception' => '#c97a2e',
    'billing' => '#5c6770',
    'patient' => '#c9534f'
];

$roleIcons = [
    'admin' => 'fa-user-shield',
    'doctor' => 'fa-user-md',
    'nurse' => 'fa-user-nurse',
    'pharmacist' => 'fa-prescription-bottle',
    'lab' => 'fa-flask',
    'reception' => 'fa-headset',
    'billing' => 'fa-calculator',
    'patient' => 'fa-user-injured'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - Carepoint HMS</title>
    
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
            --warning: #f0ad4e;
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
        <div class="header">
            <div class="header-left">
                <i class="fas fa-hospital brand-icon"></i>
                <h1>Carepoint <span>Admin</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <?php echo htmlspecialchars($admin_name); ?> · <?php echo htmlspecialchars($admin_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-chart-line"></i>
                    <div>
                        <h2>Analytics Dashboard</h2>
                        <p class="subtitle">Comprehensive system analytics and insights</p>
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" onclick="window.location.reload()">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
            </div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-users"></i> Total Users</h3>
                    <i class="fas fa-users" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_users']); ?></div>
                <div class="sub-text"><?php echo $stats['active_users']; ?> active</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-user-plus"></i> New Users</h3>
                    <i class="fas fa-user-plus" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['new_users_today']); ?></div>
                <div class="sub-text">Today · <?php echo number_format($stats['new_users_week']); ?> this week</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-sign-in-alt"></i> Total Logins</h3>
                    <i class="fas fa-sign-in-alt" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_logins']); ?></div>
                <div class="sub-text"><?php echo $stats['login_success_rate']; ?>% success rate</div>
            </div>

            <div class="stat-card" style="border-left-color: #c97a2e;">
                <div class="stat-header">
                    <h3><i class="fas fa-activity"></i> Activity</h3>
                    <i class="fas fa-activity" style="color: #c97a2e;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['activity_today']); ?></div>
                <div class="sub-text">Today · <?php echo number_format($stats['activity_week']); ?> this week</div>
            </div>

            <div class="stat-card" style="border-left-color: #3e8e5a;">
                <div class="stat-header">
                    <h3><i class="fas fa-building"></i> Departments</h3>
                    <i class="fas fa-building" style="color: #3e8e5a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_departments']); ?></div>
                <div class="sub-text"><?php echo $stats['active_departments']; ?> active</div>
            </div>
        </div>

        <!-- Charts Row 1 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-line"></i> User Growth (Last 30 Days)</h3>
                <div class="chart-container-tall">
                    <canvas id="growthChart"></canvas>
                </div>
            </div>

            <div class="chart-box">
                <h3><i class="fas fa-chart-bar"></i> Login Activity (Last 7 Days)</h3>
                <div class="chart-container-tall">
                    <canvas id="loginChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Charts Row 2 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-chart-doughnut"></i> User Distribution by Role</h3>
                <div class="chart-container">
                    <canvas id="roleChart"></canvas>
                </div>
            </div>

            <div class="chart-box">
                <h3><i class="fas fa-chart-pie"></i> Users by Department</h3>
                <div class="chart-container">
                    <canvas id="departmentChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Charts Row 3 -->
        <div class="chart-grid">
            <div class="chart-box">
                <h3><i class="fas fa-clock"></i> Hourly Activity (Last 7 Days)</h3>
                <div class="chart-container">
                    <canvas id="hourlyChart"></canvas>
                </div>
            </div>

            <div class="chart-box">
                <h3><i class="fas fa-calendar-week"></i> Weekly Activity (Last 30 Days)</h3>
                <div class="chart-container">
                    <canvas id="weeklyChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Monthly Growth -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-calendar-alt"></i>
                    <div>
                        <h2>Monthly User Growth</h2>
                        <p class="subtitle">User registration trends over the last 12 months</p>
                    </div>
                </div>
            </div>
            <div class="chart-container" style="height: 300px;">
                <canvas id="monthlyChart"></canvas>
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
            const roleColors = <?php echo json_encode($roleColors); ?>;
            const roleLabels = <?php echo json_encode($roleLabels); ?>;

            // ===== 1. User Growth Chart =====
            const growthData = <?php 
                $labels = [];
                $newUsers = [];
                $totalUsers = [];
                foreach ($stats['user_growth'] as $day) {
                    $labels[] = $day['date_label'];
                    $newUsers[] = $day['new_users'];
                    $totalUsers[] = $day['total_users'];
                }
                echo json_encode(['labels' => $labels, 'newUsers' => $newUsers, 'totalUsers' => $totalUsers]);
            ?>;
            
            if (growthData.labels.length > 0) {
                new Chart(document.getElementById('growthChart'), {
                    type: 'line',
                    data: {
                        labels: growthData.labels,
                        datasets: [
                            {
                                label: 'New Users',
                                data: growthData.newUsers,
                                borderColor: '#0e7c7b',
                                backgroundColor: 'rgba(14, 124, 123, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#0e7c7b',
                                yAxisID: 'y'
                            },
                            {
                                label: 'Total Users',
                                data: growthData.totalUsers,
                                borderColor: '#2a5c9a',
                                backgroundColor: 'rgba(42, 92, 154, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#2a5c9a',
                                borderDash: [5, 5],
                                yAxisID: 'y'
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                                labels: {
                                    usePointStyle: true,
                                    pointStyle: 'circle',
                                    padding: 12
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1
                                }
                            }
                        }
                    }
                });
            }

            // ===== 2. Login Activity Chart =====
            const loginData = <?php 
                $labels = [];
                $successful = [];
                $failed = [];
                foreach ($stats['login_activity'] as $day) {
                    $labels[] = $day['date_label'];
                    $successful[] = $day['successful'];
                    $failed[] = $day['failed'];
                }
                echo json_encode(['labels' => $labels, 'successful' => $successful, 'failed' => $failed]);
            ?>;
            
            if (loginData.labels.length > 0) {
                new Chart(document.getElementById('loginChart'), {
                    type: 'bar',
                    data: {
                        labels: loginData.labels,
                        datasets: [
                            {
                                label: 'Successful',
                                data: loginData.successful,
                                backgroundColor: 'rgba(47, 158, 100, 0.7)',
                                borderColor: '#2f9e64',
                                borderWidth: 1,
                                borderRadius: 4
                            },
                            {
                                label: 'Failed',
                                data: loginData.failed,
                                backgroundColor: 'rgba(220, 53, 69, 0.7)',
                                borderColor: '#dc3545',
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
                                labels: {
                                    usePointStyle: true,
                                    pointStyle: 'circle',
                                    padding: 12
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1
                                }
                            },
                            x: {
                                grid: { display: false }
                            }
                        }
                    }
                });
            }

            // ===== 3. Role Distribution Chart =====
            const roleData = <?php 
                $labels = [];
                $data = [];
                $colors = [];
                foreach ($stats['role_distribution'] as $role) {
                    $labels[] = $roleLabels[$role['role']] ?? ucfirst($role['role']);
                    $data[] = $role['count'];
                    $colors[] = $roleColors[$role['role']] ?? '#5c6770';
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => $colors]);
            ?>;
            
            if (roleData.labels.length > 0) {
                new Chart(document.getElementById('roleChart'), {
                    type: 'doughnut',
                    data: {
                        labels: roleData.labels,
                        datasets: [{
                            data: roleData.data,
                            backgroundColor: roleData.colors,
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
                                labels: {
                                    padding: 10,
                                    usePointStyle: true,
                                    pointStyle: 'circle'
                                }
                            }
                        }
                    }
                });
            }

            // ===== 4. Department Distribution Chart =====
            const deptData = <?php 
                $labels = [];
                $data = [];
                $colors = [
                    '#0e7c7b', '#2a5c9a', '#3e8e5a', '#7c4fa3', 
                    '#c97a2e', '#1b8aa0', '#5c6770', '#c9534f',
                    '#f0ad4e', '#5cb85c'
                ];
                foreach ($stats['department_distribution'] as $dept) {
                    $labels[] = $dept['department'] ?? 'Unassigned';
                    $data[] = $dept['count'];
                }
                echo json_encode(['labels' => $labels, 'data' => $data, 'colors' => array_slice($colors, 0, count($labels))]);
            ?>;
            
            if (deptData.labels.length > 0) {
                new Chart(document.getElementById('departmentChart'), {
                    type: 'pie',
                    data: {
                        labels: deptData.labels,
                        datasets: [{
                            data: deptData.data,
                            backgroundColor: deptData.colors,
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
                                labels: {
                                    padding: 10,
                                    usePointStyle: true,
                                    pointStyle: 'circle'
                                }
                            }
                        }
                    }
                });
            }

            // ===== 5. Hourly Activity Chart =====
            const hourlyData = <?php 
                $labels = [];
                $successful = [];
                $failed = [];
                foreach ($stats['hourly_activity'] as $hour) {
                    $labels[] = $hour['hour_label'];
                    $successful[] = $hour['successful'];
                    $failed[] = $hour['failed'];
                }
                echo json_encode(['labels' => $labels, 'successful' => $successful, 'failed' => $failed]);
            ?>;
            
            if (hourlyData.labels.length > 0) {
                new Chart(document.getElementById('hourlyChart'), {
                    type: 'line',
                    data: {
                        labels: hourlyData.labels,
                        datasets: [
                            {
                                label: 'Successful',
                                data: hourlyData.successful,
                                borderColor: '#2f9e64',
                                backgroundColor: 'rgba(47, 158, 100, 0.1)',
                                fill: true,
                                tension: 0.4,
                                pointRadius: 3,
                                pointBackgroundColor: '#2f9e64'
                            },
                            {
                                label: 'Failed',
                                data: hourlyData.failed,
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
                                labels: {
                                    usePointStyle: true,
                                    pointStyle: 'circle',
                                    padding: 10
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1
                                }
                            },
                            x: {
                                grid: { display: false }
                            }
                        }
                    }
                });
            }

            // ===== 6. Weekly Activity Chart =====
            const weeklyData = <?php 
                $labels = [];
                $successful = [];
                $failed = [];
                foreach ($stats['weekly_activity'] as $day) {
                    $labels[] = $day['day'];
                    $successful[] = $day['successful'];
                    $failed[] = $day['failed'];
                }
                echo json_encode(['labels' => $labels, 'successful' => $successful, 'failed' => $failed]);
            ?>;
            
            if (weeklyData.labels.length > 0) {
                new Chart(document.getElementById('weeklyChart'), {
                    type: 'bar',
                    data: {
                        labels: weeklyData.labels,
                        datasets: [
                            {
                                label: 'Successful',
                                data: weeklyData.successful,
                                backgroundColor: 'rgba(47, 158, 100, 0.7)',
                                borderColor: '#2f9e64',
                                borderWidth: 1,
                                borderRadius: 4
                            },
                            {
                                label: 'Failed',
                                data: weeklyData.failed,
                                backgroundColor: 'rgba(220, 53, 69, 0.7)',
                                borderColor: '#dc3545',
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
                                labels: {
                                    usePointStyle: true,
                                    pointStyle: 'circle',
                                    padding: 10
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1
                                }
                            },
                            x: {
                                grid: { display: false }
                            }
                        }
                    }
                });
            }

            // ===== 7. Monthly Growth Chart =====
            const monthlyData = <?php 
                $labels = [];
                $newUsers = [];
                $totalUsers = [];
                foreach ($stats['monthly_growth'] as $month) {
                    $labels[] = $month['month_label'];
                    $newUsers[] = $month['new_users'];
                    $totalUsers[] = $month['total_users'];
                }
                echo json_encode(['labels' => $labels, 'newUsers' => $newUsers, 'totalUsers' => $totalUsers]);
            ?>;
            
            if (monthlyData.labels.length > 0) {
                new Chart(document.getElementById('monthlyChart'), {
                    type: 'bar',
                    data: {
                        labels: monthlyData.labels,
                        datasets: [
                            {
                                label: 'New Users',
                                data: monthlyData.newUsers,
                                backgroundColor: 'rgba(14, 124, 123, 0.7)',
                                borderColor: '#0e7c7b',
                                borderWidth: 1,
                                borderRadius: 4
                            },
                            {
                                label: 'Total Users',
                                data: monthlyData.totalUsers,
                                backgroundColor: 'rgba(42, 92, 154, 0.7)',
                                borderColor: '#2a5c9a',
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
                                labels: {
                                    usePointStyle: true,
                                    pointStyle: 'rect',
                                    padding: 12
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1
                                }
                            },
                            x: {
                                grid: { display: false }
                            }
                        }
                    }
                });
            }

            // Show welcome toast
            showToast('Analytics Loaded', 'All analytics data has been loaded successfully.', 'success', 3000);
        });
    </script>
</body>
</html>