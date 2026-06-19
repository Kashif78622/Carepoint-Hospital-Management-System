<?php
// nurse/ward.php - Complete Ward Management with Bed Allocation

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'nurse') {
    header("Location: ../dashboard.php");
    exit;
}

$nurse_name = $_SESSION['full_name'] ?? 'Nurse';
$nurse_id = $_SESSION['user_identifier'] ?? 'RN-0000';
$nurse_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$wards = [];
$beds = [];
$errors = [];
$success = false;
$success_message = '';
$edit_ward = null;
$edit_bed = null;
$view_ward = null;

// Get patients for dropdown
$patients = [];
try {
    $stmt = $pdo->query("SELECT id, patient_id, full_name FROM patients ORDER BY full_name ASC");
    $patients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
}

// Create tables if not exists
try {
    // Wards table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS wards (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ward_id VARCHAR(20) UNIQUE NOT NULL,
            ward_name VARCHAR(100) NOT NULL,
            ward_type VARCHAR(50),
            total_beds INT DEFAULT 0,
            available_beds INT DEFAULT 0,
            nurse_in_charge INT,
            status ENUM('Active', 'Inactive') DEFAULT 'Active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
    
    // Beds table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS beds (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bed_id VARCHAR(20) UNIQUE NOT NULL,
            ward_id INT NOT NULL,
            bed_number VARCHAR(10) NOT NULL,
            patient_id INT,
            status ENUM('Available', 'Occupied', 'Maintenance', 'Reserved') DEFAULT 'Available',
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (ward_id) REFERENCES wards(id) ON DELETE CASCADE,
            INDEX idx_ward (ward_id),
            INDEX idx_status (status),
            INDEX idx_patient (patient_id)
        )
    ");
} catch (PDOException $e) {
    error_log("Error creating tables: " . $e->getMessage());
}

// =============================================
// HANDLE ACTIONS
// =============================================

// GET - View ward details
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $ward_id = intval($_GET['view']);
    try {
        $stmt = $pdo->prepare("
            SELECT w.*, u.full_name as nurse_name 
            FROM wards w
            LEFT JOIN users u ON w.nurse_in_charge = u.id
            WHERE w.id = ?
        ");
        $stmt->execute([$ward_id]);
        $view_ward = $stmt->fetch();
        
        if ($view_ward) {
            // Get beds for this ward
            $stmt = $pdo->prepare("
                SELECT b.*, p.full_name as patient_name, p.patient_id 
                FROM beds b
                LEFT JOIN patients p ON b.patient_id = p.id
                WHERE b.ward_id = ?
                ORDER BY b.bed_number ASC
            ");
            $stmt->execute([$ward_id]);
            $beds = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Error fetching ward details: " . $e->getMessage());
    }
}

// GET - Edit ward
if (isset($_GET['edit_ward']) && is_numeric($_GET['edit_ward'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM wards WHERE id = ?");
        $stmt->execute([$_GET['edit_ward']]);
        $edit_ward = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching ward for edit: " . $e->getMessage());
    }
}

// GET - Edit bed
if (isset($_GET['edit_bed']) && is_numeric($_GET['edit_bed'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM beds WHERE id = ?");
        $stmt->execute([$_GET['edit_bed']]);
        $edit_bed = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching bed for edit: " . $e->getMessage());
    }
}

// POST - Add/Update Ward
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ===== ADD WARD =====
    if ($action === 'add_ward') {
        $ward_name = trim($_POST['ward_name'] ?? '');
        $ward_type = trim($_POST['ward_type'] ?? '');
        $total_beds = intval($_POST['total_beds'] ?? 0);
        
        if (empty($ward_name)) {
            $errors['ward_name'] = 'Ward name is required';
        }
        if ($total_beds < 1) {
            $errors['total_beds'] = 'Total beds must be at least 1';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->query("SELECT ward_id FROM wards ORDER BY ward_id DESC LIMIT 1");
                $last = $stmt->fetch();
                $num = $last ? intval(substr($last['ward_id'], 4)) + 1 : 1;
                $ward_id = 'WRD-' . str_pad($num, 4, '0', STR_PAD_LEFT);
                
                $stmt = $pdo->prepare("
                    INSERT INTO wards (ward_id, ward_name, ward_type, total_beds, available_beds, nurse_in_charge) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$ward_id, $ward_name, $ward_type, $total_beds, $total_beds, $nurse_user_id]);
                
                // Create beds for this ward
                $new_ward_id = $pdo->lastInsertId();
                for ($i = 1; $i <= $total_beds; $i++) {
                    $bed_id = 'BED-' . str_pad($i, 4, '0', STR_PAD_LEFT);
                    $stmt = $pdo->prepare("
                        INSERT INTO beds (bed_id, ward_id, bed_number, status) 
                        VALUES (?, ?, ?, 'Available')
                    ");
                    $stmt->execute([$bed_id, $new_ward_id, $i]);
                }
                
                $success = true;
                $success_message = "Ward created successfully with $total_beds beds!";
            } catch (PDOException $e) {
                error_log("Error adding ward: " . $e->getMessage());
                $errors['general'] = 'Failed to create ward. Please try again.';
            }
        }
    }
    
    // ===== UPDATE WARD =====
    if ($action === 'update_ward') {
        $id = intval($_POST['id'] ?? 0);
        $ward_name = trim($_POST['ward_name'] ?? '');
        $ward_type = trim($_POST['ward_type'] ?? '');
        $status = trim($_POST['status'] ?? 'Active');
        
        if (empty($ward_name)) {
            $errors['ward_name'] = 'Ward name is required';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE wards 
                    SET ward_name = ?, ward_type = ?, status = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$ward_name, $ward_type, $status, $id]);
                $success = true;
                $success_message = "Ward updated successfully!";
                $edit_ward = null;
            } catch (PDOException $e) {
                error_log("Error updating ward: " . $e->getMessage());
                $errors['general'] = 'Failed to update ward. Please try again.';
            }
        }
    }
    
    // ===== ADD/UPDATE BED =====
    if ($action === 'add_bed') {
        $ward_id = intval($_POST['ward_id'] ?? 0);
        $bed_number = trim($_POST['bed_number'] ?? '');
        $status = trim($_POST['status'] ?? 'Available');
        $patient_id = trim($_POST['patient_id'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        
        if (empty($bed_number)) {
            $errors['bed_number'] = 'Bed number is required';
        }
        
        if (empty($errors)) {
            try {
                // Check if bed number exists in this ward
                $stmt = $pdo->prepare("SELECT id FROM beds WHERE ward_id = ? AND bed_number = ?");
                $stmt->execute([$ward_id, $bed_number]);
                if ($stmt->fetch()) {
                    $errors['bed_number'] = 'Bed number already exists in this ward';
                } else {
                    $stmt = $pdo->query("SELECT bed_id FROM beds ORDER BY bed_id DESC LIMIT 1");
                    $last = $stmt->fetch();
                    $num = $last ? intval(substr($last['bed_id'], 4)) + 1 : 1;
                    $bed_id = 'BED-' . str_pad($num, 4, '0', STR_PAD_LEFT);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO beds (bed_id, ward_id, bed_number, status, patient_id, notes) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$bed_id, $ward_id, $bed_number, $status, $patient_id ?: null, $notes ?: null]);
                    
                    // Update available beds count
                    updateAvailableBeds($pdo, $ward_id);
                    
                    $success = true;
                    $success_message = "Bed added successfully!";
                }
            } catch (PDOException $e) {
                error_log("Error adding bed: " . $e->getMessage());
                $errors['general'] = 'Failed to add bed. Please try again.';
            }
        }
    }
    
    // ===== UPDATE BED =====
    if ($action === 'update_bed') {
        $id = intval($_POST['id'] ?? 0);
        $ward_id = intval($_POST['ward_id'] ?? 0);
        $bed_number = trim($_POST['bed_number'] ?? '');
        $status = trim($_POST['status'] ?? 'Available');
        $patient_id = trim($_POST['patient_id'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        
        if (empty($bed_number)) {
            $errors['bed_number'] = 'Bed number is required';
        }
        
        if (empty($errors)) {
            try {
                // Check if bed number exists in this ward (excluding current)
                $stmt = $pdo->prepare("SELECT id FROM beds WHERE ward_id = ? AND bed_number = ? AND id != ?");
                $stmt->execute([$ward_id, $bed_number, $id]);
                if ($stmt->fetch()) {
                    $errors['bed_number'] = 'Bed number already exists in this ward';
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE beds 
                        SET bed_number = ?, status = ?, patient_id = ?, notes = ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$bed_number, $status, $patient_id ?: null, $notes ?: null, $id]);
                    
                    // Update available beds count
                    updateAvailableBeds($pdo, $ward_id);
                    
                    $success = true;
                    $success_message = "Bed updated successfully!";
                    $edit_bed = null;
                }
            } catch (PDOException $e) {
                error_log("Error updating bed: " . $e->getMessage());
                $errors['general'] = 'Failed to update bed. Please try again.';
            }
        }
    }
    
    // ===== ASSIGN PATIENT TO BED =====
    if ($action === 'assign_patient') {
        $bed_id = intval($_POST['bed_id'] ?? 0);
        $patient_id = intval($_POST['patient_id'] ?? 0);
        $ward_id = intval($_POST['ward_id'] ?? 0);
        
        if ($patient_id <= 0) {
            $errors['patient_id'] = 'Please select a patient';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE beds 
                    SET patient_id = ?, status = 'Occupied' 
                    WHERE id = ?
                ");
                $stmt->execute([$patient_id, $bed_id]);
                
                // Update available beds count
                updateAvailableBeds($pdo, $ward_id);
                
                $success = true;
                $success_message = "Patient assigned to bed successfully!";
            } catch (PDOException $e) {
                error_log("Error assigning patient: " . $e->getMessage());
                $errors['general'] = 'Failed to assign patient. Please try again.';
            }
        }
    }
    
    // ===== FREE BED =====
    if ($action === 'free_bed') {
        $bed_id = intval($_POST['bed_id'] ?? 0);
        $ward_id = intval($_POST['ward_id'] ?? 0);
        
        try {
            $stmt = $pdo->prepare("
                UPDATE beds 
                SET patient_id = NULL, status = 'Available' 
                WHERE id = ?
            ");
            $stmt->execute([$bed_id]);
            
            // Update available beds count
            updateAvailableBeds($pdo, $ward_id);
            
            $success = true;
            $success_message = "Bed freed successfully!";
        } catch (PDOException $e) {
            error_log("Error freeing bed: " . $e->getMessage());
            $errors['general'] = 'Failed to free bed. Please try again.';
        }
    }
}

// =============================================
// HELPER FUNCTION
// =============================================
function updateAvailableBeds($pdo, $ward_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as available 
            FROM beds 
            WHERE ward_id = ? AND status = 'Available'
        ");
        $stmt->execute([$ward_id]);
        $available = $stmt->fetch()['available'];
        
        $stmt = $pdo->prepare("UPDATE wards SET available_beds = ? WHERE id = ?");
        $stmt->execute([$available, $ward_id]);
    } catch (PDOException $e) {
        error_log("Error updating available beds: " . $e->getMessage());
    }
}

// Get all wards
try {
    $stmt = $pdo->prepare("
        SELECT w.*, 
               (SELECT COUNT(*) FROM beds WHERE ward_id = w.id AND status = 'Available') as available_count,
               (SELECT COUNT(*) FROM beds WHERE ward_id = w.id AND status = 'Occupied') as occupied_count,
               u.full_name as nurse_name
        FROM wards w
        LEFT JOIN users u ON w.nurse_in_charge = u.id
        ORDER BY w.created_at DESC
    ");
    $stmt->execute();
    $wards = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching wards: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ward Management - Nurse</title>
    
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

        .ward-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 20px;
            margin-top: 16px;
        }

        .ward-card {
            background: var(--surface);
            border-radius: var(--radius-md);
            padding: 20px;
            border-left: 4px solid var(--accent);
            transition: transform 0.2s, box-shadow 0.2s;
            cursor: pointer;
        }

        .ward-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
        }

        .ward-card h4 {
            font-family: var(--font-display);
            font-weight: 700;
            color: var(--navy-900);
            font-size: 17px;
            margin-bottom: 8px;
        }

        .ward-card .ward-info {
            font-size: 13px;
            color: var(--ink-soft);
        }

        .ward-card .ward-info i {
            width: 20px;
            color: var(--accent);
        }

        .bed-stats {
            display: flex;
            gap: 12px;
            margin-top: 12px;
        }

        .bed-stat {
            text-align: center;
            flex: 1;
            padding: 8px;
            background: var(--card);
            border-radius: var(--radius-sm);
        }

        .bed-stat .number {
            font-family: var(--font-display);
            font-size: 20px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .bed-stat .label {
            font-size: 11px;
            color: var(--ink-faint);
        }

        .bed-stat .number.available { color: var(--good); }
        .bed-stat .number.occupied { color: var(--warning); }
        .bed-stat .number.maintenance { color: var(--error); }

        .status-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .status-badge.active { background: #d4edda; color: var(--good); }
        .status-badge.inactive { background: #f8d7da; color: var(--error); }

        .bed-status {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            color: white;
        }

        .bed-status.available { background: var(--good); }
        .bed-status.occupied { background: var(--warning); color: #856404; }
        .bed-status.maintenance { background: var(--error); }
        .bed-status.reserved { background: #17a2b8; }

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

        .table-wrapper { overflow-x: auto; }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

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

        table td {
            padding: 8px 12px;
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
            font-size: 11px;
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

        .actions {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .highlight-edit {
            animation: highlightPulse 2s ease;
        }

        @keyframes highlightPulse {
            0% { border-left-color: var(--accent); border-left-width: 4px; }
            50% { border-left-color: var(--accent); border-left-width: 8px; }
            100% { border-left-color: var(--accent); border-left-width: 4px; }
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
            max-width: 800px;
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
            .ward-grid { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
            .dialog-buttons { flex-direction: column; }
            .modal-box { padding: 20px; margin: 10px; }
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

    <!-- View Ward Modal -->
    <div class="modal-overlay" id="viewModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-hospital"></i> Ward Details</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <?php if ($view_ward): ?>
            <div style="margin-bottom: 20px; background: var(--surface); padding: 16px; border-radius: var(--radius-sm);">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="patient-detail">
                        <div class="label">Ward ID</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_ward['ward_id']); ?></strong></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Ward Name</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_ward['ward_name']); ?></strong></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Ward Type</div>
                        <div class="value"><?php echo htmlspecialchars($view_ward['ward_type'] ?? 'General'); ?></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Status</div>
                        <div class="value">
                            <span class="status-badge <?php echo $view_ward['status'] === 'Active' ? 'active' : 'inactive'; ?>">
                                <?php echo htmlspecialchars($view_ward['status']); ?>
                            </span>
                        </div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Total Beds</div>
                        <div class="value"><strong><?php echo $view_ward['total_beds']; ?></strong></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Available Beds</div>
                        <div class="value"><strong style="color: var(--good);"><?php echo $view_ward['available_beds']; ?></strong></div>
                    </div>
                    <div class="patient-detail">
                        <div class="label">Nurse In-Charge</div>
                        <div class="value"><?php echo htmlspecialchars($view_ward['nurse_name'] ?? $nurse_name); ?></div>
                    </div>
                </div>
            </div>

            <h4 style="margin-bottom: 12px; color: var(--navy-900);">
                <i class="fas fa-bed"></i> Beds in this Ward
                <span style="font-size: 13px; font-weight: 400; color: var(--ink-soft);">
                    (<?php echo count($beds); ?> beds)
                </span>
            </h4>

            <div class="table-wrapper">
                <?php if (count($beds) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Bed ID</th>
                            <th>Bed Number</th>
                            <th>Status</th>
                            <th>Patient</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($beds as $bed): ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($bed['bed_id']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($bed['bed_number']); ?></strong></td>
                            <td>
                                <span class="bed-status <?php echo strtolower($bed['status']); ?>">
                                    <?php echo htmlspecialchars($bed['status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($bed['patient_id']): ?>
                                <span class="code-badge"><?php echo htmlspecialchars($bed['patient_id']); ?></span>
                                <?php echo htmlspecialchars($bed['patient_name'] ?? 'Unknown'); ?>
                                <?php else: ?>
                                <span style="color: var(--ink-faint);">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="actions">
                                    <?php if ($bed['status'] === 'Available'): ?>
                                    <a href="#assignPatient" onclick="openAssignModal(<?php echo $bed['id']; ?>, <?php echo $view_ward['id']; ?>)" 
                                       class="btn btn-success btn-xs" title="Assign Patient">
                                        <i class="fas fa-user-plus"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($bed['status'] === 'Occupied'): ?>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="free_bed">
                                        <input type="hidden" name="bed_id" value="<?php echo $bed['id']; ?>">
                                        <input type="hidden" name="ward_id" value="<?php echo $view_ward['id']; ?>">
                                        <button type="submit" class="btn btn-warning btn-xs" title="Free Bed">
                                            <i class="fas fa-bed"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <a href="ward.php?edit_bed=<?php echo $bed['id']; ?>" class="btn btn-primary btn-xs" title="Edit Bed">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-bed"></i>
                    <p>No beds in this ward.</p>
                </div>
                <?php endif; ?>
            </div>

            <div style="margin-top: 20px; text-align: right; border-top: 1px solid var(--line-soft); padding-top: 16px;">
                <button class="btn btn-secondary" onclick="closeModal()">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-hospital"></i>
                <p>Ward not found.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Assign Patient Modal -->
    <div class="modal-overlay" id="assignModal">
        <div class="modal-box" style="max-width: 500px;">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Assign Patient to Bed</h3>
                <button class="close-modal" onclick="closeAssignModal()">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="assign_patient">
                <input type="hidden" name="bed_id" id="assign_bed_id">
                <input type="hidden" name="ward_id" id="assign_ward_id">
                <div class="form-grid" style="grid-template-columns: 1fr;">
                    <div class="form-group">
                        <label for="assign_patient_id">Select Patient <span class="required">*</span></label>
                        <select id="assign_patient_id" name="patient_id" required>
                            <option value="">Select Patient</option>
                            <?php foreach ($patients as $patient): ?>
                            <option value="<?php echo $patient['id']; ?>">
                                <?php echo htmlspecialchars($patient['patient_id'] . ' - ' . $patient['full_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-check"></i> Assign Patient
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="closeAssignModal()">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="dashboard-container">
        <!-- Header -->
        <div class="header">
            <div class="header-left">
                <i class="fas fa-hospital brand-icon"></i>
                <h1>Carepoint <span>Nurse</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-nurse"></i>
                    <?php echo htmlspecialchars($nurse_name); ?> · <?php echo htmlspecialchars($nurse_id); ?>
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
                    <i class="fas fa-bed"></i>
                    <div>
                        <h2>Ward Management</h2>
                        <p class="subtitle">Manage wards, beds, and patient allocations</p>
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" onclick="document.getElementById('wardForm').scrollIntoView({behavior:'smooth'})">
                    <i class="fas fa-plus"></i> Add Ward
                </button>
            </div>
        </div>

        <!-- Stats -->
        <?php
        $total_wards = count($wards);
        $total_beds = 0;
        $available_beds = 0;
        $occupied_beds = 0;
        foreach ($wards as $w) {
            $total_beds += $w['total_beds'];
            $available_beds += $w['available_count'] ?? 0;
            $occupied_beds += $w['occupied_count'] ?? 0;
        }
        ?>
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-hospital"></i> Total Wards</h3>
                    <i class="fas fa-hospital" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo $total_wards; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: var(--good);">
                <div class="stat-header">
                    <h3><i class="fas fa-bed"></i> Available Beds</h3>
                    <i class="fas fa-bed" style="color: var(--good);"></i>
                </div>
                <div class="number" style="color: var(--good);"><?php echo $available_beds; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-header">
                    <h3><i class="fas fa-user"></i> Occupied Beds</h3>
                    <i class="fas fa-user" style="color: var(--warning);"></i>
                </div>
                <div class="number" style="color: var(--warning);"><?php echo $occupied_beds; ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-bed"></i> Total Beds</h3>
                    <i class="fas fa-bed" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo $total_beds; ?></div>
            </div>
        </div>

        <!-- Add/Edit Ward Form -->
        <div class="card" id="wardForm">
            <div class="card-header">
                <div class="left">
                    <i class="fas <?php echo $edit_ward ? 'fa-edit' : 'fa-plus-circle'; ?>"></i>
                    <div>
                        <h2><?php echo $edit_ward ? 'Edit Ward' : 'Add New Ward'; ?></h2>
                        <p class="subtitle"><?php echo $edit_ward ? 'Update ward details' : 'Create a new ward with beds'; ?></p>
                    </div>
                </div>
                <?php if ($edit_ward): ?>
                <a href="ward.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancel Edit
                </a>
                <?php endif; ?>
            </div>

            <form method="POST">
                <input type="hidden" name="action" value="<?php echo $edit_ward ? 'update_ward' : 'add_ward'; ?>">
                <?php if ($edit_ward): ?>
                <input type="hidden" name="id" value="<?php echo $edit_ward['id']; ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="ward_name">Ward Name <span class="required">*</span></label>
                        <input type="text" id="ward_name" name="ward_name" 
                               placeholder="e.g., Ward A" 
                               value="<?php echo htmlspecialchars($edit_ward['ward_name'] ?? ''); ?>"
                               required>
                        <div class="field-error" id="ward_name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="ward_type">Ward Type</label>
                        <select id="ward_type" name="ward_type">
                            <option value="">Select Type</option>
                            <option value="General" <?php echo ($edit_ward && $edit_ward['ward_type'] === 'General') ? 'selected' : ''; ?>>General</option>
                            <option value="ICU" <?php echo ($edit_ward && $edit_ward['ward_type'] === 'ICU') ? 'selected' : ''; ?>>ICU</option>
                            <option value="Maternity" <?php echo ($edit_ward && $edit_ward['ward_type'] === 'Maternity') ? 'selected' : ''; ?>>Maternity</option>
                            <option value="Pediatric" <?php echo ($edit_ward && $edit_ward['ward_type'] === 'Pediatric') ? 'selected' : ''; ?>>Pediatric</option>
                            <option value="Isolation" <?php echo ($edit_ward && $edit_ward['ward_type'] === 'Isolation') ? 'selected' : ''; ?>>Isolation</option>
                            <option value="Surgical" <?php echo ($edit_ward && $edit_ward['ward_type'] === 'Surgical') ? 'selected' : ''; ?>>Surgical</option>
                        </select>
                    </div>

                    <?php if (!$edit_ward): ?>
                    <div class="form-group">
                        <label for="total_beds">Total Beds <span class="required">*</span></label>
                        <input type="number" id="total_beds" name="total_beds" 
                               placeholder="e.g., 20" min="1" value="10" required>
                        <div class="field-error" id="total_beds_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="Active" <?php echo $edit_ward['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo $edit_ward['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                    <?php endif; ?>

                    <?php if (isset($errors['general'])): ?>
                    <div class="form-group full-width">
                        <div class="field-error visible" style="color: var(--error); background: var(--error-bg); padding: 10px 14px; border-radius: var(--radius-sm); display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span><?php echo htmlspecialchars($errors['general']); ?></span>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas <?php echo $edit_ward ? 'fa-save' : 'fa-plus'; ?>"></i>
                            <?php echo $edit_ward ? 'Update Ward' : 'Create Ward'; ?>
                        </button>
                        <?php if ($edit_ward): ?>
                        <a href="ward.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>

        <!-- Ward List -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Wards List</h2>
                        <p class="subtitle"><?php echo count($wards); ?> wards available</p>
                    </div>
                </div>
            </div>

            <div class="ward-grid">
                <?php if (count($wards) > 0): ?>
                    <?php foreach ($wards as $ward): ?>
                    <div class="ward-card" style="border-left-color: <?php echo ($ward['available_count'] ?? 0) > 0 ? 'var(--good)' : 'var(--error)'; ?>;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                            <h4><?php echo htmlspecialchars($ward['ward_name']); ?></h4>
                            <span class="status-badge <?php echo $ward['status'] === 'Active' ? 'active' : 'inactive'; ?>">
                                <?php echo htmlspecialchars($ward['status']); ?>
                            </span>
                        </div>
                        <div class="ward-info">
                            <div><i class="fas fa-tag"></i> <?php echo htmlspecialchars($ward['ward_id']); ?></div>
                            <div><i class="fas fa-building"></i> <?php echo htmlspecialchars($ward['ward_type'] ?? 'General'); ?></div>
                            <div><i class="fas fa-user-nurse"></i> In-Charge: <?php echo htmlspecialchars($ward['nurse_name'] ?? $nurse_name); ?></div>
                        </div>
                        <div class="bed-stats">
                            <div class="bed-stat">
                                <div class="number available"><?php echo $ward['available_count'] ?? 0; ?></div>
                                <div class="label">Available</div>
                            </div>
                            <div class="bed-stat">
                                <div class="number occupied"><?php echo $ward['occupied_count'] ?? 0; ?></div>
                                <div class="label">Occupied</div>
                            </div>
                            <div class="bed-stat">
                                <div class="number" style="color: var(--navy-900);"><?php echo $ward['total_beds']; ?></div>
                                <div class="label">Total Beds</div>
                            </div>
                        </div>
                        <div style="margin-top: 12px; display: flex; gap: 8px; flex-wrap: wrap;">
                            <a href="ward.php?view=<?php echo $ward['id']; ?>" class="btn btn-primary btn-xs" onclick="openModal(event, <?php echo $ward['id']; ?>)">
                                <i class="fas fa-eye"></i> View Beds
                            </a>
                            <a href="ward.php?edit_ward=<?php echo $ward['id']; ?>" class="btn btn-warning btn-xs">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                            <?php if ($ward['status'] === 'Active'): ?>
                            <a href="ward.php?add_bed=<?php echo $ward['id']; ?>" class="btn btn-success btn-xs" onclick="openAddBed(<?php echo $ward['id']; ?>)">
                                <i class="fas fa-plus"></i> Add Bed
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                <div class="empty-state" style="grid-column: 1 / -1;">
                    <i class="fas fa-bed"></i>
                    <p>No wards created yet. Create your first ward above.</p>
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
        // MODAL FUNCTIONS
        // ============================================
        function openModal(e, wardId) {
            e.preventDefault();
            const modal = document.getElementById('viewModal');
            modal.classList.add('active');
        }

        function closeModal() {
            const modal = document.getElementById('viewModal');
            modal.classList.remove('active');
        }

        function openAssignModal(bedId, wardId) {
            document.getElementById('assign_bed_id').value = bedId;
            document.getElementById('assign_ward_id').value = wardId;
            document.getElementById('assignModal').classList.add('active');
        }

        function closeAssignModal() {
            document.getElementById('assignModal').classList.remove('active');
        }

        function openAddBed(wardId) {
            // Redirect to add bed form
            window.location.href = `ward.php?add_bed=${wardId}`;
        }

        // Close modals on overlay click
        document.getElementById('viewModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        document.getElementById('assignModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeAssignModal();
            }
        });

        // Close modals on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
                closeAssignModal();
            }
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

        document.getElementById('ward_name').addEventListener('blur', function() {
            const value = this.value.trim();
            if (value === '') {
                showFieldError('ward_name', 'Ward name is required');
            } else {
                clearFieldError('ward_name');
            }
        });

        document.getElementById('ward_name').addEventListener('input', function() {
            if (this.value.trim() !== '') {
                clearFieldError('ward_name');
            }
        });

        <?php if (!$edit_ward): ?>
        document.getElementById('total_beds').addEventListener('blur', function() {
            const value = parseInt(this.value);
            if (isNaN(value) || value < 1) {
                showFieldError('total_beds', 'Total beds must be at least 1');
            } else {
                clearFieldError('total_beds');
            }
        });

        document.getElementById('total_beds').addEventListener('input', function() {
            const value = parseInt(this.value);
            if (!isNaN(value) && value >= 1) {
                clearFieldError('total_beds');
            }
        });
        <?php endif; ?>

        // ============================================
        // SHOW SUCCESS TOASTS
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

        <?php if (!empty($errors) && !isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            <?php foreach ($errors as $field => $message): ?>
            showFieldError('<?php echo $field; ?>', '<?php echo addslashes($message); ?>');
            <?php endforeach; ?>
            showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
        });
        <?php endif; ?>

        <?php if ($edit_ward): ?>
        window.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('wardForm');
            if (form) {
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                form.classList.add('highlight-edit');
            }
        });
        <?php endif; ?>

        <?php if (isset($_GET['view']) && $view_ward): ?>
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('viewModal').classList.add('active');
        });
        <?php endif; ?>
    </script>
</body>
</html>