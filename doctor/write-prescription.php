<?php
// doctor/write-prescription.php - Write Prescription with full functionality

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
$doctor_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

// Get database connection
$pdo = getDBConnection();

// Initialize variables
$errors = [];
$success = false;
$success_message = '';
$form_data = [
    'prescription_id' => '',
    'patient_id' => '',
    'diagnosis' => '',
    'notes' => '',
    'items' => []
];

// Get patients for dropdown
$patients = [];
try {
    $stmt = $pdo->prepare("SELECT id, patient_id, full_name FROM patients WHERE created_by = ? ORDER BY full_name ASC");
    $stmt->execute([$doctor_user_id]);
    $patients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
}

// Get the next prescription ID
function getNextPrescriptionId($pdo) {
    try {
        $stmt = $pdo->query("SELECT prescription_id FROM prescriptions ORDER BY prescription_id DESC LIMIT 1");
        $last = $stmt->fetch();
        
        if ($last) {
            $num = intval(substr($last['prescription_id'], 4)) + 1;
        } else {
            $num = 1;
        }
        
        return 'PRS-' . str_pad($num, 4, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        error_log("Failed to generate prescription ID: " . $e->getMessage());
        return 'PRS-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
    }
}

// Auto-generate prescription ID
$form_data['prescription_id'] = getNextPrescriptionId($pdo);

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save') {
        // Get form data
        $patient_id = trim($_POST['patient_id'] ?? '');
        $diagnosis = trim($_POST['diagnosis'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        
        // Get prescription items
        $medication_names = $_POST['medication_name'] ?? [];
        $dosages = $_POST['dosage'] ?? [];
        $frequencies = $_POST['frequency'] ?? [];
        $durations = $_POST['duration'] ?? [];
        $instructions = $_POST['instructions'] ?? [];
        
        // Validate
        if (empty($patient_id)) {
            $errors['patient_id'] = 'Please select a patient';
        }
        
        if (empty($diagnosis)) {
            $errors['diagnosis'] = 'Diagnosis is required';
        }
        
        // Check if at least one medication is added
        $has_medication = false;
        foreach ($medication_names as $name) {
            if (!empty(trim($name))) {
                $has_medication = true;
                break;
            }
        }
        
        if (!$has_medication) {
            $errors['medications'] = 'Please add at least one medication';
        }
        
        if (empty($errors)) {
            try {
                // Start transaction
                $pdo->beginTransaction();
                
                // Insert prescription
                $prescription_id = $form_data['prescription_id'];
                $stmt = $pdo->prepare("
                    INSERT INTO prescriptions (prescription_id, patient_id, doctor_id, diagnosis, notes)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$prescription_id, $patient_id, $doctor_user_id, $diagnosis, $notes]);
                
                // Get the prescription ID
                $prescription_db_id = $pdo->lastInsertId();
                
                // Insert prescription items
                $stmt = $pdo->prepare("
                    INSERT INTO prescription_items (prescription_id, medication_name, dosage, frequency, duration, instructions)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                
                foreach ($medication_names as $index => $name) {
                    $name = trim($name);
                    if (!empty($name)) {
                        $dosage = trim($dosages[$index] ?? '');
                        $frequency = trim($frequencies[$index] ?? '');
                        $duration = trim($durations[$index] ?? '');
                        $instruction = trim($instructions[$index] ?? '');
                        
                        $stmt->execute([
                            $prescription_db_id,
                            $name,
                            $dosage,
                            $frequency,
                            $duration,
                            $instruction
                        ]);
                    }
                }
                
                $pdo->commit();
                $success = true;
                $success_message = "Prescription created successfully!";
                
                // Generate new ID for next prescription
                $form_data['prescription_id'] = getNextPrescriptionId($pdo);
                $form_data['patient_id'] = '';
                $form_data['diagnosis'] = '';
                $form_data['notes'] = '';
                $form_data['items'] = [];
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log("Error saving prescription: " . $e->getMessage());
                $errors['general'] = 'Failed to save prescription. Please try again.';
            }
        } else {
            // Keep form data for display
            $form_data['patient_id'] = $patient_id;
            $form_data['diagnosis'] = $diagnosis;
            $form_data['notes'] = $notes;
            $form_data['items'] = [];
            
            foreach ($medication_names as $index => $name) {
                if (!empty(trim($name))) {
                    $form_data['items'][] = [
                        'medication_name' => trim($name),
                        'dosage' => trim($dosages[$index] ?? ''),
                        'frequency' => trim($frequencies[$index] ?? ''),
                        'duration' => trim($durations[$index] ?? ''),
                        'instructions' => trim($instructions[$index] ?? '')
                    ];
                }
            }
        }
    }
}

// Get statistics
$stats = [
    'total_prescriptions' => 0,
    'today_prescriptions' => 0,
    'total_patients' => 0
];

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM prescriptions WHERE doctor_id = ?");
    $stmt->execute([$doctor_user_id]);
    $stats['total_prescriptions'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM prescriptions WHERE doctor_id = ? AND DATE(created_at) = CURDATE()");
    $stmt->execute([$doctor_user_id]);
    $stats['today_prescriptions'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM patients WHERE created_by = ?");
    $stmt->execute([$doctor_user_id]);
    $stats['total_patients'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Write Prescription - Carepoint HMS</title>
    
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

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 12px;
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

        /* Medication items styling */
        .medication-item {
            display: grid;
            grid-template-columns: 3fr 1.5fr 1.5fr 1.5fr 2fr 0.5fr;
            gap: 8px;
            align-items: center;
            padding: 10px;
            background: var(--surface);
            border-radius: var(--radius-sm);
            margin-bottom: 8px;
        }

        .medication-item .remove-btn {
            background: none;
            border: none;
            color: var(--error);
            cursor: pointer;
            font-size: 18px;
            padding: 4px;
            transition: color 0.2s;
        }

        .medication-item .remove-btn:hover {
            color: #c82333;
        }

        .medication-item input,
        .medication-item select {
            padding: 6px 8px;
            font-size: 13px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
        }

        .medication-item input:focus,
        .medication-item select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }

        .add-medication-btn {
            grid-column: 1 / -1;
            padding: 8px;
            background: var(--accent-soft);
            border: 2px dashed var(--accent);
            border-radius: var(--radius-sm);
            color: var(--accent-dark);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 13px;
        }

        .add-medication-btn:hover {
            background: var(--accent);
            color: white;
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
            .medication-item {
                grid-template-columns: 1fr;
                gap: 6px;
            }
            .medication-item .remove-btn {
                text-align: right;
            }
            .add-medication-btn { grid-column: 1; }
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
                <h1>Carepoint <span>Doctor</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-md"></i>
                    <?php echo htmlspecialchars($doctor_name); ?> · <?php echo htmlspecialchars($doctor_id); ?>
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
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-prescription"></i> Total Prescriptions</h3>
                    <i class="fas fa-prescription" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_prescriptions']); ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-day"></i> Today</h3>
                    <i class="fas fa-calendar-day" style="color: var(--good);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['today_prescriptions']); ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-users"></i> Total Patients</h3>
                    <i class="fas fa-users" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_patients']); ?></div>
            </div>
        </div>

        <!-- Write Prescription Form -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-prescription"></i>
                    <div>
                        <h2>Write Prescription</h2>
                        <p class="subtitle">Create a new prescription for your patient</p>
                    </div>
                </div>
                <a href="prescriptions.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-arrow-left"></i> View All Prescriptions
                </a>
            </div>

            <form method="POST" id="prescriptionForm">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="prescription_id" id="prescription_id" 
                       value="<?php echo htmlspecialchars($form_data['prescription_id']); ?>">

                <div class="form-grid">
                    <!-- Prescription ID -->
                    <div class="form-group">
                        <label for="prescription_id_display">Prescription ID</label>
                        <input type="text" id="prescription_id_display" 
                               value="<?php echo htmlspecialchars($form_data['prescription_id']); ?>" 
                               disabled style="background: var(--surface); font-weight: 600;">
                    </div>

                    <!-- Patient -->
                    <div class="form-group">
                        <label for="patient_id">Patient <span class="required">*</span></label>
                        <select id="patient_id" name="patient_id">
                            <option value="">Select Patient</option>
                            <?php foreach ($patients as $patient): ?>
                            <option value="<?php echo $patient['id']; ?>" <?php echo $form_data['patient_id'] == $patient['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($patient['patient_id'] . ' - ' . $patient['full_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="field-error" id="patient_id_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <?php if (count($patients) === 0): ?>
                        <div class="field-hint" style="color: var(--warning);">
                            <i class="fas fa-exclamation-triangle"></i> 
                            No patients found. <a href="add-patient.php" style="color: var(--accent);">Add a patient</a> first.
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Diagnosis -->
                    <div class="form-group full-width">
                        <label for="diagnosis">Diagnosis <span class="required">*</span></label>
                        <textarea id="diagnosis" name="diagnosis" rows="2" 
                                  placeholder="Enter diagnosis or condition"><?php echo htmlspecialchars($form_data['diagnosis']); ?></textarea>
                        <div class="field-error" id="diagnosis_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Medications Section -->
                    <div class="form-group full-width">
                        <label>Medications <span class="required">*</span></label>
                        <div id="medicationsContainer">
                            <?php 
                            $items = !empty($form_data['items']) ? $form_data['items'] : [['medication_name' => '', 'dosage' => '', 'frequency' => '', 'duration' => '', 'instructions' => '']];
                            foreach ($items as $index => $item): 
                            ?>
                            <div class="medication-item" data-index="<?php echo $index; ?>">
                                <input type="text" name="medication_name[]" 
                                       placeholder="Medication name *" 
                                       value="<?php echo htmlspecialchars($item['medication_name'] ?? ''); ?>">
                                <input type="text" name="dosage[]" 
                                       placeholder="Dosage" 
                                       value="<?php echo htmlspecialchars($item['dosage'] ?? ''); ?>">
                                <input type="text" name="frequency[]" 
                                       placeholder="Frequency" 
                                       value="<?php echo htmlspecialchars($item['frequency'] ?? ''); ?>">
                                <input type="text" name="duration[]" 
                                       placeholder="Duration" 
                                       value="<?php echo htmlspecialchars($item['duration'] ?? ''); ?>">
                                <input type="text" name="instructions[]" 
                                       placeholder="Instructions" 
                                       value="<?php echo htmlspecialchars($item['instructions'] ?? ''); ?>">
                                <button type="button" class="remove-btn" onclick="removeMedication(this)" 
                                        <?php echo $index === 0 ? 'style="visibility:hidden;"' : ''; ?>>
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="add-medication-btn" onclick="addMedication()">
                            <i class="fas fa-plus"></i> Add Another Medication
                        </button>
                        <div class="field-error" id="medications_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div class="form-group full-width">
                        <label for="notes">Additional Notes</label>
                        <textarea id="notes" name="notes" rows="2" 
                                  placeholder="Any additional notes about the prescription"><?php echo htmlspecialchars($form_data['notes']); ?></textarea>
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
                            <span class="btn-text"><i class="fas fa-save"></i> Create Prescription</span>
                            <span class="spinner"></span>
                        </button>
                        <button type="reset" class="btn btn-secondary" id="resetBtn">
                            <i class="fas fa-undo"></i> Reset Form
                        </button>
                        <a href="dashboard.php" class="btn btn-secondary" style="text-decoration: none;">
                            <i class="fas fa-times"></i> Cancel
                        </a>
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
        // MEDICATION MANAGEMENT
        // ============================================
        let medicationCount = <?php echo count($form_data['items']) > 0 ? count($form_data['items']) : 1; ?>;

        function addMedication() {
            const container = document.getElementById('medicationsContainer');
            const items = container.querySelectorAll('.medication-item');
            
            // If there are hidden remove buttons (first item), show them
            const firstItem = items[0];
            if (firstItem) {
                const removeBtn = firstItem.querySelector('.remove-btn');
                if (removeBtn && removeBtn.style.visibility === 'hidden') {
                    removeBtn.style.visibility = 'visible';
                }
            }
            
            const newItem = document.createElement('div');
            newItem.className = 'medication-item';
            newItem.dataset.index = medicationCount;
            newItem.innerHTML = `
                <input type="text" name="medication_name[]" placeholder="Medication name *">
                <input type="text" name="dosage[]" placeholder="Dosage">
                <input type="text" name="frequency[]" placeholder="Frequency">
                <input type="text" name="duration[]" placeholder="Duration">
                <input type="text" name="instructions[]" placeholder="Instructions">
                <button type="button" class="remove-btn" onclick="removeMedication(this)">
                    <i class="fas fa-times"></i>
                </button>
            `;
            container.appendChild(newItem);
            medicationCount++;
            
            // Clear error
            const errorEl = document.getElementById('medications_error');
            if (errorEl) {
                errorEl.classList.remove('visible');
            }
        }

        function removeMedication(button) {
            const item = button.closest('.medication-item');
            const container = document.getElementById('medicationsContainer');
            const items = container.querySelectorAll('.medication-item');
            
            if (items.length <= 1) {
                showToast('Cannot Remove', 'At least one medication is required.', 'warning');
                return;
            }
            
            showDialog(
                'Remove Medication',
                'Are you sure you want to remove this medication?',
                'warning',
                'Remove',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    item.remove();
                    
                    // If only one item left, hide its remove button
                    const remaining = container.querySelectorAll('.medication-item');
                    if (remaining.length === 1) {
                        const removeBtn = remaining[0].querySelector('.remove-btn');
                        if (removeBtn) {
                            removeBtn.style.visibility = 'hidden';
                        }
                    }
                    
                    // Clear error
                    const errorEl = document.getElementById('medications_error');
                    if (errorEl) {
                        errorEl.classList.remove('visible');
                    }
                }
            });
        }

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

        document.getElementById('patient_id').addEventListener('change', function() {
            if (this.value) {
                clearFieldError('patient_id');
            }
        });

        document.getElementById('diagnosis').addEventListener('blur', function() {
            if (!this.value.trim()) {
                showFieldError('diagnosis', 'Diagnosis is required');
            } else {
                clearFieldError('diagnosis');
            }
        });

        document.getElementById('diagnosis').addEventListener('input', function() {
            if (this.value.trim()) {
                clearFieldError('diagnosis');
            }
        });

        // Check medications on submit
        document.getElementById('prescriptionForm').addEventListener('submit', function(e) {
            let isValid = true;
            
            const patientId = document.getElementById('patient_id').value;
            const diagnosis = document.getElementById('diagnosis').value.trim();
            
            if (!patientId) {
                showFieldError('patient_id', 'Please select a patient');
                isValid = false;
            }
            
            if (!diagnosis) {
                showFieldError('diagnosis', 'Diagnosis is required');
                isValid = false;
            }
            
            // Check medications
            const medicationInputs = document.querySelectorAll('input[name="medication_name[]"]');
            let hasMedication = false;
            medicationInputs.forEach(input => {
                if (input.value.trim()) {
                    hasMedication = true;
                }
            });
            
            if (!hasMedication) {
                const errorEl = document.getElementById('medications_error');
                if (errorEl) {
                    errorEl.querySelector('span').textContent = 'Please add at least one medication';
                    errorEl.classList.add('visible');
                }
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
                    window.location.reload();
                }
            });
        });

        // ============================================
        // SHOW SUCCESS/ERROR TOASTS FROM PHP
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Prescription Created Successfully! 🎉', '<?php echo addslashes($success_message); ?>', 'success', 5000);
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