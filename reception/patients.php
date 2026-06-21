<?php
// reception/patients.php - Patient List with full functionality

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
$patients = [];
$errors = [];
$success = false;
$success_message = '';
$search_query = '';
$filter_gender = '';
$filter_blood_group = '';
$current_page = 1;
$per_page = 15;
$total_pages = 1;
$total_records = 0;
$view_patient = null;
$edit_patient = null;

// Blood groups for filter
$blood_groups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

// Get filters from GET
if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
}
if (isset($_GET['gender'])) {
    $filter_gender = trim($_GET['gender']);
}
if (isset($_GET['blood_group'])) {
    $filter_blood_group = trim($_GET['blood_group']);
}
if (isset($_GET['page']) && is_numeric($_GET['page'])) {
    $current_page = intval($_GET['page']);
}

// View specific patient
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $patient_id = intval($_GET['view']);
    try {
        $stmt = $pdo->prepare("
            SELECT p.*, 
                   u.full_name as created_by_name,
                   (SELECT COUNT(*) FROM appointments WHERE patient_id = p.id) as total_appointments
            FROM patients p
            LEFT JOIN users u ON p.created_by = u.id
            WHERE p.id = ?
        ");
        $stmt->execute([$patient_id]);
        $view_patient = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching patient: " . $e->getMessage());
    }
}

// Edit patient - get data
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $patient_id = intval($_GET['edit']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
        $stmt->execute([$patient_id]);
        $edit_patient = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching patient for edit: " . $e->getMessage());
    }
}

// Handle patient update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $date_of_birth = trim($_POST['date_of_birth'] ?? '');
        $gender = trim($_POST['gender'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $emergency_contact = trim($_POST['emergency_contact'] ?? '');
        $blood_group = trim($_POST['blood_group'] ?? '');
        $allergies = trim($_POST['allergies'] ?? '');
        $medical_history = trim($_POST['medical_history'] ?? '');
        
        // Validate
        if (empty($full_name)) {
            $errors['full_name'] = 'Full name is required';
        }
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address';
        }
        if (!empty($phone) && !preg_match('/^[0-9+\-\s\(\)]{7,20}$/', $phone)) {
            $errors['phone'] = 'Please enter a valid phone number';
        }
        if (empty($date_of_birth)) {
            $errors['date_of_birth'] = 'Date of birth is required';
        }
        if (empty($gender)) {
            $errors['gender'] = 'Please select gender';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE patients 
                    SET full_name = ?, email = ?, phone = ?, date_of_birth = ?, 
                        gender = ?, address = ?, emergency_contact = ?, 
                        blood_group = ?, allergies = ?, medical_history = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $full_name, $email ?: null, $phone ?: null, $date_of_birth,
                    $gender, $address ?: null, $emergency_contact ?: null,
                    $blood_group ?: null, $allergies ?: null, $medical_history ?: null,
                    $id
                ]);
                $success = true;
                $success_message = "Patient updated successfully!";
                $edit_patient = null;
                
                // Refresh patient data
                $stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
                $stmt->execute([$id]);
                $edit_patient = $stmt->fetch();
            } catch (PDOException $e) {
                error_log("Error updating patient: " . $e->getMessage());
                $errors['general'] = 'Failed to update patient. Please try again.';
            }
        }
    }
    
    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        
        // Check if patient has appointments
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM appointments WHERE patient_id = ?");
            $stmt->execute([$id]);
            $appointments = $stmt->fetch()['count'];
            
            if ($appointments > 0) {
                $errors['general'] = "Cannot delete patient with existing appointments.";
            } else {
                $stmt = $pdo->prepare("DELETE FROM patients WHERE id = ?");
                $stmt->execute([$id]);
                $success = true;
                $success_message = "Patient deleted successfully!";
            }
        } catch (PDOException $e) {
            error_log("Error deleting patient: " . $e->getMessage());
            $errors['general'] = 'Failed to delete patient.';
        }
    }
}

// Build query for patients list
$query = "SELECT p.*, 
          (SELECT COUNT(*) FROM appointments WHERE patient_id = p.id) as total_appointments
          FROM patients p
          WHERE 1=1";
$count_query = "SELECT COUNT(*) as total FROM patients WHERE 1=1";
$params = [];

// Apply filters
if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (p.patient_id LIKE ? OR p.full_name LIKE ? OR p.email LIKE ? OR p.phone LIKE ?)";
    $count_query .= " AND (p.patient_id LIKE ? OR p.full_name LIKE ? OR p.email LIKE ? OR p.phone LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
}

if (!empty($filter_gender)) {
    $query .= " AND p.gender = ?";
    $count_query .= " AND p.gender = ?";
    $params[] = $filter_gender;
}

if (!empty($filter_blood_group)) {
    $query .= " AND p.blood_group = ?";
    $count_query .= " AND p.blood_group = ?";
    $params[] = $filter_blood_group;
}

// Get total records
try {
    $stmt = $pdo->prepare($count_query);
    $stmt->execute($params);
    $result = $stmt->fetch();
    $total_records = $result['total'] ?? 0;
    $total_pages = ceil($total_records / $per_page);
    
    // Add ordering and pagination
    $offset = ($current_page - 1) * $per_page;
    $query .= " ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $per_page;
    $params[] = $offset;
    
    // Get patients
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $patients = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
    $patients = [];
}

// Get statistics
$stats = [
    'total' => 0,
    'male' => 0,
    'female' => 0,
    'this_month' => 0
];

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients");
    $stats['total'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients WHERE gender = 'Male'");
    $stats['male'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients WHERE gender = 'Female'");
    $stats['female'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
    $stats['this_month'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching statistics: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient List - Front Desk</title>
    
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

        .filters-section {
            display: flex;
            gap: 12px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .filter-group label {
            font-size: 12px;
            font-weight: 600;
            color: var(--ink-soft);
            white-space: nowrap;
        }

        .filter-group select {
            padding: 8px 12px;
            font-size: 13px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            background: var(--card);
            color: var(--ink);
            min-width: 120px;
        }

        .filter-group select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }

        .search-wrapper {
            flex: 1;
            position: relative;
            min-width: 200px;
        }

        .search-wrapper i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--ink-faint);
        }

        .search-wrapper input {
            width: 100%;
            padding: 8px 12px 8px 36px;
            font-size: 13px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            background: var(--card);
            color: var(--ink);
        }

        .search-wrapper input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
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

        .code-badge {
            font-family: var(--font-mono);
            background: var(--surface);
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 12px;
        }

        .gender-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .gender-badge.male { background: #d1ecf1; color: #0c5460; }
        .gender-badge.female { background: #f8d7da; color: #721c24; }
        .gender-badge.other { background: #e8daef; color: #6c3483; }

        .blood-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            background: var(--surface);
        }

        .actions {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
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

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 20px;
            flex-wrap: wrap;
        }

        .pagination .page-btn {
            padding: 6px 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            background: var(--card);
            color: var(--ink);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }

        .pagination .page-btn:hover {
            border-color: var(--accent);
            background: var(--accent-soft);
        }

        .pagination .page-btn.active {
            border-color: var(--accent-dark);
            background: var(--accent-dark);
            color: #fff;
        }

        .pagination .page-btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .pagination .page-info {
            font-size: 13px;
            color: var(--ink-soft);
        }

        /* Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            z-index: 10001;
            justify-content: center;
            align-items: center;
            animation: fadeIn 0.3s ease;
            padding: 20px;
        }

        .modal-overlay.active { display: flex !important; }

        .modal-box {
            background: var(--card);
            border-radius: var(--radius-lg);
            padding: 32px;
            max-width: 700px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 24px 80px rgba(0, 0, 0, 0.3);
        }

        .modal-box .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--line-soft);
        }

        .modal-box .modal-header h3 {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 20px;
            color: var(--navy-900);
        }

        .modal-box .modal-header .close-modal {
            background: none;
            border: none;
            font-size: 28px;
            color: var(--ink-faint);
            cursor: pointer;
            transition: color 0.2s;
            padding: 0 8px;
        }

        .modal-box .modal-header .close-modal:hover { color: var(--ink); }

        .patient-detail {
            margin-bottom: 14px;
        }

        .patient-detail .label {
            font-size: 12px;
            color: var(--ink-soft);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .patient-detail .value {
            font-size: 15px;
            color: var(--ink);
            margin-top: 2px;
        }

        .patient-detail .value strong {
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
            gap: 10px;
            padding-top: 16px;
            border-top: 1px solid var(--line-soft);
        }

        .highlight-edit {
            animation: highlightPulse 2s ease;
        }

        @keyframes highlightPulse {
            0% { border-left-color: var(--accent); border-left-width: 4px; }
            50% { border-left-color: var(--accent); border-left-width: 8px; }
            100% { border-left-color: var(--accent); border-left-width: 4px; }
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
            .card { padding: 16px 18px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .filters-section { flex-direction: column; align-items: stretch; }
            .filter-group { flex-wrap: wrap; }
            .search-wrapper { min-width: 100%; }
            .dialog-buttons { flex-direction: column; }
            .modal-box { padding: 20px; margin: 10px; }
            .form-grid { grid-template-columns: 1fr; }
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

    <!-- Dialog Overlay -->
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

    <!-- View Patient Modal -->
    <div class="modal-overlay" id="viewModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-user"></i> Patient Details</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <?php if ($view_patient): ?>
            <div style="margin-bottom: 20px; background: var(--surface); padding: 16px; border-radius: var(--radius-sm);">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="patient-detail">
                        <div class="label">Patient ID</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_patient['patient_id']); ?></strong></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Full Name</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_patient['full_name']); ?></strong></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Email</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['email'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Phone</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['phone'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Date of Birth</div>
                        <div class="value"><?php echo $view_patient['date_of_birth'] ? formatDate($view_patient['date_of_birth']) : 'N/A'; ?></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Gender</div>
                        <div class="value">
                            <span class="gender-badge <?php echo strtolower($view_patient['gender'] ?? 'other'); ?>">
                                <?php echo htmlspecialchars($view_patient['gender'] ?? 'N/A'); ?>
                            </span>
                        </div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Blood Group</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['blood_group'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Emergency Contact</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['emergency_contact'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Total Appointments</div>
                        <div class="value"><strong><?php echo $view_patient['total_appointments'] ?? 0; ?></strong></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Registered By</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['created_by_name'] ?? 'System'); ?></div>
                    </div>
                    <div class="patient-detail" style="grid-column: 1 / -1;">
                        <div class="label">Address</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['address'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="patient-detail" style="grid-column: 1 / -1;">
                        <div class="label">Allergies</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['allergies'] ?? 'None'); ?></div>
                    </div>
                    <div class="patient-detail" style="grid-column: 1 / -1;">
                        <div class="label">Medical History</div>
                        <div class="value"><?php echo htmlspecialchars($view_patient['medical_history'] ?? 'None'); ?></div>
                    </div>
                </div>
            </div>

            <div style="margin-top: 20px; text-align: right; border-top: 1px solid var(--line-soft); padding-top: 16px; display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap;">
                <button class="btn btn-secondary" onclick="closeModal()">
                    <i class="fas fa-times"></i> Close
                </button>
                <button class="btn btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> Print
                </button>
                <a href="patients.php?edit=<?php echo $view_patient['id']; ?>" class="btn btn-primary">
                    <i class="fas fa-edit"></i> Edit
                </a>
                <a href="schedule-appointment.php?patient=<?php echo $view_patient['id']; ?>" class="btn btn-success">
                    <i class="fas fa-calendar-plus"></i> Schedule Appointment
                </a>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-user"></i>
                <p>Patient not found.</p>
            </div>
            <?php endif; ?>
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
                <a href="register-patient.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Register Patient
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
                    <i class="fas fa-users"></i>
                    <div>
                        <h2>Patient List</h2>
                        <p class="subtitle">View and manage all registered patients</p>
                    </div>
                </div>
                <div>
                    <a href="patients.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </a>
                </div>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-users"></i> Total</h3>
                    <i class="fas fa-users" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #0c5460;">
                <div class="stat-header">
                    <h3><i class="fas fa-mars"></i> Male</h3>
                    <i class="fas fa-mars" style="color: #0c5460;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['male']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #721c24;">
                <div class="stat-header">
                    <h3><i class="fas fa-venus"></i> Female</h3>
                    <i class="fas fa-venus" style="color: #721c24;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['female']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> This Month</h3>
                    <i class="fas fa-calendar-alt" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['this_month']); ?></div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-filter"></i>
                    <div>
                        <h2>Filter Patients</h2>
                        <p class="subtitle">Search and filter patients by various criteria</p>
                    </div>
                </div>
                <a href="patients.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>

            <form method="GET" action="patients.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by ID, name, email, or phone..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>

                    <div class="filter-group">
                        <label for="gender"><i class="fas fa-venus-mars"></i> Gender</label>
                        <select name="gender" id="gender">
                            <option value="">All Genders</option>
                            <option value="Male" <?php echo $filter_gender === 'Male' ? 'selected' : ''; ?>>Male</option>
                            <option value="Female" <?php echo $filter_gender === 'Female' ? 'selected' : ''; ?>>Female</option>
                            <option value="Other" <?php echo $filter_gender === 'Other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="blood_group"><i class="fas fa-tint"></i> Blood Group</label>
                        <select name="blood_group" id="blood_group">
                            <option value="">All Blood Groups</option>
                            <?php foreach ($blood_groups as $bg): ?>
                            <option value="<?php echo $bg; ?>" <?php echo $filter_blood_group === $bg ? 'selected' : ''; ?>>
                                <?php echo $bg; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Patients Table -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Patient List</h2>
                        <p class="subtitle">Showing <?php echo count($patients); ?> of <?php echo number_format($total_records); ?> records</p>
                    </div>
                </div>
            </div>

            <div class="table-wrapper">
                <?php if (count($patients) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Gender</th>
                            <th>Blood Group</th>
                            <th>Appointments</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($patients as $patient): ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($patient['patient_id']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($patient['full_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($patient['email'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($patient['phone'] ?? '-'); ?></td>
                            <td>
                                <span class="gender-badge <?php echo strtolower($patient['gender'] ?? 'other'); ?>">
                                    <?php echo htmlspecialchars($patient['gender'] ?? 'N/A'); ?>
                                </span>
                            </td>
                            <td><span class="blood-badge"><?php echo htmlspecialchars($patient['blood_group'] ?? '-'); ?></span></td>
                            <td><?php echo $patient['total_appointments'] ?? 0; ?></td>
                            <td>
                                <div class="actions">
                                    <a href="patients.php?view=<?php echo $patient['id']; ?>" 
                                       class="btn btn-primary btn-xs" title="View Details" onclick="openModal(event, <?php echo $patient['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="patients.php?edit=<?php echo $patient['id']; ?>" 
                                       class="btn btn-warning btn-xs" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="schedule-appointment.php?patient=<?php echo $patient['id']; ?>" 
                                       class="btn btn-success btn-xs" title="Schedule Appointment">
                                        <i class="fas fa-calendar-plus"></i>
                                    </a>
                                    <?php if (($patient['total_appointments'] ?? 0) == 0): ?>
                                    <button onclick="confirmDelete(<?php echo $patient['id']; ?>, '<?php echo addslashes($patient['full_name']); ?>')" 
                                            class="btn btn-danger btn-xs" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-users"></i>
                    <p>No patients found matching your criteria.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="patients.php" style="color: var(--accent);">Clear filters</a> or 
                        <a href="register-patient.php" style="color: var(--accent);">register a new patient</a>
                    </p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                <a href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>&gender=<?php echo urlencode($filter_gender); ?>&blood_group=<?php echo urlencode($filter_blood_group); ?>" 
                   class="page-btn">
                    <i class="fas fa-chevron-left"></i> Previous
                </a>
                <?php else: ?>
                <span class="page-btn disabled"><i class="fas fa-chevron-left"></i> Previous</span>
                <?php endif; ?>

                <span class="page-info">
                    Page <?php echo $current_page; ?> of <?php echo $total_pages; ?>
                    (<?php echo number_format($total_records); ?> records)
                </span>

                <?php if ($current_page < $total_pages): ?>
                <a href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>&gender=<?php echo urlencode($filter_gender); ?>&blood_group=<?php echo urlencode($filter_blood_group); ?>" 
                   class="page-btn">
                    Next <i class="fas fa-chevron-right"></i>
                </a>
                <?php else: ?>
                <span class="page-btn disabled">Next <i class="fas fa-chevron-right"></i></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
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
        // MODAL FUNCTIONS
        // ============================================
        function openModal(e, patientId) {
            e.preventDefault();
            const modal = document.getElementById('viewModal');
            modal.classList.add('active');
        }

        function closeModal() {
            const modal = document.getElementById('viewModal');
            modal.classList.remove('active');
        }

        document.getElementById('viewModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });

        // ============================================
        // DELETE CONFIRMATION
        // ============================================
        function confirmDelete(id, name) {
            showDialog(
                'Delete Patient',
                `Are you sure you want to delete patient "<strong>${name}</strong>"?<br><br>This action cannot be undone.`,
                'danger',
                'Delete',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="${id}">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        }

        // ============================================
        // AUTO-SUBMIT FILTERS
        // ============================================
        document.getElementById('gender').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        document.getElementById('blood_group').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        // ============================================
        // SEARCH WITH DEBOUNCE
        // ============================================
        let searchTimeout;
        document.getElementById('searchInput').addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                document.getElementById('filterForm').submit();
            }, 500);
        });

        // ============================================
        // SHOW SUCCESS TOAST
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
        });
        <?php endif; ?>

        <?php if (!empty($errors) && isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Error', '<?php echo addslashes($errors['general']); ?>', 'error');
        });
        <?php endif; ?>

        // ============================================
        // OPEN MODAL IF VIEW PARAMETER IS SET
        // ============================================
        <?php if (isset($_GET['view']) && $view_patient): ?>
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('viewModal').classList.add('active');
        });
        <?php endif; ?>
    </script>
</body>
</html>