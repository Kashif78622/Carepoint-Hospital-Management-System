<?php
// doctor/dashboard.php - Doctor Dashboard with Real Data

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'doctor') {
    header("Location: ../dashboard.php");
    exit;
}

$doctor_name = $_SESSION['full_name'] ?? 'Doctor';
$doctor_id = $_SESSION['user_identifier'] ?? 'DR-0000';
$doctor_email = $_SESSION['email'] ?? 'doctor@carepoint.com';
$doctor_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

// Get database connection
$pdo = getDBConnection();

// Initialize statistics
$stats = [
    'total_patients' => 0,
    'today_appointments' => 0,
    'pending_appointments' => 0,
    'completed_appointments' => 0,
    'total_prescriptions' => 0,
    'pending_lab_results' => 0,
    'recent_patients' => [],
    'today_schedule' => [],
    'pending_tasks' => []
];

if ($pdo) {
    try {
        // ===== TOTAL PATIENTS =====
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM patients WHERE created_by = ?");
        $stmt->execute([$doctor_user_id]);
        $stats['total_patients'] = $stmt->fetch()['total'];

        // ===== TODAY'S APPOINTMENTS =====
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status IN ('Scheduled', 'In Progress') THEN 1 ELSE 0 END) as pending
            FROM appointments 
            WHERE doctor_id = ? AND appointment_date = CURDATE()
        ");
        $stmt->execute([$doctor_user_id]);
        $apt_stats = $stmt->fetch();
        
        $stats['today_appointments'] = $apt_stats['total'] ?? 0;
        $stats['completed_appointments'] = $apt_stats['completed'] ?? 0;
        $stats['pending_appointments'] = $apt_stats['pending'] ?? 0;

        // ===== TOTAL PRESCRIPTIONS =====
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM prescriptions WHERE doctor_id = ?");
        $stmt->execute([$doctor_user_id]);
        $stats['total_prescriptions'] = $stmt->fetch()['total'];

        // ===== PENDING LAB RESULTS =====
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total 
            FROM lab_results 
            WHERE doctor_id = ? AND status = 'Pending'
        ");
        $stmt->execute([$doctor_user_id]);
        $stats['pending_lab_results'] = $stmt->fetch()['total'];

        // ===== TODAY'S SCHEDULE =====
        $stmt = $pdo->prepare("
            SELECT 
                a.appointment_time,
                p.full_name as patient_name,
                a.type,
                a.status
            FROM appointments a
            JOIN patients p ON a.patient_id = p.id
            WHERE a.doctor_id = ? AND a.appointment_date = CURDATE()
            ORDER BY a.appointment_time ASC
        ");
        $stmt->execute([$doctor_user_id]);
        $schedule = $stmt->fetchAll();
        
        foreach ($schedule as $row) {
            $stats['today_schedule'][] = [
                'time' => date('h:i A', strtotime($row['appointment_time'])),
                'patient' => $row['patient_name'],
                'type' => $row['type'],
                'status' => $row['status']
            ];
        }

        // ===== RECENT PATIENTS =====
        $stmt = $pdo->prepare("
            SELECT 
                p.patient_id,
                p.full_name,
                p.date_of_birth,
                p.blood_group,
                MAX(a.appointment_date) as last_visit
            FROM patients p
            LEFT JOIN appointments a ON p.id = a.patient_id AND a.doctor_id = ?
            WHERE p.created_by = ?
            GROUP BY p.id
            ORDER BY last_visit DESC, p.created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$doctor_user_id, $doctor_user_id]);
        $patients = $stmt->fetchAll();
        
        foreach ($patients as $patient) {
            // Calculate age
            $age = '';
            if ($patient['date_of_birth']) {
                $dob = new DateTime($patient['date_of_birth']);
                $now = new DateTime();
                $age = $dob->diff($now)->y . ' years';
            }
            
            $stats['recent_patients'][] = [
                'id' => $patient['patient_id'],
                'name' => $patient['full_name'],
                'age' => $age,
                'blood_group' => $patient['blood_group'] ?? 'N/A',
                'last_visit' => $patient['last_visit'] ?? 'Never'
            ];
        }

        // ===== PENDING TASKS (from lab results and appointments) =====
        // Get pending lab results
        $stmt = $pdo->prepare("
            SELECT 
                'Lab Result' as type,
                CONCAT('Review lab results for ', p.full_name) as task,
                'High' as priority,
                lr.id as task_id
            FROM lab_results lr
            JOIN patients p ON lr.patient_id = p.id
            WHERE lr.doctor_id = ? AND lr.status = 'Pending'
            LIMIT 5
        ");
        $stmt->execute([$doctor_user_id]);
        $lab_tasks = $stmt->fetchAll();
        
        // Get pending appointments
        $stmt = $pdo->prepare("
            SELECT 
                'Appointment' as type,
                CONCAT('Follow-up with ', p.full_name) as task,
                'Medium' as priority,
                a.id as task_id
            FROM appointments a
            JOIN patients p ON a.patient_id = p.id
            WHERE a.doctor_id = ? AND a.status = 'Scheduled' AND a.appointment_date > CURDATE()
            LIMIT 3
        ");
        $stmt->execute([$doctor_user_id]);
        $appointment_tasks = $stmt->fetchAll();
        
        // Combine tasks
        $all_tasks = array_merge($lab_tasks, $appointment_tasks);
        
        // Sort by priority
        $priority_order = ['High' => 1, 'Medium' => 2, 'Low' => 3];
        usort($all_tasks, function($a, $b) use ($priority_order) {
            return $priority_order[$a['priority']] - $priority_order[$b['priority']];
        });
        
        foreach ($all_tasks as $task) {
            $stats['pending_tasks'][] = [
                'task' => $task['task'],
                'priority' => $task['priority'],
                'type' => $task['type']
            ];
        }
        
    } catch (PDOException $e) {
        error_log("Error fetching doctor dashboard data: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Dashboard - Carepoint HMS</title>
    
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
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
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

        .status-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .status-badge.completed { background: #d4edda; color: var(--good); }
        .status-badge.in-progress { background: #fff3cd; color: #856404; }
        .status-badge.scheduled { background: #d1ecf1; color: #0c5460; }
        .status-badge.cancelled { background: #f8d7da; color: var(--error); }
        .status-badge.no-show { background: #f8d7da; color: var(--error); }

        .priority-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .priority-badge.high { background: #f8d7da; color: var(--error); }
        .priority-badge.medium { background: #fff3cd; color: #856404; }
        .priority-badge.low { background: #d4edda; color: var(--good); }

        .code-badge {
            font-family: var(--font-mono);
            background: var(--surface);
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 12px;
        }

        .action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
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

        .task-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 16px;
            background: var(--surface);
            border-radius: var(--radius-sm);
            transition: all 0.3s ease;
        }

        .task-item:hover {
            background: var(--line-soft);
        }

        .task-item .task-info {
            display: flex;
            align-items: center;
            gap: 12px;
            flex: 1;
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
                <h1>Carepoint <span>Doctor</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-md"></i>
                    <?php echo htmlspecialchars($doctor_name); ?> · <?php echo htmlspecialchars($doctor_id); ?>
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
                        <h2>Welcome, Dr. <?php echo htmlspecialchars($doctor_name); ?>!</h2>
                        <p class="subtitle">
                            <i class="fas fa-id-card"></i> <?php echo htmlspecialchars($doctor_id); ?> · 
                            <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($doctor_email); ?>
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
                    <i class="fas fa-calendar-check"></i> Today's Appointments: <strong><?php echo $stats['today_appointments']; ?></strong>
                </span>
                <span style="font-size: 14px; color: var(--ink-soft);">
                    <i class="fas fa-clock"></i> System Time: <?php echo formatDateTime('now'); ?> 
                    (<?php echo $settings['timezone'] ?? 'UTC'; ?>)
                </span>
                <span style="font-size: 14px; color: var(--ink-soft);">
                    <i class="fas fa-users"></i> Total Patients: <strong><?php echo $stats['total_patients']; ?></strong>
                </span>
            </div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-users"></i> Total Patients</h3>
                    <i class="fas fa-users" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo $stats['total_patients']; ?></div>
                <div class="sub-text">Registered patients</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--accent);">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-day"></i> Today's Appointments</h3>
                    <i class="fas fa-calendar-day" style="color: var(--accent);"></i>
                </div>
                <div class="number"><?php echo $stats['today_appointments']; ?></div>
                <div class="sub-text"><?php echo $stats['completed_appointments']; ?> completed</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Pending</h3>
                    <i class="fas fa-clock" style="color: var(--warning);"></i>
                </div>
                <div class="number"><?php echo $stats['pending_appointments']; ?></div>
                <div class="sub-text">Awaiting consultation</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-prescription"></i> Prescriptions</h3>
                    <i class="fas fa-prescription" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo $stats['total_prescriptions']; ?></div>
                <div class="sub-text">Total issued</div>
            </div>

            <div class="stat-card" style="border-left-color: #c97a2e;">
                <div class="stat-header">
                    <h3><i class="fas fa-flask"></i> Lab Results</h3>
                    <i class="fas fa-flask" style="color: #c97a2e;"></i>
                </div>
                <div class="number"><?php echo $stats['pending_lab_results']; ?></div>
                <div class="sub-text">Pending review</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-bolt"></i>
                    <div>
                        <h2>Quick Actions</h2>
                        <p class="subtitle">Common tasks and actions</p>
                    </div>
                </div>
            </div>
            <div class="action-grid">
                <a href="add-patient.php" class="action-btn green">
                    <i class="fas fa-user-plus"></i> New Patient
                </a>
                <a href="schedule-appointment.php" class="action-btn blue">
                    <i class="fas fa-calendar-plus"></i> Schedule Appointment
                </a>
                <a href="prescriptions.php" class="action-btn purple">
                    <i class="fas fa-prescription"></i> Write Prescription
                </a>
                <a href="lab-results.php" class="action-btn orange">
                    <i class="fas fa-flask"></i> View Lab Results
                </a>
                <a href="patients.php" class="action-btn">
                    <i class="fas fa-users"></i> Patient List
                </a>
                <a href="telemedicine.php" class="action-btn" style="background: #5c6770;">
                    <i class="fas fa-video"></i> Telemedicine
                </a>
            </div>
        </div>

        <!-- Today's Schedule -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-calendar-alt"></i>
                    <div>
                        <h2>Today's Schedule</h2>
                        <p class="subtitle">Your appointments for today</p>
                    </div>
                </div>
                <a href="schedule-appointment.php" class="btn btn-primary btn-sm">
                    <i class="fas fa-plus"></i> Add Appointment
                </a>
            </div>
            <div class="table-wrapper">
                <?php if (count($stats['today_schedule']) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Patient</th>
                            <th>Type</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats['today_schedule'] as $appointment): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($appointment['time']); ?></td>
                            <td><strong><?php echo htmlspecialchars($appointment['patient']); ?></strong></td>
                            <td><?php echo htmlspecialchars($appointment['type']); ?></td>
                            <td>
                                <span class="status-badge <?php 
                                    echo strtolower(str_replace(' ', '-', $appointment['status'])); 
                                ?>">
                                    <?php echo htmlspecialchars($appointment['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-day"></i>
                    <p>No appointments scheduled for today.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Patients & Pending Tasks -->
        <div class="chart-grid">
            <!-- Recent Patients -->
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-user-clock"></i>
                        <div>
                            <h2>Recent Patients</h2>
                            <p class="subtitle">Recently visited patients</p>
                        </div>
                    </div>
                    <a href="patients.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-right"></i> View All
                    </a>
                </div>
                <div class="table-wrapper">
                    <?php if (count($stats['recent_patients']) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Age</th>
                                <th>Blood Group</th>
                                <th>Last Visit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats['recent_patients'] as $patient): ?>
                            <tr>
                                <td><span class="code-badge"><?php echo htmlspecialchars($patient['id']); ?></span></td>
                                <td><?php echo htmlspecialchars($patient['name']); ?></td>
                                <td><?php echo htmlspecialchars($patient['age']); ?></td>
                                <td><?php echo htmlspecialchars($patient['blood_group']); ?></td>
                                <td><?php echo $patient['last_visit'] !== 'Never' ? formatDate($patient['last_visit']) : 'Never'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-user-clock"></i>
                        <p>No patients yet. Start by adding your first patient.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Pending Tasks -->
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-tasks"></i>
                        <div>
                            <h2>Pending Tasks</h2>
                            <p class="subtitle">Tasks requiring your attention</p>
                        </div>
                    </div>
                </div>
                <?php if (count($stats['pending_tasks']) > 0): ?>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php foreach ($stats['pending_tasks'] as $task): ?>
                    <div class="task-item">
                        <div class="task-info">
                            <span class="priority-badge <?php echo strtolower($task['priority']); ?>">
                                <?php echo htmlspecialchars($task['priority']); ?>
                            </span>
                            <span><?php echo htmlspecialchars($task['task']); ?></span>
                            <span style="font-size: 11px; color: var(--ink-faint);">
                                <i class="fas fa-tag"></i> <?php echo htmlspecialchars($task['type']); ?>
                            </span>
                        </div>
                        <button class="btn btn-success btn-xs" onclick="markTaskComplete(this, '<?php echo addslashes($task['task']); ?>')">
                            <i class="fas fa-check"></i> Complete
                        </button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-check-circle"></i>
                    <p>No pending tasks. Great job!</p>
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
        // MARK TASK COMPLETE
        // ============================================
        function markTaskComplete(button, taskName) {
            showDialog(
                'Complete Task',
                `Mark "<strong>${taskName}</strong>" as complete?`,
                'success',
                'Yes, Complete',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    const taskItem = button.closest('.task-item');
                    taskItem.style.transition = 'all 0.3s ease';
                    taskItem.style.opacity = '0';
                    taskItem.style.transform = 'translateX(20px)';
                    
                    setTimeout(() => {
                        taskItem.remove();
                        showToast('Task Completed', 'Task marked as complete! 🎉', 'success');
                        
                        // Check if no tasks left
                        const remaining = document.querySelectorAll('.task-item').length;
                        if (remaining === 0) {
                            const container = document.querySelector('.card:last-child');
                            const emptyState = document.createElement('div');
                            emptyState.className = 'empty-state';
                            emptyState.innerHTML = `
                                <i class="fas fa-check-circle"></i>
                                <p>No pending tasks. Great job!</p>
                            `;
                            container.appendChild(emptyState);
                        }
                    }, 300);
                }
            });
        }

        // ============================================
        // WELCOME TOAST
        // ============================================
        window.addEventListener('DOMContentLoaded', function() {
            const name = '<?php echo htmlspecialchars($doctor_name); ?>';
            const pending = <?php echo $stats['pending_appointments']; ?>;
            showToast('Welcome Doctor', `Welcome back, Dr. ${name}! You have ${pending} pending appointment${pending !== 1 ? 's' : ''} today.`, 'success', 4000);
        });
    </script>
</body>
</html>