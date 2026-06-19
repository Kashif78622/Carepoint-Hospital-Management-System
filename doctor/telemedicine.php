<?php
// doctor/telemedicine.php - Telemedicine with full functionality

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

// Initialize variables
$patients = [];
$sessions = [];
$filtered_sessions = [];
$errors = [];
$success = false;
$success_message = '';
$search_query = '';
$filter_status = '';
$current_page = 1;
$per_page = 10;
$total_pages = 1;
$total_records = 0;
$view_session = null;

// Get database connection
$pdo = getDBConnection();

// Get patients for dropdown
try {
    $stmt = $pdo->prepare("SELECT id, patient_id, full_name FROM patients WHERE created_by = ? ORDER BY full_name ASC");
    $stmt->execute([$doctor_user_id]);
    $patients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
}

// Get filters from GET
if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
}
if (isset($_GET['status'])) {
    $filter_status = trim($_GET['status']);
}
if (isset($_GET['page']) && is_numeric($_GET['page'])) {
    $current_page = intval($_GET['page']);
}

// View specific session
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    $session_id = intval($_GET['view']);
    try {
        $stmt = $pdo->prepare("
            SELECT ts.*, 
                   p.patient_id, p.full_name as patient_name, p.email, p.phone,
                   u.full_name as doctor_name
            FROM telemedicine_sessions ts
            JOIN patients p ON ts.patient_id = p.id
            JOIN users u ON ts.doctor_id = u.id
            WHERE ts.id = ? AND ts.doctor_id = ?
        ");
        $stmt->execute([$session_id, $doctor_user_id]);
        $view_session = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching session: " . $e->getMessage());
    }
}

// Handle status update
if (isset($_GET['update_status']) && is_numeric($_GET['update_status'])) {
    $session_id = intval($_GET['update_status']);
    $new_status = $_GET['status'] ?? '';
    
    if (in_array($new_status, ['Scheduled', 'In Progress', 'Completed', 'Cancelled', 'No Show'])) {
        try {
            $stmt = $pdo->prepare("UPDATE telemedicine_sessions SET status = ? WHERE id = ? AND doctor_id = ?");
            $stmt->execute([$new_status, $session_id, $doctor_user_id]);
            $success = true;
            $success_message = "Session status updated successfully!";
        } catch (PDOException $e) {
            error_log("Error updating session: " . $e->getMessage());
            $errors['general'] = 'Failed to update session status.';
        }
    }
}

// Handle delete session
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = intval($_GET['delete']);
    try {
        $stmt = $pdo->prepare("DELETE FROM telemedicine_sessions WHERE id = ? AND doctor_id = ?");
        $stmt->execute([$delete_id, $doctor_user_id]);
        $success = true;
        $success_message = "Telemedicine session deleted successfully!";
    } catch (PDOException $e) {
        error_log("Error deleting session: " . $e->getMessage());
        $errors['general'] = 'Failed to delete session. Please try again.';
    }
}

// Process form submission for new session
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'schedule') {
        $patient_id = trim($_POST['patient_id'] ?? '');
        $session_date = trim($_POST['session_date'] ?? '');
        $session_time = trim($_POST['session_time'] ?? '');
        $duration = intval($_POST['duration'] ?? 30);
        $notes = trim($_POST['notes'] ?? '');
        $platform = trim($_POST['platform'] ?? 'zoom');
        
        // Validate
        if (empty($patient_id)) {
            $errors['patient_id'] = 'Please select a patient';
        }
        
        if (empty($session_date)) {
            $errors['session_date'] = 'Session date is required';
        } else {
            $date = DateTime::createFromFormat('Y-m-d', $session_date);
            $today = new DateTime();
            $today->setTime(0, 0);
            if ($date < $today) {
                $errors['session_date'] = 'Session date cannot be in the past';
            }
        }
        
        if (empty($session_time)) {
            $errors['session_time'] = 'Session time is required';
        }
        
        if (empty($errors)) {
            try {
                // Check for overlapping sessions
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) as count 
                    FROM telemedicine_sessions 
                    WHERE doctor_id = ? 
                    AND session_date = ? 
                    AND session_time = ? 
                    AND status NOT IN ('Cancelled', 'Completed')
                ");
                $stmt->execute([$doctor_user_id, $session_date, $session_time]);
                $overlap = $stmt->fetch()['count'];
                
                if ($overlap > 0) {
                    $errors['session_time'] = 'This time slot is already booked. Please choose another time.';
                } else {
                    // Generate session ID
                    $stmt = $pdo->query("SELECT session_id FROM telemedicine_sessions ORDER BY session_id DESC LIMIT 1");
                    $last = $stmt->fetch();
                    if ($last) {
                        $num = intval(substr($last['session_id'], 4)) + 1;
                    } else {
                        $num = 1;
                    }
                    $session_id = 'TEL-' . str_pad($num, 4, '0', STR_PAD_LEFT);
                    
                    // Generate meeting link
                    $meeting_id = 'TEL-' . strtoupper(bin2hex(random_bytes(6)));
                    $meeting_link = "https://meet.carepoint.com/" . $meeting_id;
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO telemedicine_sessions (
                            session_id, patient_id, doctor_id, session_date, session_time,
                            duration, platform, meeting_link, status, notes
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Scheduled', ?)
                    ");
                    
                    $stmt->execute([
                        $session_id,
                        $patient_id,
                        $doctor_user_id,
                        $session_date,
                        $session_time,
                        $duration,
                        $platform,
                        $meeting_link,
                        $notes
                    ]);
                    
                    $success = true;
                    $success_message = "Telemedicine session scheduled successfully!";
                }
                
            } catch (PDOException $e) {
                error_log("Error scheduling session: " . $e->getMessage());
                $errors['general'] = 'Failed to schedule session. Please try again.';
            }
        }
    }
}

// Build query for sessions list
$query = "SELECT ts.*, p.full_name as patient_name, p.patient_id 
          FROM telemedicine_sessions ts
          JOIN patients p ON ts.patient_id = p.id
          WHERE ts.doctor_id = ?";
$count_query = "SELECT COUNT(*) as total 
                FROM telemedicine_sessions ts
                JOIN patients p ON ts.patient_id = p.id
                WHERE ts.doctor_id = ?";
$params = [$doctor_user_id];
$count_params = [$doctor_user_id];

// Apply filters
if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (ts.session_id LIKE ? OR p.full_name LIKE ?)";
    $count_query .= " AND (ts.session_id LIKE ? OR p.full_name LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
    $count_params[] = $search_like;
    $count_params[] = $search_like;
}

if (!empty($filter_status)) {
    $query .= " AND ts.status = ?";
    $count_query .= " AND ts.status = ?";
    $params[] = $filter_status;
    $count_params[] = $filter_status;
}

// Get total records
try {
    $stmt = $pdo->prepare($count_query);
    $stmt->execute($count_params);
    $result = $stmt->fetch();
    $total_records = $result['total'] ?? 0;
    $total_pages = ceil($total_records / $per_page);
    
    $query .= " ORDER BY ts.session_date DESC, ts.session_time DESC LIMIT ? OFFSET ?";
    $offset = ($current_page - 1) * $per_page;
    $params[] = $per_page;
    $params[] = $offset;
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $sessions = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching sessions: " . $e->getMessage());
    $sessions = [];
}

// Get statistics
$stats = [
    'total' => 0,
    'scheduled' => 0,
    'in_progress' => 0,
    'completed' => 0,
    'today' => 0
];

try {
    // Total
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM telemedicine_sessions WHERE doctor_id = ?");
    $stmt->execute([$doctor_user_id]);
    $stats['total'] = $stmt->fetch()['total'];
    
    // Scheduled
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM telemedicine_sessions WHERE doctor_id = ? AND status = 'Scheduled'");
    $stmt->execute([$doctor_user_id]);
    $stats['scheduled'] = $stmt->fetch()['total'];
    
    // In Progress
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM telemedicine_sessions WHERE doctor_id = ? AND status = 'In Progress'");
    $stmt->execute([$doctor_user_id]);
    $stats['in_progress'] = $stmt->fetch()['total'];
    
    // Completed
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM telemedicine_sessions WHERE doctor_id = ? AND status = 'Completed'");
    $stmt->execute([$doctor_user_id]);
    $stats['completed'] = $stmt->fetch()['total'];
    
    // Today
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM telemedicine_sessions WHERE doctor_id = ? AND session_date = CURDATE()");
    $stmt->execute([$doctor_user_id]);
    $stats['today'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching statistics: " . $e->getMessage());
}

// Session platforms
$platforms = [
    'zoom' => 'Zoom',
    'google_meet' => 'Google Meet',
    'microsoft_teams' => 'Microsoft Teams',
    'custom' => 'Custom Link'
];

// Status colors
$status_colors = [
    'Scheduled' => '#0e7c7b',
    'In Progress' => '#f0ad4e',
    'Completed' => '#2f9e64',
    'Cancelled' => '#dc3545',
    'No Show' => '#5c6770'
];

// Create telemedicine_sessions table if not exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS telemedicine_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id VARCHAR(20) UNIQUE NOT NULL,
            patient_id INT NOT NULL,
            doctor_id INT NOT NULL,
            session_date DATE NOT NULL,
            session_time TIME NOT NULL,
            duration INT DEFAULT 30,
            platform VARCHAR(50) DEFAULT 'zoom',
            meeting_link VARCHAR(255),
            status ENUM('Scheduled', 'In Progress', 'Completed', 'Cancelled', 'No Show') DEFAULT 'Scheduled',
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
            FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_patient (patient_id),
            INDEX idx_doctor (doctor_id),
            INDEX idx_date (session_date),
            INDEX idx_status (status)
        )
    ");
} catch (PDOException $e) {
    error_log("Error creating telemedicine_sessions table: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Telemedicine - Carepoint HMS</title>
    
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
        .btn-danger { background: var(--error); color: #fff; }
        .btn-danger:hover { background: #c82333; }
        .btn-success { background: var(--good); color: #fff; }
        .btn-success:hover { background: #218838; }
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
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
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

        .status-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            color: white;
        }

        .status-badge.scheduled { background: #0e7c7b; }
        .status-badge.in-progress { background: #f0ad4e; }
        .status-badge.completed { background: #2f9e64; }
        .status-badge.cancelled { background: #dc3545; }
        .status-badge.no-show { background: #5c6770; }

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
            max-width: 600px;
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

        .session-detail {
            margin-bottom: 14px;
        }

        .session-detail .label {
            font-size: 12px;
            color: var(--ink-soft);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .session-detail .value {
            font-size: 15px;
            color: var(--ink);
            margin-top: 2px;
        }

        .session-detail .value strong {
            color: var(--navy-900);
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

        /* Join meeting button special style */
        .join-btn {
            background: #0e7c7b;
            color: white;
            padding: 6px 14px;
            border-radius: var(--radius-sm);
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.2s;
        }

        .join-btn:hover {
            background: #0b5f5e;
            color: white;
        }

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

    <!-- View Session Modal -->
    <div class="modal-overlay" id="viewModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-video"></i> Session Details</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <?php if ($view_session): ?>
            <div style="margin-bottom: 20px; background: var(--surface); padding: 16px; border-radius: var(--radius-sm);">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="session-detail">
                        <div class="label">Session ID</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_session['session_id']); ?></strong></div>
                    </div>
                    <div class="session-detail">
                        <div class="label">Status</div>
                        <div class="value">
                            <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $view_session['status'])); ?>">
                                <?php echo htmlspecialchars($view_session['status']); ?>
                            </span>
                        </div>
                    </div>
                    <div class="session-detail">
                        <div class="label">Patient</div>
                        <div class="value"><strong><?php echo htmlspecialchars($view_session['patient_name']); ?></strong></div>
                    </div>
                    <div class="session-detail">
                        <div class="label">Patient ID</div>
                        <div class="value"><span class="code-badge"><?php echo htmlspecialchars($view_session['patient_id']); ?></span></div>
                    </div>
                    <div class="session-detail">
                        <div class="label">Date</div>
                        <div class="value"><?php echo formatDate($view_session['session_date']); ?></div>
                    </div>
                    <div class="session-detail">
                        <div class="label">Time</div>
                        <div class="value"><?php echo date('h:i A', strtotime($view_session['session_time'])); ?></div>
                    </div>
                    <div class="session-detail">
                        <div class="label">Duration</div>
                        <div class="value"><?php echo $view_session['duration']; ?> minutes</div>
                    </div>
                    <div class="session-detail">
                        <div class="label">Platform</div>
                        <div class="value"><?php echo ucfirst($view_session['platform']); ?></div>
                    </div>
                    <?php if ($view_session['meeting_link']): ?>
                    <div class="session-detail" style="grid-column: 1 / -1;">
                        <div class="label">Meeting Link</div>
                        <div class="value">
                            <a href="<?php echo htmlspecialchars($view_session['meeting_link']); ?>" target="_blank" class="join-btn">
                                <i class="fas fa-external-link-alt"></i> Join Meeting
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($view_session['notes']): ?>
                    <div class="session-detail" style="grid-column: 1 / -1;">
                        <div class="label">Notes</div>
                        <div class="value"><?php echo htmlspecialchars($view_session['notes']); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div style="margin-top: 20px; text-align: right; border-top: 1px solid var(--line-soft); padding-top: 16px; display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap;">
                <?php if ($view_session['meeting_link']): ?>
                <a href="<?php echo htmlspecialchars($view_session['meeting_link']); ?>" target="_blank" class="btn btn-success">
                    <i class="fas fa-video"></i> Join Meeting
                </a>
                <?php endif; ?>
                <?php if ($view_session['status'] === 'Scheduled'): ?>
                <a href="telemedicine.php?update_status=<?php echo $view_session['id']; ?>&status=In%20Progress" class="btn btn-warning">
                    <i class="fas fa-play"></i> Start Session
                </a>
                <?php endif; ?>
                <?php if ($view_session['status'] === 'In Progress'): ?>
                <a href="telemedicine.php?update_status=<?php echo $view_session['id']; ?>&status=Completed" class="btn btn-success">
                    <i class="fas fa-check"></i> Mark Completed
                </a>
                <?php endif; ?>
                <button class="btn btn-secondary" onclick="closeModal()">
                    <i class="fas fa-times"></i> Close
                </button>
                <button class="btn btn-secondary" onclick="window.print()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-video"></i>
                <p>Session not found.</p>
            </div>
            <?php endif; ?>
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

        <!-- Page Title -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-video"></i>
                    <div>
                        <h2>Telemedicine</h2>
                        <p class="subtitle">Schedule and manage virtual consultations</p>
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" onclick="document.getElementById('scheduleForm').scrollIntoView({behavior:'smooth'})">
                    <i class="fas fa-plus"></i> Schedule Session
                </button>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-video"></i> Total</h3>
                    <i class="fas fa-video" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #0e7c7b;">
                <div class="stat-header">
                    <h3><i class="fas fa-clock"></i> Scheduled</h3>
                    <i class="fas fa-clock" style="color: #0e7c7b;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['scheduled']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #f0ad4e;">
                <div class="stat-header">
                    <h3><i class="fas fa-play"></i> In Progress</h3>
                    <i class="fas fa-play" style="color: #f0ad4e;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['in_progress']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #2f9e64;">
                <div class="stat-header">
                    <h3><i class="fas fa-check-circle"></i> Completed</h3>
                    <i class="fas fa-check-circle" style="color: #2f9e64;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['completed']); ?></div>
            </div>

            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-day"></i> Today</h3>
                    <i class="fas fa-calendar-day" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['today']); ?></div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-filter"></i>
                    <div>
                        <h2>Filter Sessions</h2>
                        <p class="subtitle">Search and filter telemedicine sessions</p>
                    </div>
                </div>
                <a href="telemedicine.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>

            <form method="GET" action="telemedicine.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by Session ID or Patient..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>

                    <div class="filter-group">
                        <label for="status"><i class="fas fa-circle"></i> Status</label>
                        <select name="status" id="status">
                            <option value="">All Status</option>
                            <option value="Scheduled" <?php echo $filter_status === 'Scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                            <option value="In Progress" <?php echo $filter_status === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                            <option value="Completed" <?php echo $filter_status === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="Cancelled" <?php echo $filter_status === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            <option value="No Show" <?php echo $filter_status === 'No Show' ? 'selected' : ''; ?>>No Show</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Schedule Session Form -->
        <div class="card" id="scheduleForm">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-calendar-plus"></i>
                    <div>
                        <h2>Schedule Telemedicine Session</h2>
                        <p class="subtitle">Book a virtual consultation with a patient</p>
                    </div>
                </div>
            </div>

            <form method="POST" id="sessionForm">
                <input type="hidden" name="action" value="schedule">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="patient_id">Patient <span class="required">*</span></label>
                        <select id="patient_id" name="patient_id">
                            <option value="">Select Patient</option>
                            <?php foreach ($patients as $patient): ?>
                            <option value="<?php echo $patient['id']; ?>" <?php echo isset($_GET['patient']) && $_GET['patient'] == $patient['id'] ? 'selected' : ''; ?>>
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

                    <div class="form-group">
                        <label for="platform">Platform <span class="required">*</span></label>
                        <select id="platform" name="platform">
                            <?php foreach ($platforms as $key => $value): ?>
                            <option value="<?php echo $key; ?>"><?php echo htmlspecialchars($value); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="session_date">Date <span class="required">*</span></label>
                        <input type="date" id="session_date" name="session_date" 
                               value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>">
                        <div class="field-error" id="session_date_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="session_time">Time <span class="required">*</span></label>
                        <input type="time" id="session_time" name="session_time" value="09:00">
                        <div class="field-error" id="session_time_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="duration">Duration (minutes)</label>
                        <select id="duration" name="duration">
                            <option value="15">15 minutes</option>
                            <option value="30" selected>30 minutes</option>
                            <option value="45">45 minutes</option>
                            <option value="60">60 minutes</option>
                            <option value="90">90 minutes</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="notes">Notes</label>
                        <textarea id="notes" name="notes" rows="3" 
                                  placeholder="Any additional notes about the session"></textarea>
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
                            <i class="fas fa-calendar-check"></i> Schedule Session
                        </button>
                        <button type="reset" class="btn btn-secondary" id="resetBtn">
                            <i class="fas fa-undo"></i> Reset
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Sessions Table -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Session List</h2>
                        <p class="subtitle">Showing <?php echo count($sessions); ?> of <?php echo number_format($total_records); ?> records</p>
                    </div>
                </div>
            </div>

            <div class="table-wrapper">
                <?php if (count($sessions) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Session ID</th>
                            <th>Patient</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Platform</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sessions as $session): ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($session['session_id']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($session['patient_name']); ?></strong></td>
                            <td><?php echo formatDate($session['session_date']); ?></td>
                            <td><?php echo date('h:i A', strtotime($session['session_time'])); ?></td>
                            <td><?php echo ucfirst($session['platform']); ?></td>
                            <td>
                                <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $session['status'])); ?>">
                                    <?php echo htmlspecialchars($session['status']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="telemedicine.php?view=<?php echo $session['id']; ?>" 
                                       class="btn btn-primary btn-xs" title="View Details" onclick="openModal(event, <?php echo $session['id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <?php if ($session['status'] === 'Scheduled'): ?>
                                    <a href="telemedicine.php?update_status=<?php echo $session['id']; ?>&status=In%20Progress" 
                                       class="btn btn-warning btn-xs" title="Start Session">
                                        <i class="fas fa-play"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($session['status'] === 'In Progress'): ?>
                                    <a href="telemedicine.php?update_status=<?php echo $session['id']; ?>&status=Completed" 
                                       class="btn btn-success btn-xs" title="Mark Completed">
                                        <i class="fas fa-check"></i>
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($session['meeting_link']): ?>
                                    <a href="<?php echo htmlspecialchars($session['meeting_link']); ?>" target="_blank" 
                                       class="btn btn-info btn-xs" title="Join Meeting">
                                        <i class="fas fa-video"></i>
                                    </a>
                                    <?php endif; ?>
                                    <button onclick="confirmDelete(<?php echo $session['id']; ?>, '<?php echo addslashes($session['session_id']); ?>')" 
                                            class="btn btn-danger btn-xs" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-video"></i>
                    <p>No telemedicine sessions found.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="#" style="color: var(--accent);" onclick="document.getElementById('scheduleForm').scrollIntoView({behavior:'smooth'})">
                            Schedule your first session
                        </a>
                    </p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                <a href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>" 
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
                <a href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>" 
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
        function openModal(e, sessionId) {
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
        function confirmDelete(id, sessionId) {
            showDialog(
                'Delete Session',
                `Are you sure you want to delete session "<strong>${sessionId}</strong>"?<br><br>This action cannot be undone.`,
                'danger',
                'Delete',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    window.location.href = `telemedicine.php?delete=${id}`;
                }
            });
        }

        // ============================================
        // AUTO-SUBMIT FILTERS
        // ============================================
        document.getElementById('status').addEventListener('change', function() {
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
        // FORM VALIDATION
        // ============================================
        document.getElementById('sessionForm').addEventListener('submit', function(e) {
            let isValid = true;
            
            const patientId = document.getElementById('patient_id').value;
            const sessionDate = document.getElementById('session_date').value;
            const sessionTime = document.getElementById('session_time').value;
            
            if (!patientId) {
                const errorEl = document.getElementById('patient_id_error');
                errorEl.querySelector('span').textContent = 'Please select a patient';
                errorEl.classList.add('visible');
                document.getElementById('patient_id').classList.add('error');
                isValid = false;
            }
            
            if (!sessionDate) {
                const errorEl = document.getElementById('session_date_error');
                errorEl.querySelector('span').textContent = 'Session date is required';
                errorEl.classList.add('visible');
                document.getElementById('session_date').classList.add('error');
                isValid = false;
            }
            
            if (!sessionTime) {
                const errorEl = document.getElementById('session_time_error');
                errorEl.querySelector('span').textContent = 'Session time is required';
                errorEl.classList.add('visible');
                document.getElementById('session_time').classList.add('error');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            }
        });

        // Real-time validation clearing
        document.getElementById('patient_id').addEventListener('change', function() {
            if (this.value) {
                this.classList.remove('error');
                document.getElementById('patient_id_error').classList.remove('visible');
            }
        });

        document.getElementById('session_date').addEventListener('change', function() {
            if (this.value) {
                this.classList.remove('error');
                document.getElementById('session_date_error').classList.remove('visible');
            }
        });

        document.getElementById('session_time').addEventListener('change', function() {
            if (this.value) {
                this.classList.remove('error');
                document.getElementById('session_time_error').classList.remove('visible');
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
                    document.getElementById('sessionForm').reset();
                    document.getElementById('session_date').value = '<?php echo date('Y-m-d'); ?>';
                    document.querySelectorAll('.field-error').forEach(el => el.classList.remove('visible'));
                    document.querySelectorAll('input, select, textarea').forEach(el => el.classList.remove('error'));
                    showToast('Form Reset', 'The form has been cleared.', 'success');
                }
            });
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

        <?php if (!empty($errors) && !isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            <?php foreach ($errors as $field => $message): ?>
            const errorEl = document.getElementById('<?php echo $field; ?>_error');
            const inputEl = document.getElementById('<?php echo $field; ?>');
            if (errorEl) {
                errorEl.querySelector('span').textContent = '<?php echo addslashes($message); ?>';
                errorEl.classList.add('visible');
            }
            if (inputEl) {
                inputEl.classList.add('error');
            }
            <?php endforeach; ?>
            showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
        });
        <?php endif; ?>

        // ============================================
        // OPEN MODAL IF VIEW PARAMETER IS SET
        // ============================================
        <?php if (isset($_GET['view']) && $view_session): ?>
        window.addEventListener('DOMContentLoaded', function() {
            document.getElementById('viewModal').classList.add('active');
        });
        <?php endif; ?>
    </script>
</body>
</html>