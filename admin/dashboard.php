<?php
// admin/dashboard.php - Optimized Admin Dashboard

// Start session if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login - redirect if not logged in
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

// Check role - redirect if not admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../dashboard.php");
    exit;
}

// Get user info from session
$full_name = $_SESSION['full_name'] ?? 'Administrator';
$user_id = $_SESSION['user_identifier'] ?? 'ADM-0001';
$email = $_SESSION['email'] ?? 'admin@carepoint.com';

// Initialize stats with default values (in case database fails)
$stats = [
    'total_users' => 0,
    'active_users' => 0,
    'inactive_users' => 0,
    'admin_users' => 0,
    'doctor_users' => 0,
    'nurse_users' => 0,
    'pharmacist_users' => 0,
    'lab_users' => 0,
    'reception_users' => 0,
    'billing_users' => 0,
    'patient_users' => 0,
    'recent_logins' => []
];

// Try to connect to database
try {
    // Include config
    require_once __DIR__ . '/../config.php';
    $pdo = getDBConnection();
    
    if ($pdo) {
        // Get total users
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM users");
        $result = $stmt->fetch();
        $stats['total_users'] = $result ? (int)$result['total'] : 0;
        
        // Get active users
        $stmt = $pdo->query("SELECT COUNT(*) as active FROM users WHERE is_active = 1");
        $result = $stmt->fetch();
        $stats['active_users'] = $result ? (int)$result['active'] : 0;
        
        // Calculate inactive
        $stats['inactive_users'] = $stats['total_users'] - $stats['active_users'];
        
        // Get users by role
        $roleCounts = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
        if ($roleCounts) {
            while ($row = $roleCounts->fetch()) {
                $roleKey = $row['role'] . '_users';
                $stats[$roleKey] = (int)$row['count'];
            }
        }
        
        // Get recent logins (last 5)
        $stmt = $pdo->query("
            SELECT user_id, full_name, role, last_login 
            FROM users 
            WHERE last_login IS NOT NULL 
            ORDER BY last_login DESC 
            LIMIT 5
        ");
        if ($stmt) {
            $stats['recent_logins'] = $stmt->fetchAll();
        }
    }
} catch (Exception $e) {
    error_log("Dashboard error: " . $e->getMessage());
    // Continue with default stats
}

// Role configuration
$roleLabels = [
    'admin' => 'Administrators',
    'doctor' => 'Doctors',
    'nurse' => 'Nurses',
    'pharmacist' => 'Pharmacists',
    'lab' => 'Lab Technicians',
    'reception' => 'Receptionists',
    'billing' => 'Billing Staff',
    'patient' => 'Patients'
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Carepoint HMS</title>

    <link rel="icon" type="image/x-icon" href="../favicon.ico">
    <link rel="shortcut icon" href="../favicon.ico">
    
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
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
            --radius-lg: 18px;
            --radius-md: 12px;
            --radius-sm: 8px;
            --shadow-card: 0 24px 60px -28px rgba(8, 26, 38, 0.35);
            --font-display: 'Manrope', system-ui, sans-serif;
            --font-body: 'Inter', system-ui, sans-serif;
            --font-mono: 'JetBrains Mono', ui-monospace, monospace;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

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

        /* Header */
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

        .header-left h1 span {
            color: #8fb9b6;
            font-weight: 500;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .header-right .user-info {
            font-size: 14px;
            opacity: 0.8;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .header-right .user-info i {
            color: #0e7c7b;
        }

        .logout-btn {
            background: #e2625f;
            color: white;
            padding: 8px 20px;
            border-radius: var(--radius-sm);
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            transition: background 0.2s, transform 0.1s;
            display: flex;
            align-items: center;
            gap: 8px;
            border: none;
            cursor: pointer;
        }

        .logout-btn:hover {
            background: #c9534f;
            transform: translateY(-1px);
        }

        .logout-btn i {
            font-size: 14px;
        }

        /* Welcome Card */
        .welcome-card {
            background: var(--card);
            padding: 24px 30px;
            border-radius: var(--radius-md);
            margin-bottom: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            border-left: 4px solid var(--accent);
        }

        .welcome-card h2 {
            font-family: var(--font-display);
            font-weight: 700;
            color: var(--navy-900);
            margin-bottom: 8px;
            font-size: 22px;
        }

        .welcome-card h2 i {
            color: var(--accent);
            margin-right: 10px;
        }

        .welcome-card p {
            color: var(--ink-soft);
            font-size: 14px;
        }

        .welcome-card .badge {
            display: inline-block;
            background: var(--accent-soft);
            color: var(--accent-dark);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-top: 8px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: var(--card);
            padding: 20px 24px;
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
            margin-bottom: 8px;
        }

        .stat-card .stat-header i {
            font-size: 24px;
            color: var(--accent);
            opacity: 0.6;
        }

        .stat-card h3 {
            color: var(--ink-soft);
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-card .number {
            font-family: var(--font-display);
            font-size: 32px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .stat-card .sub-text {
            font-size: 12px;
            color: var(--ink-faint);
            margin-top: 4px;
        }

        /* Role Stats */
        .role-stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }

        .role-stat-card {
            background: var(--card);
            padding: 16px 20px;
            border-radius: var(--radius-sm);
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            display: flex;
            align-items: center;
            gap: 14px;
            transition: transform 0.2s;
        }

        .role-stat-card:hover {
            transform: translateY(-2px);
        }

        .role-stat-card .role-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 18px;
            flex-shrink: 0;
        }

        .role-stat-card .role-info {
            flex: 1;
        }

        .role-stat-card .role-info .role-name {
            font-size: 12px;
            color: var(--ink-soft);
            font-weight: 500;
        }

        .role-stat-card .role-info .role-count {
            font-family: var(--font-display);
            font-size: 20px;
            font-weight: 700;
            color: var(--navy-900);
        }

        /* Quick Actions */
        .quick-actions {
            background: var(--card);
            padding: 24px 30px;
            border-radius: var(--radius-md);
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            margin-bottom: 24px;
        }

        .quick-actions h3 {
            font-family: var(--font-display);
            font-weight: 700;
            color: var(--navy-900);
            margin-bottom: 16px;
            font-size: 18px;
        }

        .quick-actions h3 i {
            color: var(--accent);
            margin-right: 10px;
        }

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

        .action-btn i {
            font-size: 16px;
        }

        .action-btn.green { background: var(--accent-dark); }
        .action-btn.green:hover { background: var(--accent); }
        .action-btn.blue { background: #2a5c9a; }
        .action-btn.blue:hover { background: #1e4a7a; }
        .action-btn.gray { background: #5c6770; }
        .action-btn.gray:hover { background: #4a545c; }
        .action-btn.purple { background: #7c4fa3; }
        .action-btn.purple:hover { background: #6a3f8a; }
        .action-btn.orange { background: #c97a2e; }
        .action-btn.orange:hover { background: #b06a26; }

        /* Recent Logins */
        .recent-logins {
            background: var(--card);
            padding: 24px 30px;
            border-radius: var(--radius-md);
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .recent-logins h3 {
            font-family: var(--font-display);
            font-weight: 700;
            color: var(--navy-900);
            margin-bottom: 16px;
            font-size: 18px;
        }

        .recent-logins h3 i {
            color: var(--accent);
            margin-right: 10px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .recent-logins table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .recent-logins table th {
            text-align: left;
            padding: 12px 16px;
            background: var(--surface);
            color: var(--ink-soft);
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid var(--line);
        }

        .recent-logins table td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--line-soft);
            color: var(--ink);
        }

        .recent-logins table tr:hover td {
            background: var(--surface);
        }

        .recent-logins .role-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            color: white;
        }

        .recent-logins .status-online {
            color: var(--good);
        }

        .recent-logins .status-offline {
            color: var(--ink-faint);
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

        /* Toast Notifications */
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

        .toast.show {
            transform: translateY(0);
            opacity: 1;
        }

        .toast.hide {
            transform: translateY(-20px);
            opacity: 0;
        }

        .toast.error { border-left-color: var(--error); }
        .toast.success { border-left-color: var(--good); }
        .toast.warning { border-left-color: #f0ad4e; }

        .toast-icon {
            flex-shrink: 0;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }

        .toast.error .toast-icon { background: var(--error-bg); color: var(--error); }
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
        .toast.warning .toast-progress { background: #f0ad4e; }

        /* Dialog */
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

        .dialog-overlay.active { display: flex; }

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
        .dialog-icon.error { background: var(--error-bg); color: var(--error); }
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

        /* Responsive */
        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .role-stats-grid { grid-template-columns: repeat(2, 1fr); }
            .action-grid { grid-template-columns: 1fr; }
            .dialog-buttons { flex-direction: column; }
        }

        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
            .role-stats-grid { grid-template-columns: 1fr; }
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
            .welcome-card { padding: 16px 20px; }
        }
    </style>
</head>
<body>
    <!-- Toast Container -->
    <div class="toast-container" id="toastContainer"></div>

    <!-- Dialog -->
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
                <h1>Carepoint <span>Admin</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <?php echo htmlspecialchars($full_name); ?> · <?php echo htmlspecialchars($user_id); ?>
                </span>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- Welcome -->
        <div class="welcome-card">
            <h2><i class="fas fa-hand-wave"></i> Welcome, <?php echo htmlspecialchars($full_name); ?>!</h2>
            <p>
                <i class="fas fa-id-card"></i> 
                <strong><?php echo htmlspecialchars($user_id); ?></strong> · 
                <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($email); ?>
            </p>
            <span class="badge"><i class="fas fa-shield-alt"></i> Administrator Access</span>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-users"></i> Total Users</h3>
                    <i class="fas fa-users" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo $stats['total_users']; ?></div>
                <div class="sub-text">Registered accounts</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-user-check"></i> Active Users</h3>
                    <i class="fas fa-user-check" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo $stats['active_users']; ?></div>
                <div class="sub-text">Currently active accounts</div>
            </div>

            <div class="stat-card" style="border-left-color: #c97a2e;">
                <div class="stat-header">
                    <h3><i class="fas fa-user-slash"></i> Inactive Users</h3>
                    <i class="fas fa-user-slash" style="color: #c97a2e;"></i>
                </div>
                <div class="number"><?php echo $stats['inactive_users']; ?></div>
                <div class="sub-text">Deactivated accounts</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-shield-alt"></i> System Status</h3>
                    <i class="fas fa-check-circle" style="color: var(--good);"></i>
                </div>
                <div class="number" style="font-size: 20px;">✅ Online</div>
                <div class="sub-text">All systems operational</div>
            </div>
        </div>

        <!-- Role Stats -->
        <div class="role-stats-grid">
            <?php foreach ($roleLabels as $role => $label): 
                $count = $stats[$role . '_users'] ?? 0;
                $icon = $roleIcons[$role] ?? 'fa-user';
                $color = $roleColors[$role] ?? '#5c6770';
            ?>
            <div class="role-stat-card">
                <div class="role-icon" style="background: <?php echo $color; ?>;">
                    <i class="fas <?php echo $icon; ?>"></i>
                </div>
                <div class="role-info">
                    <div class="role-name"><?php echo $label; ?></div>
                    <div class="role-count"><?php echo $count; ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
            <div class="action-grid">
                <a href="departments.php" class="action-btn orange">
    <i class="fas fa-building"></i> Manage Departments
</a>
                <a href="users.php" class="action-btn blue">
                    <i class="fas fa-users"></i> User Management
                </a>
                <a href="reports.php" class="action-btn purple">
                    <i class="fas fa-chart-bar"></i> System Reports
                </a>
                <a href="settings.php" class="action-btn orange">
                    <i class="fas fa-cog"></i> System Settings
                </a>
                <a href="audit.php" class="action-btn gray">
                    <i class="fas fa-clipboard-list"></i> Audit Logs
                </a>
                <a href="analytics.php" class="action-btn">
                    <i class="fas fa-database"></i> Analytics
                </a>
            </div>
        </div>

        <!-- Recent Logins -->
        <div class="recent-logins">
            <h3><i class="fas fa-clock"></i> Recent User Activity</h3>
            <div class="table-wrapper">
                <?php if (count($stats['recent_logins']) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th><i class="fas fa-user"></i> User</th>
                            <th><i class="fas fa-id-badge"></i> ID</th>
                            <th><i class="fas fa-user-tag"></i> Role</th>
                            <th><i class="fas fa-clock"></i> Last Login</th>
                            <th><i class="fas fa-circle"></i> Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats['recent_logins'] as $login): 
                            $roleColor = $roleColors[$login['role']] ?? '#5c6770';
                        ?>
                        <tr>
                            <td><i class="fas fa-user-circle" style="color: <?php echo $roleColor; ?>;"></i> <?php echo htmlspecialchars($login['full_name']); ?></td>
                            <td><code style="background: var(--surface); padding: 2px 8px; border-radius: 4px; font-size: 12px;"><?php echo htmlspecialchars($login['user_id']); ?></code></td>
                            <td><span class="role-badge" style="background: <?php echo $roleColor; ?>;"><?php echo ucfirst($login['role']); ?></span></td>
                            <td><?php echo date('M d, Y H:i', strtotime($login['last_login'])); ?></td>
                            <td><span class="status-online"><i class="fas fa-circle"></i> Online</span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-user-clock"></i>
                    <p>No recent user activity found.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // ============================================
        // TOAST NOTIFICATION
        // ============================================
        function showToast(title, message, type = 'error', duration = 3000) {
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
        // CONFIRMATION DIALOG
        // ============================================
        function showConfirmDialog(title, message, type = 'warning', confirmText = 'Confirm', cancelText = 'Cancel') {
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
                messageEl.textContent = message;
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
        // LOGOUT HANDLER
        // ============================================
        document.getElementById('logoutBtn').addEventListener('click', async function(e) {
            e.preventDefault();
            
            const confirmed = await showConfirmDialog(
                'Confirm Logout',
                'Are you sure you want to logout? You will be redirected to the login page.',
                'warning',
                'Logout',
                'Cancel'
            );
            
            if (confirmed) {
                window.location.href = '../logout.php';
            }
        });

        // ============================================
        // WELCOME TOAST
        // ============================================
        window.addEventListener('DOMContentLoaded', function() {
            const user = '<?php echo htmlspecialchars($full_name); ?>';
            showToast('Welcome Back', `Hello ${user}! You have administrator access.`, 'success', 3000);
        });
    </script>
</body>
</html>