<?php
// reception/schedule-appointment.php - Schedule Appointment with full functionality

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

// Initialize variables
$errors = [];
$success = false;
$success_message = '';
$form_data = [
    'appointment_id' => '',
    'patient_id' => '',
    'doctor_id' => '',
    'appointment_date' => date('Y-m-d'),
    'appointment_time' => '09:00',
    'type' => '',
    'status' => 'Scheduled',
    'notes' => ''
];

// Get patients for dropdown
$patients = [];
try {
    $stmt = $pdo->query("SELECT id, patient_id, full_name FROM patients ORDER BY full_name ASC");
    $patients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
}

// Get doctors for dropdown (users with role 'doctor')
$doctors = [];
try {
    $stmt = $pdo->query("SELECT id, user_id, full_name, department FROM users WHERE role = 'doctor' AND is_active = 1 ORDER BY full_name ASC");
    $doctors = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching doctors: " . $e->getMessage());
}

// Appointment types
$appointment_types = [
    'Consultation' => 'Consultation',
    'Follow-up' => 'Follow-up',
    'Check-up' => 'Check-up',
    'Lab Results Review' => 'Lab Results Review',
    'Procedure' => 'Procedure',
    'Emergency' => 'Emergency',
    'Other' => 'Other'
];

// Get the next appointment ID
function getNextAppointmentId($pdo) {
    try {
        $stmt = $pdo->query("SELECT appointment_id FROM appointments ORDER BY appointment_id DESC LIMIT 1");
        $last = $stmt->fetch();
        
        if ($last) {
            $num = intval(substr($last['appointment_id'], 4)) + 1;
        } else {
            $num = 1;
        }
        
        return 'APP-' . str_pad($num, 4, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        error_log("Failed to generate appointment ID: " . $e->getMessage());
        return 'APP-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
    }
}

// Auto-generate appointment ID
$form_data['appointment_id'] = getNextAppointmentId($pdo);

// Get doctor availability (pre-booked times for the selected date)
function getDoctorAvailability($pdo, $doctor_id, $date) {
    $booked_slots = [];
    try {
        $stmt = $pdo->prepare("
            SELECT appointment_time 
            FROM appointments 
            WHERE doctor_id = ? AND appointment_date = ? AND status NOT IN ('Cancelled', 'No Show')
        ");
        $stmt->execute([$doctor_id, $date]);
        $results = $stmt->fetchAll();
        foreach ($results as $row) {
            $booked_slots[] = $row['appointment_time'];
        }
    } catch (PDOException $e) {
        error_log("Error fetching doctor availability: " . $e->getMessage());
    }
    return $booked_slots;
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'schedule') {
        // Get form data
        $form_data = [
            'appointment_id' => trim($_POST['appointment_id'] ?? ''),
            'patient_id' => trim($_POST['patient_id'] ?? ''),
            'doctor_id' => trim($_POST['doctor_id'] ?? ''),
            'appointment_date' => trim($_POST['appointment_date'] ?? ''),
            'appointment_time' => trim($_POST['appointment_time'] ?? ''),
            'type' => trim($_POST['type'] ?? ''),
            'status' => trim($_POST['status'] ?? 'Scheduled'),
            'notes' => trim($_POST['notes'] ?? '')
        ];
        
        // =============================================
        // VALIDATION
        // =============================================
        
        // Validate Appointment ID
        if (empty($form_data['appointment_id'])) {
            $errors['appointment_id'] = 'Appointment ID is required';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id FROM appointments WHERE appointment_id = ?");
                $stmt->execute([$form_data['appointment_id']]);
                if ($stmt->fetch()) {
                    $errors['appointment_id'] = 'This Appointment ID already exists';
                }
            } catch (PDOException $e) {
                error_log("Error checking appointment ID: " . $e->getMessage());
            }
        }
        
        // Validate Patient
        if (empty($form_data['patient_id'])) {
            $errors['patient_id'] = 'Please select a patient';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id FROM patients WHERE id = ?");
                $stmt->execute([$form_data['patient_id']]);
                if (!$stmt->fetch()) {
                    $errors['patient_id'] = 'Selected patient does not exist';
                }
            } catch (PDOException $e) {
                error_log("Error checking patient: " . $e->getMessage());
            }
        }
        
        // Validate Doctor
        if (empty($form_data['doctor_id'])) {
            $errors['doctor_id'] = 'Please select a doctor';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'doctor' AND is_active = 1");
                $stmt->execute([$form_data['doctor_id']]);
                if (!$stmt->fetch()) {
                    $errors['doctor_id'] = 'Selected doctor is not available';
                }
            } catch (PDOException $e) {
                error_log("Error checking doctor: " . $e->getMessage());
            }
        }
        
        // Validate Appointment Date
        if (empty($form_data['appointment_date'])) {
            $errors['appointment_date'] = 'Appointment date is required';
        } else {
            $date = DateTime::createFromFormat('Y-m-d', $form_data['appointment_date']);
            if (!$date || $date->format('Y-m-d') !== $form_data['appointment_date']) {
                $errors['appointment_date'] = 'Please enter a valid date';
            } else {
                // Check if date is in the past
                $now = new DateTime();
                $today = new DateTime($now->format('Y-m-d'));
                if ($date < $today) {
                    $errors['appointment_date'] = 'Appointment date cannot be in the past';
                }
            }
        }
        
        // Validate Appointment Time
        if (empty($form_data['appointment_time'])) {
            $errors['appointment_time'] = 'Appointment time is required';
        } else {
            $time = DateTime::createFromFormat('H:i', $form_data['appointment_time']);
            if (!$time) {
                $errors['appointment_time'] = 'Please enter a valid time';
            }
        }
        
        // Validate Type
        if (empty($form_data['type'])) {
            $errors['type'] = 'Please select appointment type';
        }
        
        // Check for overlapping appointments
        if (empty($errors) && !empty($form_data['doctor_id']) && !empty($form_data['appointment_date']) && !empty($form_data['appointment_time'])) {
            try {
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) as count 
                    FROM appointments 
                    WHERE doctor_id = ? 
                    AND appointment_date = ? 
                    AND appointment_time = ? 
                    AND status NOT IN ('Cancelled', 'No Show')
                ");
                $stmt->execute([$form_data['doctor_id'], $form_data['appointment_date'], $form_data['appointment_time']]);
                $result = $stmt->fetch();
                if ($result['count'] > 0) {
                    $errors['appointment_time'] = 'This time slot is already booked. Please choose another time.';
                }
            } catch (PDOException $e) {
                error_log("Error checking overlapping appointments: " . $e->getMessage());
            }
        }
        
        // If no errors, insert appointment
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO appointments (
                        appointment_id, patient_id, doctor_id, 
                        appointment_date, appointment_time, type, status, notes
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                $result = $stmt->execute([
                    $form_data['appointment_id'],
                    $form_data['patient_id'],
                    $form_data['doctor_id'],
                    $form_data['appointment_date'],
                    $form_data['appointment_time'],
                    $form_data['type'],
                    $form_data['status'],
                    $form_data['notes'] ?: null
                ]);
                
                if ($result) {
                    $success = true;
                    $success_message = "Appointment scheduled successfully!";
                    
                    // Generate new ID for next appointment
                    $form_data['appointment_id'] = getNextAppointmentId($pdo);
                    // Clear form data except appointment_id
                    $form_data['patient_id'] = '';
                    $form_data['doctor_id'] = '';
                    $form_data['appointment_date'] = date('Y-m-d');
                    $form_data['appointment_time'] = '09:00';
                    $form_data['type'] = '';
                    $form_data['status'] = 'Scheduled';
                    $form_data['notes'] = '';
                } else {
                    $errors['general'] = 'Failed to schedule appointment. Please try again.';
                }
                
            } catch (PDOException $e) {
                error_log("Error adding appointment: " . $e->getMessage());
                $errors['general'] = 'A database error occurred. Please try again.';
            }
        }
    }
}

// Get statistics
$stats = [
    'today_appointments' => 0,
    'total_appointments' => 0,
    'pending_appointments' => 0
];

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM appointments WHERE appointment_date = CURDATE()");
    $stats['today_appointments'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM appointments");
    $stats['total_appointments'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM appointments WHERE status = 'Scheduled'");
    $stats['pending_appointments'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}

// Get doctor availability for the selected date (if doctor and date are set)
$booked_slots = [];
if (!empty($_POST['doctor_id']) && !empty($_POST['appointment_date'])) {
    $booked_slots = getDoctorAvailability($pdo, $_POST['doctor_id'], $_POST['appointment_date']);
} elseif (!empty($_GET['doctor']) && !empty($_GET['date'])) {
    $booked_slots = getDoctorAvailability($pdo, $_GET['doctor'], $_GET['date']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Appointment - Front Desk</title>
    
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

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: var(--accent);">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-day"></i> Today</h3>
                    <i class="fas fa-calendar-day" style="color: var(--accent);"></i>
                </div>
                <div class="number"><?php echo $stats['today_appointments']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Pending</h3>
                    <i class="fas fa-clock" style="color: var(--warning);"></i>
                </div>
                <div class="number"><?php echo $stats['pending_appointments']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> Total</h3>
                    <i class="fas fa-calendar-alt" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo $stats['total_appointments']; ?></div>
            </div>
        </div>

        <!-- Schedule Appointment Form -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-calendar-plus"></i>
                    <div>
                        <h2>Schedule Appointment</h2>
                        <p class="subtitle">Book a new appointment for a patient</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="appointmentForm" novalidate>
                <input type="hidden" name="action" value="schedule">

                <div class="form-grid">
                    <!-- Appointment ID -->
                    <div class="form-group">
                        <label for="appointment_id">
                            Appointment ID <span class="required">*</span>
                            <span class="hint">(auto-generated)</span>
                        </label>
                        <input type="text" id="appointment_id" name="appointment_id" 
                               value="<?php echo htmlspecialchars($form_data['appointment_id']); ?>" 
                               readonly style="background: var(--surface);">
                        <div class="field-error" id="appointment_id_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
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
                            No patients found. <a href="register-patient.php" style="color: var(--accent);">Register a patient</a> first.
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Doctor -->
                    <div class="form-group">
                        <label for="doctor_id">Doctor <span class="required">*</span></label>
                        <select id="doctor_id" name="doctor_id">
                            <option value="">Select Doctor</option>
                            <?php foreach ($doctors as $doctor): ?>
                            <option value="<?php echo $doctor['id']; ?>" <?php echo $form_data['doctor_id'] == $doctor['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($doctor['full_name'] . ' (' . ($doctor['department'] ?? 'General') . ')'); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="field-error" id="doctor_id_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <?php if (count($doctors) === 0): ?>
                        <div class="field-hint" style="color: var(--warning);">
                            <i class="fas fa-exclamation-triangle"></i> 
                            No doctors available. Please contact administrator.
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Appointment Date -->
                    <div class="form-group">
                        <label for="appointment_date">Appointment Date <span class="required">*</span></label>
                        <input type="date" id="appointment_date" name="appointment_date" 
                               value="<?php echo htmlspecialchars($form_data['appointment_date']); ?>"
                               min="<?php echo date('Y-m-d'); ?>">
                        <div class="field-error" id="appointment_date_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Appointment Time -->
                    <div class="form-group">
                        <label for="appointment_time">Appointment Time <span class="required">*</span></label>
                        <input type="time" id="appointment_time" name="appointment_time" 
                               value="<?php echo htmlspecialchars($form_data['appointment_time']); ?>"
                               step="900">
                        <div class="field-error" id="appointment_time_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">Select appointment time (15-minute intervals)</div>
                    </div>

                    <!-- Appointment Type -->
                    <div class="form-group">
                        <label for="type">Appointment Type <span class="required">*</span></label>
                        <select id="type" name="type">
                            <option value="">Select Type</option>
                            <?php foreach ($appointment_types as $key => $value): ?>
                            <option value="<?php echo $key; ?>" <?php echo $form_data['type'] === $key ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($value); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="field-error" id="type_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Status -->
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="Scheduled" <?php echo $form_data['status'] === 'Scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                            <option value="In Progress" <?php echo $form_data['status'] === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="Completed" <?php echo $form_data['status'] === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="Cancelled" <?php echo $form_data['status'] === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            <option value="No Show" <?php echo $form_data['status'] === 'No Show' ? 'selected' : ''; ?>>No Show</option>
                        </select>
                    </div>

                    <!-- Notes -->
                    <div class="form-group full-width">
                        <label for="notes">Notes</label>
                        <textarea id="notes" name="notes" rows="3" 
                                  placeholder="Any additional notes about the appointment"><?php echo htmlspecialchars($form_data['notes']); ?></textarea>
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
                            <span class="btn-text"><i class="fas fa-calendar-check"></i> Schedule Appointment</span>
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
        document.getElementById('patient_id').addEventListener('change', function() {
            if (this.value) {
                clearFieldError('patient_id');
            }
        });

        document.getElementById('doctor_id').addEventListener('change', function() {
            if (this.value) {
                clearFieldError('doctor_id');
            }
        });

        document.getElementById('appointment_date').addEventListener('change', function() {
            const value = this.value;
            if (!value) {
                showFieldError('appointment_date', 'Appointment date is required');
            } else {
                const date = new Date(value);
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                if (date < today) {
                    showFieldError('appointment_date', 'Appointment date cannot be in the past');
                } else {
                    clearFieldError('appointment_date');
                }
            }
        });

        document.getElementById('appointment_time').addEventListener('change', function() {
            if (this.value) {
                clearFieldError('appointment_time');
            }
        });

        document.getElementById('type').addEventListener('change', function() {
            if (this.value) {
                clearFieldError('type');
            }
        });

        // Form submission
        document.getElementById('appointmentForm').addEventListener('submit', function(e) {
            let isValid = true;
            
            const patientId = document.getElementById('patient_id').value;
            const doctorId = document.getElementById('doctor_id').value;
            const appointmentDate = document.getElementById('appointment_date').value;
            const appointmentTime = document.getElementById('appointment_time').value;
            const type = document.getElementById('type').value;
            
            if (!patientId) {
                showFieldError('patient_id', 'Please select a patient');
                isValid = false;
            }
            
            if (!doctorId) {
                showFieldError('doctor_id', 'Please select a doctor');
                isValid = false;
            }
            
            if (!appointmentDate) {
                showFieldError('appointment_date', 'Appointment date is required');
                isValid = false;
            } else {
                const date = new Date(appointmentDate);
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                if (date < today) {
                    showFieldError('appointment_date', 'Appointment date cannot be in the past');
                    isValid = false;
                }
            }
            
            if (!appointmentTime) {
                showFieldError('appointment_time', 'Appointment time is required');
                isValid = false;
            }
            
            if (!type) {
                showFieldError('type', 'Please select appointment type');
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
                    document.getElementById('appointmentForm').reset();
                    document.querySelectorAll('.field-error').forEach(el => el.classList.remove('visible'));
                    document.querySelectorAll('input, select, textarea').forEach(el => el.classList.remove('error'));
                    document.getElementById('appointment_date').value = '<?php echo date('Y-m-d'); ?>';
                    showToast('Form Reset', 'The form has been cleared.', 'success');
                }
            });
        });

        // ============================================
        // SHOW SUCCESS/ERROR TOASTS FROM PHP
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Appointment Scheduled Successfully! 🎉', '<?php echo addslashes($success_message); ?>', 'success', 5000);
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