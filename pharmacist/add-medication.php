<?php
// pharmacist/add-medication.php - Add Medication with full functionality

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
$errors = [];
$success = false;
$success_message = '';
$edit_mode = false;
$edit_id = 0;
$form_data = [
    'medication_name' => '',
    'generic_name' => '',
    'category' => '',
    'manufacturer' => '',
    'batch_number' => '',
    'quantity' => 0,
    'reorder_level' => 10,
    'unit_price' => 0,
    'selling_price' => 0,
    'expiry_date' => '',
    'location' => '',
    'status' => 'Active'
];

// Categories
$categories = [
    'Analgesics' => 'Analgesics',
    'Antibiotics' => 'Antibiotics',
    'Antidepressants' => 'Antidepressants',
    'Antihistamines' => 'Antihistamines',
    'Antihypertensives' => 'Antihypertensives',
    'Anti-inflammatory' => 'Anti-inflammatory',
    'Antivirals' => 'Antivirals',
    'Cardiovascular' => 'Cardiovascular',
    'Diabetes' => 'Diabetes',
    'Gastrointestinal' => 'Gastrointestinal',
    'Immunosuppressants' => 'Immunosuppressants',
    'Muscle Relaxants' => 'Muscle Relaxants',
    'Nervous System' => 'Nervous System',
    'Pain Relief' => 'Pain Relief',
    'Respiratory' => 'Respiratory',
    'Vitamins' => 'Vitamins',
    'Other' => 'Other'
];

// Check if editing
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM pharmacy_inventory WHERE id = ?");
        $stmt->execute([$edit_id]);
        $item = $stmt->fetch();
        if ($item) {
            $edit_mode = true;
            $form_data = [
                'medication_name' => $item['medication_name'],
                'generic_name' => $item['generic_name'],
                'category' => $item['category'],
                'manufacturer' => $item['manufacturer'],
                'batch_number' => $item['batch_number'],
                'quantity' => $item['quantity'],
                'reorder_level' => $item['reorder_level'],
                'unit_price' => $item['unit_price'],
                'selling_price' => $item['selling_price'],
                'expiry_date' => $item['expiry_date'],
                'location' => $item['location'],
                'status' => $item['status']
            ];
        }
    } catch (PDOException $e) {
        error_log("Error fetching medication: " . $e->getMessage());
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ===== ADD NEW MEDICATION =====
    if ($action === 'add' || $action === 'update') {
        $medication_name = trim($_POST['medication_name'] ?? '');
        $generic_name = trim($_POST['generic_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $manufacturer = trim($_POST['manufacturer'] ?? '');
        $batch_number = trim($_POST['batch_number'] ?? '');
        $quantity = intval($_POST['quantity'] ?? 0);
        $reorder_level = intval($_POST['reorder_level'] ?? 10);
        $unit_price = floatval($_POST['unit_price'] ?? 0);
        $selling_price = floatval($_POST['selling_price'] ?? 0);
        $expiry_date = trim($_POST['expiry_date'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $status = trim($_POST['status'] ?? 'Active');
        
        // Store form data for display
        $form_data = [
            'medication_name' => $medication_name,
            'generic_name' => $generic_name,
            'category' => $category,
            'manufacturer' => $manufacturer,
            'batch_number' => $batch_number,
            'quantity' => $quantity,
            'reorder_level' => $reorder_level,
            'unit_price' => $unit_price,
            'selling_price' => $selling_price,
            'expiry_date' => $expiry_date,
            'location' => $location,
            'status' => $status
        ];
        
        // ===== VALIDATION =====
        if (empty($medication_name)) {
            $errors['medication_name'] = 'Medication name is required';
        }
        
        if ($quantity < 0) {
            $errors['quantity'] = 'Quantity cannot be negative';
        }
        
        if ($reorder_level < 0) {
            $errors['reorder_level'] = 'Reorder level cannot be negative';
        }
        
        if ($unit_price < 0) {
            $errors['unit_price'] = 'Unit price cannot be negative';
        }
        
        if ($selling_price < 0) {
            $errors['selling_price'] = 'Selling price cannot be negative';
        }
        
        // Check for duplicate medication name
        if (empty($errors) && $action === 'add') {
            try {
                $stmt = $pdo->prepare("SELECT id FROM pharmacy_inventory WHERE medication_name = ? AND status != 'Discontinued'");
                $stmt->execute([$medication_name]);
                if ($stmt->fetch()) {
                    $errors['medication_name'] = 'This medication already exists in inventory';
                }
            } catch (PDOException $e) {
                error_log("Error checking duplicate: " . $e->getMessage());
            }
        }
        
        if (empty($errors)) {
            try {
                if ($action === 'update') {
                    $id = intval($_POST['id'] ?? 0);
                    $stmt = $pdo->prepare("
                        UPDATE pharmacy_inventory 
                        SET medication_name = ?, generic_name = ?, category = ?, manufacturer = ?,
                            batch_number = ?, quantity = ?, reorder_level = ?, unit_price = ?,
                            selling_price = ?, expiry_date = ?, location = ?, status = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $medication_name, $generic_name, $category, $manufacturer,
                        $batch_number, $quantity, $reorder_level, $unit_price,
                        $selling_price, $expiry_date ?: null, $location, $status,
                        $id
                    ]);
                    $success = true;
                    $success_message = "Medication updated successfully!";
                    $edit_mode = false;
                    $edit_id = 0;
                    // Reset form data
                    $form_data = [
                        'medication_name' => '',
                        'generic_name' => '',
                        'category' => '',
                        'manufacturer' => '',
                        'batch_number' => '',
                        'quantity' => 0,
                        'reorder_level' => 10,
                        'unit_price' => 0,
                        'selling_price' => 0,
                        'expiry_date' => '',
                        'location' => '',
                        'status' => 'Active'
                    ];
                } else {
                    // Generate inventory ID
                    $stmt = $pdo->query("SELECT inventory_id FROM pharmacy_inventory ORDER BY inventory_id DESC LIMIT 1");
                    $last = $stmt->fetch();
                    $num = $last ? intval(substr($last['inventory_id'], 4)) + 1 : 1;
                    $inventory_id = 'INV-' . str_pad($num, 4, '0', STR_PAD_LEFT);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO pharmacy_inventory (
                            inventory_id, medication_name, generic_name, category, manufacturer,
                            batch_number, quantity, reorder_level, unit_price, selling_price,
                            expiry_date, location, status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $inventory_id, $medication_name, $generic_name, $category, $manufacturer,
                        $batch_number, $quantity, $reorder_level, $unit_price, $selling_price,
                        $expiry_date ?: null, $location, $status
                    ]);
                    $success = true;
                    $success_message = "Medication added successfully!";
                    // Reset form data
                    $form_data = [
                        'medication_name' => '',
                        'generic_name' => '',
                        'category' => '',
                        'manufacturer' => '',
                        'batch_number' => '',
                        'quantity' => 0,
                        'reorder_level' => 10,
                        'unit_price' => 0,
                        'selling_price' => 0,
                        'expiry_date' => '',
                        'location' => '',
                        'status' => 'Active'
                    ];
                }
            } catch (PDOException $e) {
                error_log("Error saving medication: " . $e->getMessage());
                $errors['general'] = 'Failed to save medication. Please try again.';
            }
        }
    }
}

// Get statistics
$stats = [
    'total_items' => 0,
    'low_stock' => 0,
    'expiring_soon' => 0,
    'categories' => 0
];

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM pharmacy_inventory WHERE status = 'Active'");
    $stats['total_items'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM pharmacy_inventory WHERE status = 'Active' AND quantity <= reorder_level");
    $stats['low_stock'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM pharmacy_inventory 
        WHERE status = 'Active' AND expiry_date IS NOT NULL 
        AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ");
    $stats['expiring_soon'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(DISTINCT category) as total FROM pharmacy_inventory WHERE status = 'Active'");
    $stats['categories'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $edit_mode ? 'Edit' : 'Add'; ?> Medication - Pharmacist</title>
    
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
            max-width: 1000px;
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

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
        }

        .stat-card .stat-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 2px;
        }

        .stat-card .stat-header i {
            font-size: 18px;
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

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px 24px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group.full-width { grid-column: 1 / -1; }

        .form-group label {
            font-size: 13px;
            font-weight: 600;
            color: var(--ink);
            margin-bottom: 5px;
        }

        .form-group label .required { color: var(--error); margin-left: 4px; }
        .form-group label .hint { font-weight: 400; color: var(--ink-faint); font-size: 11px; }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 9px 12px;
            font-size: 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }

        .form-group input.error,
        .form-group select.error {
            border-color: var(--error);
        }

        .form-group input.error:focus,
        .form-group select.error:focus {
            box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.2);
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

        .form-group .field-hint {
            font-size: 11px;
            color: var(--ink-faint);
            margin-top: 4px;
        }

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 12px;
            margin-top: 8px;
            padding-top: 20px;
            border-top: 1px solid var(--line-soft);
        }

        .btn .spinner {
            display: none;
            width: 18px;
            height: 18px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top: 2px solid #fff;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        .btn.loading .spinner { display: block; }
        .btn.loading .btn-text { display: none; }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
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

        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .form-grid { grid-template-columns: 1fr; }
            .card { padding: 20px; }
            .form-actions { flex-direction: column; }
            .btn { justify-content: center; }
            .dialog-buttons { flex-direction: column; }
        }

        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
            .card { padding: 16px; }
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
                <a href="inventory.php" class="btn btn-secondary">
                    <i class="fas fa-boxes"></i> Inventory
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-boxes"></i> Total Items</h3>
                    <i class="fas fa-boxes" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo $stats['total_items']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Low Stock</h3>
                    <i class="fas fa-exclamation-triangle" style="color: var(--error);"></i>
                </div>
                <div class="number"><?php echo $stats['low_stock']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> Expiring Soon</h3>
                    <i class="fas fa-calendar-alt" style="color: var(--warning);"></i>
                </div>
                <div class="number"><?php echo $stats['expiring_soon']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-tags"></i> Categories</h3>
                    <i class="fas fa-tags" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo $stats['categories']; ?></div>
            </div>
        </div>

        <!-- Add Medication Form -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas <?php echo $edit_mode ? 'fa-edit' : 'fa-plus-circle'; ?>"></i>
                    <div>
                        <h2><?php echo $edit_mode ? 'Edit Medication' : 'Add New Medication'; ?></h2>
                        <p class="subtitle"><?php echo $edit_mode ? 'Update medication details' : 'Add a new medication to inventory'; ?></p>
                    </div>
                </div>
                <?php if ($edit_mode): ?>
                <a href="add-medication.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancel Edit
                </a>
                <?php endif; ?>
            </div>

            <form method="POST" id="medicationForm" novalidate>
                <input type="hidden" name="action" value="<?php echo $edit_mode ? 'update' : 'add'; ?>">
                <?php if ($edit_mode): ?>
                <input type="hidden" name="id" value="<?php echo $edit_id; ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <!-- Medication Name -->
                    <div class="form-group">
                        <label for="medication_name">
                            Medication Name <span class="required">*</span>
                            <span class="hint">(Brand name)</span>
                        </label>
                        <input type="text" id="medication_name" name="medication_name" 
                               placeholder="e.g., Paracetamol" 
                               value="<?php echo htmlspecialchars($form_data['medication_name']); ?>"
                               required>
                        <div class="field-error" id="medication_name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Generic Name -->
                    <div class="form-group">
                        <label for="generic_name">
                            Generic Name
                            <span class="hint">(Active ingredient)</span>
                        </label>
                        <input type="text" id="generic_name" name="generic_name" 
                               placeholder="e.g., Acetaminophen" 
                               value="<?php echo htmlspecialchars($form_data['generic_name']); ?>">
                    </div>

                    <!-- Category -->
                    <div class="form-group">
                        <label for="category">Category</label>
                        <select id="category" name="category">
                            <option value="">Select Category</option>
                            <?php foreach ($categories as $key => $value): ?>
                            <option value="<?php echo $key; ?>" <?php echo $form_data['category'] === $key ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($value); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Manufacturer -->
                    <div class="form-group">
                        <label for="manufacturer">Manufacturer</label>
                        <input type="text" id="manufacturer" name="manufacturer" 
                               placeholder="Manufacturer name" 
                               value="<?php echo htmlspecialchars($form_data['manufacturer']); ?>">
                    </div>

                    <!-- Batch Number -->
                    <div class="form-group">
                        <label for="batch_number">Batch Number</label>
                        <input type="text" id="batch_number" name="batch_number" 
                               placeholder="Batch/Lot number" 
                               value="<?php echo htmlspecialchars($form_data['batch_number']); ?>">
                        <div class="field-hint">Internal batch tracking number</div>
                    </div>

                    <!-- Location -->
                    <div class="form-group">
                        <label for="location">Storage Location</label>
                        <input type="text" id="location" name="location" 
                               placeholder="e.g., Shelf A-1" 
                               value="<?php echo htmlspecialchars($form_data['location']); ?>">
                        <div class="field-hint">Physical location in pharmacy</div>
                    </div>

                    <!-- Quantity -->
                    <div class="form-group">
                        <label for="quantity">
                            Quantity <span class="required">*</span>
                            <span class="hint">(Current stock)</span>
                        </label>
                        <input type="number" id="quantity" name="quantity" 
                               placeholder="0" min="0" 
                               value="<?php echo htmlspecialchars($form_data['quantity']); ?>"
                               required>
                        <div class="field-error" id="quantity_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Reorder Level -->
                    <div class="form-group">
                        <label for="reorder_level">
                            Reorder Level
                            <span class="hint">(Minimum stock before reorder)</span>
                        </label>
                        <input type="number" id="reorder_level" name="reorder_level" 
                               placeholder="10" min="0" 
                               value="<?php echo htmlspecialchars($form_data['reorder_level']); ?>">
                    </div>

                    <!-- Unit Price -->
                    <div class="form-group">
                        <label for="unit_price">
                            Unit Price ($)
                            <span class="hint">(Cost price)</span>
                        </label>
                        <input type="number" step="0.01" id="unit_price" name="unit_price" 
                               placeholder="0.00" min="0" 
                               value="<?php echo htmlspecialchars($form_data['unit_price']); ?>">
                    </div>

                    <!-- Selling Price -->
                    <div class="form-group">
                        <label for="selling_price">
                            Selling Price ($)
                            <span class="hint">(Retail price)</span>
                        </label>
                        <input type="number" step="0.01" id="selling_price" name="selling_price" 
                               placeholder="0.00" min="0" 
                               value="<?php echo htmlspecialchars($form_data['selling_price']); ?>">
                    </div>

                    <!-- Expiry Date -->
                    <div class="form-group">
                        <label for="expiry_date">Expiry Date</label>
                        <input type="date" id="expiry_date" name="expiry_date" 
                               value="<?php echo htmlspecialchars($form_data['expiry_date']); ?>">
                        <div class="field-hint">Set to manage expiring stock alerts</div>
                    </div>

                    <!-- Status -->
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="Active" <?php echo $form_data['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo $form_data['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                            <option value="Discontinued" <?php echo $form_data['status'] === 'Discontinued' ? 'selected' : ''; ?>>Discontinued</option>
                        </select>
                        <div class="field-hint">Active items appear in dispensing dropdown</div>
                    </div>

                    <?php if (isset($errors['general'])): ?>
                    <div class="form-group full-width">
                        <div class="field-error visible" style="color: var(--error); background: var(--error-bg); padding: 10px 14px; border-radius: var(--radius-sm); display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span><?php echo htmlspecialchars($errors['general']); ?></span>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="submitBtn">
                            <span class="btn-text">
                                <i class="fas <?php echo $edit_mode ? 'fa-save' : 'fa-plus'; ?>"></i>
                                <?php echo $edit_mode ? 'Update Medication' : 'Add Medication'; ?>
                            </span>
                            <span class="spinner"></span>
                        </button>
                        <?php if ($edit_mode): ?>
                        <a href="add-medication.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                        <?php endif; ?>
                        <button type="reset" class="btn btn-secondary" id="resetBtn">
                            <i class="fas fa-undo"></i> Reset Form
                        </button>
                    </div>
                </div>
            </form>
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
        // FORM VALIDATION
        // ============================================
        function showFieldError(fieldId, message) {
            const errorEl = document.getElementById(fieldId + '_error');
            const inputEl = document.getElementById(fieldId);
            if (errorEl) {
                errorEl.querySelector('span').textContent = message;
                errorEl.classList.add('visible');
            }
            if (inputEl) {
                inputEl.classList.add('error');
            }
        }

        function clearFieldError(fieldId) {
            const errorEl = document.getElementById(fieldId + '_error');
            const inputEl = document.getElementById(fieldId);
            if (errorEl) {
                errorEl.classList.remove('visible');
            }
            if (inputEl) {
                inputEl.classList.remove('error');
            }
        }

        // Real-time validation
        document.getElementById('medication_name').addEventListener('blur', function() {
            const value = this.value.trim();
            if (value === '') {
                showFieldError('medication_name', 'Medication name is required');
            } else {
                clearFieldError('medication_name');
            }
        });

        document.getElementById('medication_name').addEventListener('input', function() {
            if (this.value.trim() !== '') {
                clearFieldError('medication_name');
            }
        });

        document.getElementById('quantity').addEventListener('blur', function() {
            const value = parseInt(this.value);
            if (isNaN(value) || value < 0) {
                showFieldError('quantity', 'Quantity cannot be negative');
            } else {
                clearFieldError('quantity');
            }
        });

        document.getElementById('quantity').addEventListener('input', function() {
            const value = parseInt(this.value);
            if (!isNaN(value) && value >= 0) {
                clearFieldError('quantity');
            }
        });

        // Form submission
        document.getElementById('medicationForm').addEventListener('submit', function(e) {
            let isValid = true;
            
            const medicationName = document.getElementById('medication_name').value.trim();
            const quantity = parseInt(document.getElementById('quantity').value);
            
            if (!medicationName) {
                showFieldError('medication_name', 'Medication name is required');
                isValid = false;
            }
            
            if (isNaN(quantity) || quantity < 0) {
                showFieldError('quantity', 'Quantity cannot be negative');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
                
                const firstError = document.querySelector('.field-error.visible');
                if (firstError) {
                    firstError.closest('.form-group').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            } else {
                // Show loading state
                const submitBtn = document.getElementById('submitBtn');
                submitBtn.disabled = true;
                submitBtn.classList.add('loading');
            }
        });

        // ============================================
        // RESET FORM
        // ============================================
        document.getElementById('resetBtn').addEventListener('click', function(e) {
            e.preventDefault();
            
            showDialog(
                'Reset Form',
                'Are you sure you want to reset the form? All entered data will be cleared.',
                'warning',
                'Reset',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    document.getElementById('medicationForm').reset();
                    document.querySelectorAll('.field-error').forEach(el => el.classList.remove('visible'));
                    document.querySelectorAll('input, select').forEach(el => el.classList.remove('error'));
                    
                    <?php if ($edit_mode): ?>
                    window.location.href = 'add-medication.php';
                    <?php endif; ?>
                    
                    showToast('Form Reset', 'The form has been cleared.', 'success');
                }
            });
        });

        // ============================================
        // SHOW SUCCESS/ERROR TOASTS FROM PHP
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
            document.getElementById('submitBtn').disabled = false;
            document.getElementById('submitBtn').classList.remove('loading');
        });
        <?php endif; ?>

        <?php if (!empty($errors) && !isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            <?php foreach ($errors as $field => $message): ?>
            showFieldError('<?php echo $field; ?>', '<?php echo addslashes($message); ?>');
            <?php endforeach; ?>
            showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            document.getElementById('submitBtn').disabled = false;
            document.getElementById('submitBtn').classList.remove('loading');
            
            const firstError = document.querySelector('.field-error.visible');
            if (firstError) {
                setTimeout(() => {
                    firstError.closest('.form-group').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 300);
            }
        });
        <?php endif; ?>

        <?php if (isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Error', '<?php echo addslashes($errors['general']); ?>', 'error');
            document.getElementById('submitBtn').disabled = false;
            document.getElementById('submitBtn').classList.remove('loading');
        });
        <?php endif; ?>
    </script>
</body>
</html>