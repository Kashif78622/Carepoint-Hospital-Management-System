<?php
// patient/dashboard.php - Patient Portal Dashboard with full navigation

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'patient') {
    header("Location: ../dashboard.php");
    exit;
}

$patient_name = $_SESSION['full_name'] ?? 'Patient';
$patient_id = $_SESSION['user_identifier'] ?? 'PT-00000';
$patient_email = $_SESSION['email'] ?? 'patient@carepoint.com';
$patient_user_id = $_SESSION['user_id'] ?? 0;
$source_table = $_SESSION['source_table'] ?? 'users';

require_once __DIR__ . '/../config.php';

// Get database connection
$pdo = getDBConnection();

// Get patient details
$patient = null;
$patient_id_db = null;

if ($source_table === 'patients') {
    try {
        $stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
        $stmt->execute([$patient_user_id]);
        $patient = $stmt->fetch();
        if ($patient) {
            $patient_id_db = $patient['id'];
        }
    } catch (PDOException $e) {
        error_log("Error fetching patient: " . $e->getMessage());
    }
} else {
    try {
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE id = ?");
        $stmt->execute([$patient_user_id]);
        $user = $stmt->fetch();
        if ($user) {
            $stmt = $pdo->prepare("SELECT * FROM patients WHERE patient_id = ? OR email = ?");
            $stmt->execute([$user['user_id'], $patient_email]);
            $patient = $stmt->fetch();
            if ($patient) {
                $patient_id_db = $patient['id'];
            }
        }
    } catch (PDOException $e) {
        error_log("Error fetching patient: " . $e->getMessage());
    }
}

// If still not found, try by email
if (!$patient) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM patients WHERE email = ?");
        $stmt->execute([$patient_email]);
        $patient = $stmt->fetch();
        if ($patient) {
            $patient_id_db = $patient['id'];
        }
    } catch (PDOException $e) {
        error_log("Error fetching patient by email: " . $e->getMessage());
    }
}

// Initialize statistics
$stats = [
    'total_appointments' => 0,
    'upcoming_appointments' => 0,
    'total_prescriptions' => 0,
    'total_lab_results' => 0,
    'pending_lab_results' => 0,
    'total_invoices' => 0,
    'outstanding_balance' => 0,
    'total_paid' => 0,
    'total_visits' => 0
];

if ($patient_id_db) {
    try {
        // Total appointments
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM appointments WHERE patient_id = ?");
        $stmt->execute([$patient_id_db]);
        $stats['total_appointments'] = $stmt->fetch()['total'];
        
        // Upcoming appointments
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total 
            FROM appointments 
            WHERE patient_id = ? 
            AND appointment_date >= CURDATE() 
            AND status IN ('Scheduled', 'In Progress')
        ");
        $stmt->execute([$patient_id_db]);
        $stats['upcoming_appointments'] = $stmt->fetch()['total'];
        
        // Total prescriptions
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM prescriptions WHERE patient_id = ?");
        $stmt->execute([$patient_id_db]);
        $stats['total_prescriptions'] = $stmt->fetch()['total'];
        
        // Total lab results
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM lab_results WHERE patient_id = ?");
        $stmt->execute([$patient_id_db]);
        $stats['total_lab_results'] = $stmt->fetch()['total'];
        
        // Pending lab results
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total 
            FROM lab_results 
            WHERE patient_id = ? AND status = 'Pending'
        ");
        $stmt->execute([$patient_id_db]);
        $stats['pending_lab_results'] = $stmt->fetch()['total'];
        
        // Total invoices
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM invoices WHERE patient_id = ?");
        $stmt->execute([$patient_id_db]);
        $stats['total_invoices'] = $stmt->fetch()['total'];
        
        // Outstanding balance
        $stmt = $pdo->prepare("
            SELECT SUM(total_amount - paid_amount) as balance 
            FROM invoices 
            WHERE patient_id = ? AND status != 'Paid'
        ");
        $stmt->execute([$patient_id_db]);
        $stats['outstanding_balance'] = $stmt->fetch()['balance'] ?? 0;
        
        // Total paid
        $stmt = $pdo->prepare("
            SELECT SUM(paid_amount) as total 
            FROM invoices 
            WHERE patient_id = ?
        ");
        $stmt->execute([$patient_id_db]);
        $stats['total_paid'] = $stmt->fetch()['total'] ?? 0;
        
        // Total visits (completed appointments)
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total 
            FROM appointments 
            WHERE patient_id = ? AND status = 'Completed'
        ");
        $stmt->execute([$patient_id_db]);
        $stats['total_visits'] = $stmt->fetch()['total'];
        
    } catch (PDOException $e) {
        error_log("Error fetching patient stats: " . $e->getMessage());
    }
}

// Get upcoming appointments
$upcoming_appointments = [];
if ($patient_id_db) {
    try {
        $stmt = $pdo->prepare("
            SELECT a.*, u.full_name as doctor_name, u.user_id as doctor_id
            FROM appointments a
            JOIN users u ON a.doctor_id = u.id
            WHERE a.patient_id = ? 
            AND a.appointment_date >= CURDATE() 
            AND a.status IN ('Scheduled', 'In Progress')
            ORDER BY a.appointment_date ASC, a.appointment_time ASC
            LIMIT 5
        ");
        $stmt->execute([$patient_id_db]);
        $upcoming_appointments = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching upcoming appointments: " . $e->getMessage());
    }
}

// Get recent prescriptions
$recent_prescriptions = [];
if ($patient_id_db) {
    try {
        $stmt = $pdo->prepare("
            SELECT p.*, u.full_name as doctor_name
            FROM prescriptions p
            JOIN users u ON p.doctor_id = u.id
            WHERE p.patient_id = ? 
            ORDER BY p.created_at DESC
            LIMIT 5
        ");
        $stmt->execute([$patient_id_db]);
        $recent_prescriptions = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching recent prescriptions: " . $e->getMessage());
    }
}

// Get recent lab results
$recent_lab_results = [];
if ($patient_id_db) {
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM lab_results 
            WHERE patient_id = ? 
            ORDER BY created_at DESC
            LIMIT 5
        ");
        $stmt->execute([$patient_id_db]);
        $recent_lab_results = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching recent lab results: " . $e->getMessage());
    }
}

// Get recent invoices
$recent_invoices = [];
if ($patient_id_db) {
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM invoices 
            WHERE patient_id = ? 
            ORDER BY created_at DESC
            LIMIT 5
        ");
        $stmt->execute([$patient_id_db]);
        $recent_invoices = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching recent invoices: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Portal - Carepoint HMS</title>
    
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

        /* Sidebar Navigation */
        .sidebar-nav {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 20px;
            padding: 12px 16px;
            background: var(--card);
            border-radius: var(--radius-md);
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .sidebar-nav a {
            padding: 8px 16px;
            border-radius: var(--radius-sm);
            color: var(--ink-soft);
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sidebar-nav a:hover {
            background: var(--surface);
            color: var(--accent-dark);
        }

        .sidebar-nav a.active {
            background: var(--accent-soft);
            color: var(--accent-dark);
        }

        .sidebar-nav a i {
            font-size: 14px;
            width: 18px;
            text-align: center;
        }

        /* Cards */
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
            cursor: pointer;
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

        .status-badge.scheduled { background: #d1ecf1; color: #0c5460; }
        .status-badge.in-progress { background: #fff3cd; color: #856404; }
        .status-badge.completed { background: #d4edda; color: #155724; }
        .status-badge.cancelled { background: #f8d7da; color: #721c24; }
        .status-badge.pending { background: #f8d7da; color: #721c24; }
        .status-badge.paid { background: #d4edda; color: #155724; }
        .status-badge.unpaid { background: #f8d7da; color: #721c24; }
        .status-badge.partial { background: #fff3cd; color: #856404; }
        .status-badge.overdue { background: #dc3545; color: white; }

        .code-badge {
            font-family: var(--font-mono);
            background: var(--surface);
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 12px;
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
        .action-btn.teal { background: #1b8aa0; }
        .action-btn.teal:hover { background: #147382; }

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
            .sidebar-nav { flex-direction: column; }
            .sidebar-nav a { padding: 10px 14px; }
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
                <h1>Carepoint <span>Patient</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-injured"></i>
                    <?php echo htmlspecialchars($patient_name); ?> · <?php echo htmlspecialchars($patient_id); ?>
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
                        <h2>Welcome, <?php echo htmlspecialchars($patient_name); ?>!</h2>
                        <p class="subtitle">
                            <i class="fas fa-id-card"></i> <?php echo htmlspecialchars($patient_id); ?> · 
                            <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($patient_email); ?>
                            <?php if ($patient && isset($patient['phone'])): ?>
                            · <i class="fas fa-phone"></i> <?php echo htmlspecialchars($patient['phone'] ?? 'N/A'); ?>
                            <?php endif; ?>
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
                    <i class="fas fa-calendar-check"></i> Upcoming Appointments: <strong><?php echo $stats['upcoming_appointments']; ?></strong>
                </span>
                <span style="font-size: 14px; color: var(--ink-soft);">
                    <i class="fas fa-prescription"></i> Prescriptions: <strong><?php echo $stats['total_prescriptions']; ?></strong>
                </span>
                <span style="font-size: 14px; color: var(--ink-soft);">
                    <i class="fas fa-flask"></i> Lab Results: <strong><?php echo $stats['total_lab_results']; ?></strong>
                    <?php if ($stats['pending_lab_results'] > 0): ?>
                    <span style="color: var(--warning);">(<?php echo $stats['pending_lab_results']; ?> pending)</span>
                    <?php endif; ?>
                </span>
                <span style="font-size: 14px; color: var(--ink-soft);">
                    <i class="fas fa-file-invoice"></i> Outstanding Balance: <strong style="color: <?php echo $stats['outstanding_balance'] > 0 ? 'var(--error)' : 'var(--good)'; ?>;">
                        $<?php echo number_format($stats['outstanding_balance'], 2); ?>
                    </strong>
                </span>
            </div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;" onclick="window.location.href='appointments.php'">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> Total Appointments</h3>
                    <i class="fas fa-calendar-alt" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_appointments']); ?></div>
                <div class="sub-text"><?php echo number_format($stats['total_visits']); ?> visits completed</div>
            </div>

            <div class="stat-card" style="border-left-color: var(--accent);" onclick="window.location.href='appointments.php'">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-check"></i> Upcoming</h3>
                    <i class="fas fa-calendar-check" style="color: var(--accent);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['upcoming_appointments']); ?></div>
                <div class="sub-text">Scheduled appointments</div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;" onclick="window.location.href='prescriptions.php'">
                <div class="stat-header">
                    <h3><i class="fas fa-prescription"></i> Prescriptions</h3>
                    <i class="fas fa-prescription" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_prescriptions']); ?></div>
                <div class="sub-text">Total issued</div>
            </div>

            <div class="stat-card" style="border-left-color: #1b8aa0;" onclick="window.location.href='lab-results.php'">
                <div class="stat-header">
                    <h3><i class="fas fa-flask"></i> Lab Results</h3>
                    <i class="fas fa-flask" style="color: #1b8aa0;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_lab_results']); ?></div>
                <div class="sub-text"><?php echo $stats['pending_lab_results']; ?> pending</div>
            </div>

            <div class="stat-card" style="border-left-color: #c97a2e;" onclick="window.location.href='invoices.php'">
                <div class="stat-header">
                    <h3><i class="fas fa-file-invoice"></i> Invoices</h3>
                    <i class="fas fa-file-invoice" style="color: #c97a2e;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_invoices']); ?></div>
                <div class="sub-text">Total bills</div>
            </div>

            <div class="stat-card" style="border-left-color: <?php echo $stats['outstanding_balance'] > 0 ? 'var(--error)' : 'var(--good)'; ?>;" onclick="window.location.href='invoices.php'">
                <div class="stat-header">
                    <h3><i class="fas fa-dollar-sign"></i> Outstanding</h3>
                    <i class="fas fa-dollar-sign" style="color: <?php echo $stats['outstanding_balance'] > 0 ? 'var(--error)' : 'var(--good)'; ?>;"></i>
                </div>
                <div class="amount" style="color: <?php echo $stats['outstanding_balance'] > 0 ? 'var(--error)' : 'var(--good)'; ?>;">
                    $<?php echo number_format($stats['outstanding_balance'], 2); ?>
                </div>
                <div class="sub-text">Balance due</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-bolt"></i>
                    <div>
                        <h2>Quick Actions</h2>
                        <p class="subtitle">Common patient tasks</p>
                    </div>
                </div>
            </div>
            <div class="action-grid">
                <a href="book-appointment.php" class="action-btn green">
                    <i class="fas fa-calendar-plus"></i> Book Appointment
                </a>
                <a href="appointments.php" class="action-btn blue">
                    <i class="fas fa-calendar-alt"></i> View Appointments
                </a>
                <a href="prescriptions.php" class="action-btn purple">
                    <i class="fas fa-prescription"></i> My Prescriptions
                </a>
                <a href="lab-results.php" class="action-btn teal">
                    <i class="fas fa-flask"></i> Lab Results
                </a>
                <a href="invoices.php" class="action-btn orange">
                    <i class="fas fa-file-invoice"></i> Invoices
                </a>
                <a href="profile.php" class="action-btn red">
                    <i class="fas fa-user-edit"></i> My Profile
                </a>
            </div>
        </div>

        <!-- Upcoming Appointments & Recent Prescriptions -->
        <div class="chart-grid">
            <!-- Upcoming Appointments -->
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-calendar-check"></i>
                        <div>
                            <h2>Upcoming Appointments</h2>
                            <p class="subtitle">Your scheduled appointments</p>
                        </div>
                    </div>
                    <a href="appointments.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-right"></i> View All
                    </a>
                </div>
                <div class="table-wrapper">
                    <?php if (count($upcoming_appointments) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Doctor</th>
                                <th>Type</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcoming_appointments as $appointment): ?>
                            <tr>
                                <td><?php echo formatDate($appointment['appointment_date']); ?></td>
                                <td><?php echo date('h:i A', strtotime($appointment['appointment_time'])); ?></td>
                                <td><?php echo htmlspecialchars($appointment['doctor_name']); ?></td>
                                <td><?php echo htmlspecialchars($appointment['type']); ?></td>
                                <td>
                                    <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $appointment['status'])); ?>">
                                        <?php echo htmlspecialchars($appointment['status']); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-check"></i>
                        <p>No upcoming appointments.</p>
                        <p style="font-size: 13px; margin-top: 8px;">
                            <a href="book-appointment.php" style="color: var(--accent);">Book an appointment</a>
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Prescriptions -->
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-prescription"></i>
                        <div>
                            <h2>Recent Prescriptions</h2>
                            <p class="subtitle">Your latest prescriptions</p>
                        </div>
                    </div>
                    <a href="prescriptions.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-right"></i> View All
                    </a>
                </div>
                <div class="table-wrapper">
                    <?php if (count($recent_prescriptions) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Doctor</th>
                                <th>Diagnosis</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_prescriptions as $prescription): ?>
                            <tr>
                                <td><span class="code-badge"><?php echo htmlspecialchars($prescription['prescription_id']); ?></span></td>
                                <td><?php echo htmlspecialchars($prescription['doctor_name']); ?></td>
                                <td><?php echo htmlspecialchars($prescription['diagnosis'] ?? 'N/A'); ?></td>
                                <td><?php echo formatDate($prescription['created_at']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-prescription"></i>
                        <p>No prescriptions found.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Lab Results & Recent Invoices -->
        <div class="chart-grid">
            <!-- Recent Lab Results -->
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-flask"></i>
                        <div>
                            <h2>Recent Lab Results</h2>
                            <p class="subtitle">Your latest lab test results</p>
                        </div>
                    </div>
                    <a href="lab-results.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-right"></i> View All
                    </a>
                </div>
                <div class="table-wrapper">
                    <?php if (count($recent_lab_results) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Test Name</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_lab_results as $result): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($result['test_name']); ?></td>
                                <td><?php echo formatDate($result['test_date']); ?></td>
                                <td>
                                    <span class="status-badge <?php echo strtolower($result['status']); ?>">
                                        <?php echo htmlspecialchars($result['status']); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-flask"></i>
                        <p>No lab results found.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Invoices -->
            <div class="card" style="margin-bottom: 0;">
                <div class="card-header">
                    <div class="left">
                        <i class="fas fa-file-invoice"></i>
                        <div>
                            <h2>Recent Invoices</h2>
                            <p class="subtitle">Your latest bills</p>
                        </div>
                    </div>
                    <a href="invoices.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-right"></i> View All
                    </a>
                </div>
                <div class="table-wrapper">
                    <?php if (count($recent_invoices) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Invoice ID</th>
                                <th>Amount</th>
                                <th>Paid</th>
                                <th>Balance</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_invoices as $invoice): 
                                $balance = $invoice['total_amount'] - $invoice['paid_amount'];
                            ?>
                            <tr>
                                <td><span class="code-badge"><?php echo htmlspecialchars($invoice['invoice_id']); ?></span></td>
                                <td>$<?php echo number_format($invoice['total_amount'], 2); ?></td>
                                <td>$<?php echo number_format($invoice['paid_amount'], 2); ?></td>
                                <td style="color: <?php echo $balance > 0 ? 'var(--error)' : 'var(--good)'; ?>; font-weight: 700;">
                                    $<?php echo number_format($balance, 2); ?>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo strtolower($invoice['status']); ?>">
                                        <?php echo htmlspecialchars($invoice['status']); ?>
                                    </span>
                                </td>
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
            const name = '<?php echo htmlspecialchars($patient_name); ?>';
            const upcoming = <?php echo $stats['upcoming_appointments']; ?>;
            const balance = <?php echo $stats['outstanding_balance']; ?>;
            
            let message = `Welcome back, ${name}! `;
            if (upcoming > 0) {
                message += `You have ${upcoming} upcoming appointment${upcoming !== 1 ? 's' : ''}. `;
            }
            if (balance > 0) {
                message += `You have $${balance.toFixed(2)} outstanding balance.`;
            } else {
                message += `You have no outstanding balance.`;
            }
            
            showToast('Welcome Patient', message, 'success', 5000);
        });
    </script>
</body>
</html>