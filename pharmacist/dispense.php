<?php
// pharmacist/dispense.php - Complete Dispense Medication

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
$prescription = null;
$prescription_items = [];
$inventory_items = [];
$errors = [];
$success = false;
$success_message = '';
$dispensed_items = [];
$prescription_id = 0;

// Get prescription ID from URL
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $prescription_id = intval($_GET['id']);
}

// Get all pending prescriptions for dropdown
$pending_prescriptions = [];
try {
    $stmt = $pdo->prepare("
        SELECT p.id, p.prescription_id, p.diagnosis, 
               pat.full_name as patient_name, pat.patient_id,
               u.full_name as doctor_name
        FROM prescriptions p
        JOIN patients pat ON p.patient_id = pat.id
        JOIN users u ON p.doctor_id = u.id
        LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
        WHERE pf.id IS NULL OR pf.status = 'Pending'
        ORDER BY p.created_at ASC
    ");
    $stmt->execute();
    $pending_prescriptions = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching pending prescriptions: " . $e->getMessage());
}

// Get all active medications for inventory
try {
    $stmt = $pdo->prepare("
        SELECT id, inventory_id, medication_name, generic_name, 
               quantity, unit_price, selling_price, expiry_date
        FROM pharmacy_inventory 
        WHERE status = 'Active' AND quantity > 0
        ORDER BY medication_name ASC
    ");
    $stmt->execute();
    $inventory_items = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching inventory: " . $e->getMessage());
}

// Load prescription data if ID is provided
if ($prescription_id > 0) {
    try {
        // Get prescription details
        $stmt = $pdo->prepare("
            SELECT p.*, 
                   pat.patient_id, pat.full_name as patient_name, pat.phone, pat.email,
                   u.full_name as doctor_name,
                   pf.status as fulfillment_status, pf.id as fulfillment_id
            FROM prescriptions p
            JOIN patients pat ON p.patient_id = pat.id
            JOIN users u ON p.doctor_id = u.id
            LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
            WHERE p.id = ?
        ");
        $stmt->execute([$prescription_id]);
        $prescription = $stmt->fetch();
        
        if ($prescription) {
            // Get prescription items
            $stmt = $pdo->prepare("
                SELECT * FROM prescription_items 
                WHERE prescription_id = ?
                ORDER BY id ASC
            ");
            $stmt->execute([$prescription_id]);
            $prescription_items = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Error fetching prescription: " . $e->getMessage());
    }
}

// Handle dispense form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'dispense') {
        $prescription_id = intval($_POST['prescription_id'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $items = $_POST['items'] ?? [];
        
        if ($prescription_id <= 0) {
            $errors['general'] = 'Please select a prescription.';
        }
        
        if (empty($items)) {
            $errors['general'] = 'Please add at least one medication to dispense.';
        }
        
        if (empty($errors)) {
            try {
                // Start transaction
                $pdo->beginTransaction();
                
                // Update or create fulfillment record
                $stmt = $pdo->prepare("SELECT id FROM prescription_fulfillment WHERE prescription_id = ?");
                $stmt->execute([$prescription_id]);
                $existing = $stmt->fetch();
                
                if ($existing) {
                    $stmt = $pdo->prepare("
                        UPDATE prescription_fulfillment 
                        SET status = 'Dispensed', dispensed_at = NOW(), notes = ?
                        WHERE prescription_id = ?
                    ");
                    $stmt->execute([$notes, $prescription_id]);
                } else {
                    $fulfillment_id = 'FUL-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
                    $stmt = $pdo->prepare("
                        INSERT INTO prescription_fulfillment (fulfillment_id, prescription_id, pharmacist_id, status, dispensed_at, notes)
                        VALUES (?, ?, ?, 'Dispensed', NOW(), ?)
                    ");
                    $stmt->execute([$fulfillment_id, $prescription_id, $pharmacist_user_id, $notes]);
                }
                
                // Deduct inventory for each item
                foreach ($items as $item) {
                    if (isset($item['inventory_id']) && isset($item['quantity']) && $item['quantity'] > 0) {
                        $stmt = $pdo->prepare("
                            UPDATE pharmacy_inventory 
                            SET quantity = quantity - ? 
                            WHERE id = ? AND quantity >= ?
                        ");
                        $stmt->execute([$item['quantity'], $item['inventory_id'], $item['quantity']]);
                    }
                }
                
                $pdo->commit();
                $success = true;
                $success_message = "Prescription dispensed successfully!";
                
                // Reload prescription data
                $stmt = $pdo->prepare("
                    SELECT p.*, 
                           pat.patient_id, pat.full_name as patient_name, pat.phone, pat.email,
                           u.full_name as doctor_name,
                           pf.status as fulfillment_status
                    FROM prescriptions p
                    JOIN patients pat ON p.patient_id = pat.id
                    JOIN users u ON p.doctor_id = u.id
                    LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
                    WHERE p.id = ?
                ");
                $stmt->execute([$prescription_id]);
                $prescription = $stmt->fetch();
                
                // Clear prescription items
                $prescription_items = [];
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log("Error dispensing prescription: " . $e->getMessage());
                $errors['general'] = 'Failed to dispense prescription. Please try again.';
            }
        }
    }
}

// Get prescription ID from POST if not set
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['prescription_id'])) {
    $prescription_id = intval($_POST['prescription_id']);
}

// Get statistics
$stats = [
    'pending' => 0,
    'in_progress' => 0,
    'ready' => 0,
    'dispensed_today' => 0
];

try {
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM prescriptions p
        LEFT JOIN prescription_fulfillment pf ON p.id = pf.prescription_id
        WHERE pf.id IS NULL OR pf.status = 'Pending'
    ");
    $stats['pending'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM prescription_fulfillment WHERE status = 'In Progress'");
    $stats['in_progress'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM prescription_fulfillment WHERE status = 'Ready'");
    $stats['ready'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM prescription_fulfillment WHERE status = 'Dispensed' AND DATE(dispensed_at) = CURDATE()");
    $stats['dispensed_today'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dispense Medication - Pharmacist</title>
    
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
        .card-header .left { display: flex; align-items: center; gap: 12px; }
        .card-header .left i { font-size: 24px; color: var(--accent); }
        .card-header h2 { font-family: var(--font-display); font-weight: 700; color: var(--navy-900); font-size: 20px; }
        .card-header .subtitle { color: var(--ink-soft); font-size: 13px; }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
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
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.1); }
        .stat-card .stat-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 2px; }
        .stat-card .stat-header i { font-size: 18px; color: var(--accent); opacity: 0.6; }
        .stat-card h3 { color: var(--ink-soft); font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card .number { font-family: var(--font-display); font-size: 24px; font-weight: 800; color: var(--navy-900); }

        .prescription-selector {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 20px;
            padding: 16px;
            background: var(--surface);
            border-radius: var(--radius-sm);
        }
        .prescription-selector label { font-weight: 600; font-size: 14px; }
        .prescription-selector select {
            flex: 1;
            padding: 9px 12px;
            font-size: 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            background: var(--card);
            min-width: 200px;
        }
        .prescription-selector select:focus { border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-soft); outline: none; }

        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px 24px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label { font-size: 13px; font-weight: 600; color: var(--ink); margin-bottom: 5px; }
        .form-group label .required { color: var(--error); margin-left: 4px; }
        .form-group input, .form-group select, .form-group textarea {
            padding: 9px 12px;
            font-size: 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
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
        .form-actions { grid-column: 1 / -1; display: flex; gap: 10px; padding-top: 16px; border-top: 1px solid var(--line-soft); }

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
        .status-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .status-badge.pending { background: #f8d7da; color: var(--error); }
        .status-badge.dispensed { background: #d4edda; color: var(--good); }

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

        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .card { padding: 16px 18px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .form-grid { grid-template-columns: 1fr; }
            .prescription-selector { flex-direction: column; }
            .prescription-selector select { width: 100%; }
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

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #dc3545;">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Pending</h3>
                    <i class="fas fa-clock" style="color: #dc3545;"></i>
                </div>
                <div class="number"><?php echo $stats['pending']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #856404;">
                <div class="stat-header">
                    <h3><i class="fas fa-play"></i> In Progress</h3>
                    <i class="fas fa-play" style="color: #856404;"></i>
                </div>
                <div class="number"><?php echo $stats['in_progress']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #0c5460;">
                <div class="stat-header">
                    <h3><i class="fas fa-check"></i> Ready</h3>
                    <i class="fas fa-check" style="color: #0c5460;"></i>
                </div>
                <div class="number"><?php echo $stats['ready']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-check-double"></i> Dispensed Today</h3>
                    <i class="fas fa-check-double" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo $stats['dispensed_today']; ?></div>
            </div>
        </div>

        <!-- Dispense Form -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-check-double"></i>
                    <div>
                        <h2>Dispense Medication</h2>
                        <p class="subtitle">Process and dispense prescription medications</p>
                    </div>
                </div>
            </div>

            <?php if ($success): ?>
            <div style="background: #d4edda; padding: 16px; border-radius: var(--radius-sm); margin-bottom: 20px; border-left: 4px solid var(--good);">
                <p style="color: var(--good); font-weight: 600;">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?>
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

            <form method="POST" id="dispenseForm">
                <input type="hidden" name="action" value="dispense">
                <input type="hidden" name="prescription_id" id="prescription_id" value="<?php echo $prescription_id; ?>">

                <!-- Prescription Selector -->
                <div class="prescription-selector">
                    <label for="prescription_select"><i class="fas fa-prescription"></i> Select Prescription:</label>
                    <select id="prescription_select" onchange="window.location.href='dispense.php?id='+this.value">
                        <option value="">-- Select a prescription --</option>
                        <?php foreach ($pending_prescriptions as $p): ?>
                        <option value="<?php echo $p['id']; ?>" <?php echo $prescription_id == $p['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($p['prescription_id'] . ' - ' . $p['patient_name'] . ' (' . $p['doctor_name'] . ')'); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (count($pending_prescriptions) == 0): ?>
                    <span style="color: var(--good);"><i class="fas fa-check-circle"></i> No pending prescriptions!</span>
                    <?php endif; ?>
                </div>

                <?php if ($prescription): ?>
                <!-- Prescription Details -->
                <div style="background: var(--surface); padding: 16px; border-radius: var(--radius-sm); margin-bottom: 20px;">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <span style="font-size: 12px; color: var(--ink-soft);">Prescription ID</span>
                            <p style="font-weight: 700;"><?php echo htmlspecialchars($prescription['prescription_id']); ?></p>
                        </div>
                        <div>
                            <span style="font-size: 12px; color: var(--ink-soft);">Status</span>
                            <p><span class="status-badge <?php echo strtolower(str_replace(' ', '-', $prescription['fulfillment_status'] ?? 'Pending')); ?>">
                                <?php echo htmlspecialchars($prescription['fulfillment_status'] ?? 'Pending'); ?>
                            </span></p>
                        </div>
                        <div>
                            <span style="font-size: 12px; color: var(--ink-soft);">Patient</span>
                            <p><strong><?php echo htmlspecialchars($prescription['patient_name']); ?></strong></p>
                        </div>
                        <div>
                            <span style="font-size: 12px; color: var(--ink-soft);">Patient ID</span>
                            <p><span class="code-badge"><?php echo htmlspecialchars($prescription['patient_id']); ?></span></p>
                        </div>
                        <div>
                            <span style="font-size: 12px; color: var(--ink-soft);">Doctor</span>
                            <p><?php echo htmlspecialchars($prescription['doctor_name']); ?></p>
                        </div>
                        <div>
                            <span style="font-size: 12px; color: var(--ink-soft);">Date</span>
                            <p><?php echo formatDateTime($prescription['created_at']); ?></p>
                        </div>
                        <?php if ($prescription['diagnosis']): ?>
                        <div style="grid-column: 1 / -1;">
                            <span style="font-size: 12px; color: var(--ink-soft);">Diagnosis</span>
                            <p><?php echo htmlspecialchars($prescription['diagnosis']); ?></p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Prescription Items -->
                <h4 style="margin-bottom: 12px; color: var(--navy-900);">
                    <i class="fas fa-list"></i> Prescribed Medications
                </h4>
                <?php if (count($prescription_items) > 0): ?>
                <div class="table-wrapper" style="margin-bottom: 20px;">
                    <table>
                        <thead>
                            <tr>
                                <th>Medication</th>
                                <th>Dosage</th>
                                <th>Frequency</th>
                                <th>Duration</th>
                                <th>Instructions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($prescription_items as $item): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($item['medication_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($item['dosage'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($item['frequency'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($item['duration'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($item['instructions'] ?? '-'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Dispense Items -->
                <h4 style="margin-bottom: 12px; color: var(--navy-900);">
                    <i class="fas fa-boxes"></i> Dispense Medications
                    <span style="font-size: 12px; font-weight: 400; color: var(--ink-soft);">(Select from inventory)</span>
                </h4>
                <div id="dispenseItemsContainer">
                    <?php foreach ($prescription_items as $index => $item): ?>
                    <div class="dispense-item" style="display: flex; gap: 12px; align-items: center; margin-bottom: 10px; padding: 12px; background: var(--surface); border-radius: var(--radius-sm); flex-wrap: wrap;">
                        <div style="flex: 2; min-width: 150px;">
                            <strong><?php echo htmlspecialchars($item['medication_name']); ?></strong>
                            <input type="hidden" name="items[<?php echo $index; ?>][medication_name]" value="<?php echo htmlspecialchars($item['medication_name']); ?>">
                        </div>
                        <div style="flex: 2; min-width: 150px;">
                            <select name="items[<?php echo $index; ?>][inventory_id]" class="inventory-select" required style="width: 100%; padding: 6px 10px; border: 1.5px solid var(--line); border-radius: var(--radius-sm);">
                                <option value="">Select medication from inventory</option>
                                <?php foreach ($inventory_items as $inv): ?>
                                <option value="<?php echo $inv['id']; ?>">
                                    <?php echo htmlspecialchars($inv['medication_name'] . ' (' . $inv['quantity'] . ' available)'); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="flex: 1; min-width: 80px;">
                            <input type="number" name="items[<?php echo $index; ?>][quantity]" placeholder="Qty" min="1" value="1" style="width: 100%; padding: 6px 10px; border: 1.5px solid var(--line); border-radius: var(--radius-sm);" required>
                        </div>
                        <div style="flex: 1; min-width: 80px;">
                            <span class="stock-info" style="font-size: 12px; color: var(--ink-faint);">Available: --</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Notes -->
                <div class="form-group" style="margin: 16px 0;">
                    <label for="notes">Pharmacist Notes</label>
                    <textarea id="notes" name="notes" rows="2" placeholder="Any notes about the dispensing process..."></textarea>
                </div>

                <!-- Actions -->
                <div class="form-actions">
                    <button type="submit" class="btn btn-success" id="dispenseBtn">
                        <i class="fas fa-check-double"></i> Dispense Prescription
                    </button>
                    <a href="prescriptions.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Prescriptions
                    </a>
                </div>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-prescription"></i>
                    <p>No medications found in this prescription.</p>
                </div>
                <?php endif; ?>

                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-prescription"></i>
                    <p>Select a pending prescription from the dropdown above to start dispensing.</p>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <script>
        // Toast functions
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

        // Logout
        document.getElementById('logoutBtn').addEventListener('click', function(e) {
            e.preventDefault();
            const overlay = document.getElementById('dialogOverlay');
            if (overlay.classList.contains('active')) { overlay.classList.remove('active'); }
            showDialog('Confirm Logout', 'Are you sure you want to logout?', 'warning', 'Logout', 'Cancel').then((confirmed) => {
                if (confirmed) { window.location.href = '../logout.php'; }
            });
        });

        // Inventory select - show available quantity
        document.querySelectorAll('.inventory-select').forEach(select => {
            select.addEventListener('change', function() {
                const container = this.closest('.dispense-item');
                const stockInfo = container.querySelector('.stock-info');
                const selected = this.options[this.selectedIndex];
                if (selected.value) {
                    const text = selected.textContent;
                    const match = text.match(/\((\d+) available\)/);
                    if (match) {
                        stockInfo.textContent = 'Available: ' + match[1];
                    }
                } else {
                    stockInfo.textContent = 'Available: --';
                }
            });
        });

        // Form validation
        document.getElementById('dispenseForm').addEventListener('submit', function(e) {
            const selects = document.querySelectorAll('.inventory-select');
            let hasSelection = false;
            selects.forEach(select => {
                if (select.value) hasSelection = true;
            });
            
            if (!hasSelection) {
                e.preventDefault();
                showToast('Validation Error', 'Please select at least one medication to dispense.', 'warning');
            }
        });

        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
        });
        <?php endif; ?>
    </script>
</body>
</html>