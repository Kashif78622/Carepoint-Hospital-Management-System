<?php
// admin/users.php - Complete User Management with fixed add and edit

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../dashboard.php");
    exit;
}

$admin_name = $_SESSION['full_name'] ?? 'Administrator';
$admin_id = $_SESSION['user_identifier'] ?? 'ADM-0001';
$admin_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

// Initialize variables
$users = [];
$filtered_users = [];
$errors = [];
$success = false;
$success_message = '';
$edit_data = null;
$is_edit_mode = false;
$is_self_edit = false;
$is_editing = false;
$is_editing_other = false;
$search_query = '';

// Get database connection
$pdo = getDBConnection();

// Role definitions (excluding admin and patient)
$roles = [
    'doctor' => 'Doctor / Physician',
    'nurse' => 'Staff Nurse',
    'pharmacist' => 'Pharmacist',
    'lab' => 'Lab Technician',
    'reception' => 'Receptionist',
    'billing' => 'Billing Officer'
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

// Role patterns for validation
$rolePatterns = [
    'admin' => '/^ADM-\d{4}$/',
    'doctor' => '/^DR-\d{4}$/',
    'nurse' => '/^RN-\d{4}$/',
    'pharmacist' => '/^RPH-\d{3}$/',
    'lab' => '/^LAB-\d{3}$/',
    'reception' => '/^FD-\d{4}$/',
    'billing' => '/^BIL-\d{3}$/',
    'patient' => '/^PT-\d{5}$/'
];

// Get departments for dropdown
$departments = [];
try {
    $stmt = $pdo->query("SELECT id, code, name FROM departments WHERE is_active = 1 ORDER BY name ASC");
    $departments = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching departments: " . $e->getMessage());
}

// =============================================
// HANDLE ACTIONS
// =============================================

// GET - Edit
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $edit_data = $stmt->fetch();
        if ($edit_data) {
            $is_edit_mode = true;
            $is_editing = true;
            $edit_data = (object)$edit_data;
            
            // Check if editing own account
            if ($edit_data->id == $admin_user_id) {
                $is_self_edit = true;
            } else {
                $is_editing_other = true;
            }
        }
    } catch (PDOException $e) {
        error_log("Error fetching user: " . $e->getMessage());
    }
}

// Handle AJAX search request
if (isset($_GET['ajax_search'])) {
    $search_term = trim($_GET['search'] ?? '');
    header('Content-Type: application/json');
    
    try {
        if (empty($search_term)) {
            $stmt = $pdo->query("SELECT * FROM users ORDER BY created_at DESC");
            $results = $stmt->fetchAll();
        } else {
            $search_like = '%' . $search_term . '%';
            $stmt = $pdo->prepare("
                SELECT * FROM users 
                WHERE user_id LIKE ? 
                OR full_name LIKE ? 
                OR email LIKE ? 
                OR role LIKE ?
                OR department LIKE ?
                ORDER BY created_at DESC
            ");
            $stmt->execute([$search_like, $search_like, $search_like, $search_like, $search_like]);
            $results = $stmt->fetchAll();
        }
        
        $formatted_results = array_map(function($user) {
            return [
                'id' => $user['id'],
                'user_id' => $user['user_id'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'role' => $user['role'],
                'department' => $user['department'] ?? '-',
                'phone' => $user['phone'] ?? '-',
                'is_active' => (bool)$user['is_active'],
                'last_login' => $user['last_login'] ? date('M d, Y H:i', strtotime($user['last_login'])) : 'Never',
                'created_at' => date('M d, Y', strtotime($user['created_at']))
            ];
        }, $results);
        
        echo json_encode(['success' => true, 'data' => $formatted_results, 'total' => count($formatted_results)]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// POST - Add, Update, Delete, Toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ===== ADD NEW USER =====
    if ($action === 'add') {
        $user_id = strtoupper(trim($_POST['user_id'] ?? ''));
        $email = trim($_POST['email'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $role = trim($_POST['role'] ?? '');
        $department_id = trim($_POST['department_id'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // Auto-generate user ID if not provided
        if (empty($user_id) && !empty($role)) {
            $user_id = getNextId($pdo, $role);
        }
        
        // Validate
        if (empty($user_id)) {
            $errors['user_id'] = 'User ID is required';
        } elseif (!empty($role) && !preg_match($rolePatterns[$role] ?? '/^[A-Z]+-\d+$/', $user_id)) {
            $errors['user_id'] = 'Invalid User ID format for selected role';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE user_id = ?");
                $stmt->execute([$user_id]);
                if ($stmt->fetch()) {
                    $errors['user_id'] = 'This User ID already exists';
                }
            } catch (PDOException $e) {
                error_log("Error checking user ID: " . $e->getMessage());
            }
        }
        
        if (empty($email)) {
            $errors['email'] = 'Email is required';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $errors['email'] = 'This email is already registered';
                }
            } catch (PDOException $e) {
                error_log("Error checking email: " . $e->getMessage());
            }
        }
        
        if (empty($full_name)) {
            $errors['full_name'] = 'Full name is required';
        } elseif (strlen($full_name) < 3) {
            $errors['full_name'] = 'Full name must be at least 3 characters';
        }
        
        if (empty($role)) {
            $errors['role'] = 'Please select a role';
        } elseif (!isset($roles[$role])) {
            $errors['role'] = 'Invalid role selected';
        }
        
        if (empty($password)) {
            $errors['password'] = 'Password is required';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters';
        } elseif (!preg_match('/[A-Z]/', $password)) {
            $errors['password'] = 'Password must contain at least one uppercase letter';
        } elseif (!preg_match('/[a-z]/', $password)) {
            $errors['password'] = 'Password must contain at least one lowercase letter';
        } elseif (!preg_match('/[0-9]/', $password)) {
            $errors['password'] = 'Password must contain at least one number';
        } elseif (!preg_match('/[!@#$%^&*()\-_=+{};:,<.>]/', $password)) {
            $errors['password'] = 'Password must contain at least one special character';
        }
        
        if (empty($confirm_password)) {
            $errors['confirm_password'] = 'Please confirm your password';
        } elseif ($password !== $confirm_password) {
            $errors['confirm_password'] = 'Passwords do not match';
        }
        
        if (empty($errors)) {
            try {
                $department_name = null;
                if (!empty($department_id)) {
                    $stmt = $pdo->prepare("SELECT name FROM departments WHERE id = ? AND is_active = 1");
                    $stmt->execute([$department_id]);
                    $dept = $stmt->fetch();
                    if ($dept) {
                        $department_name = $dept['name'];
                    }
                }
                
                $password_hash = password_hash($password, PASSWORD_BCRYPT);
                
                $stmt = $pdo->prepare("
                    INSERT INTO users (user_id, email, password_hash, role, full_name, department, phone, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                ");
                
                $result = $stmt->execute([$user_id, $email, $password_hash, $role, $full_name, $department_name, $phone]);
                
                if ($result) {
                    $success = true;
                    $success_message = "User '$full_name' created successfully!";
                    $edit_data = null;
                    $is_edit_mode = false;
                    $is_editing = false;
                    $is_editing_other = false;
                } else {
                    $errors['general'] = 'Failed to create user. Please try again.';
                }
            } catch (PDOException $e) {
                error_log("Error adding user: " . $e->getMessage());
                $errors['general'] = 'Failed to create user. Please try again.';
            }
        } else {
            // Keep the entered data for display
            $edit_data = (object)[
                'user_id' => $user_id,
                'email' => $email,
                'full_name' => $full_name,
                'role' => $role,
                'department_id' => $department_id,
                'phone' => $phone
            ];
            $is_edit_mode = false;
            $is_editing = false;
            $is_editing_other = false;
        }
    }
    
    // ===== UPDATE USER =====
    if ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $user_id = strtoupper(trim($_POST['user_id'] ?? ''));
        $email = trim($_POST['email'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $role = trim($_POST['role'] ?? '');
        $department_id = trim($_POST['department_id'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // For any edit, keep the original role from database
        if ($id > 0) {
            $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
            $stmt->execute([$id]);
            $current = $stmt->fetch();
            if ($current) {
                $role = $current['role'];
            }
        }
        
        // Validate
        if (empty($user_id)) {
            $errors['user_id'] = 'User ID is required';
        } elseif (!empty($role) && !preg_match($rolePatterns[$role] ?? '/^[A-Z]+-\d+$/', $user_id)) {
            $errors['user_id'] = 'Invalid User ID format for selected role';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE user_id = ? AND id != ?");
                $stmt->execute([$user_id, $id]);
                if ($stmt->fetch()) {
                    $errors['user_id'] = 'This User ID already exists';
                }
            } catch (PDOException $e) {
                error_log("Error checking user ID: " . $e->getMessage());
            }
        }
        
        if (empty($email)) {
            $errors['email'] = 'Email is required';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmt->execute([$email, $id]);
                if ($stmt->fetch()) {
                    $errors['email'] = 'This email is already registered';
                }
            } catch (PDOException $e) {
                error_log("Error checking email: " . $e->getMessage());
            }
        }
        
        if (empty($full_name)) {
            $errors['full_name'] = 'Full name is required';
        } elseif (strlen($full_name) < 3) {
            $errors['full_name'] = 'Full name must be at least 3 characters';
        }
        
        // Password validation (only if password is provided and it's self-edit)
        $isSelfEdit = ($id == $admin_user_id);
        if (!empty($password)) {
            if (strlen($password) < 8) {
                $errors['password'] = 'Password must be at least 8 characters';
            } elseif (!preg_match('/[A-Z]/', $password)) {
                $errors['password'] = 'Password must contain at least one uppercase letter';
            } elseif (!preg_match('/[a-z]/', $password)) {
                $errors['password'] = 'Password must contain at least one lowercase letter';
            } elseif (!preg_match('/[0-9]/', $password)) {
                $errors['password'] = 'Password must contain at least one number';
            } elseif (!preg_match('/[!@#$%^&*()\-_=+{};:,<.>]/', $password)) {
                $errors['password'] = 'Password must contain at least one special character';
            }
            
            if (empty($confirm_password)) {
                $errors['confirm_password'] = 'Please confirm your password';
            } elseif ($password !== $confirm_password) {
                $errors['confirm_password'] = 'Passwords do not match';
            }
        }
        
        if (empty($errors)) {
            try {
                $department_name = null;
                if (!empty($department_id)) {
                    $stmt = $pdo->prepare("SELECT name FROM departments WHERE id = ? AND is_active = 1");
                    $stmt->execute([$department_id]);
                    $dept = $stmt->fetch();
                    if ($dept) {
                        $department_name = $dept['name'];
                    }
                }
                
                $sql = "UPDATE users SET user_id = ?, email = ?, role = ?, full_name = ?, department = ?, phone = ?";
                $params = [$user_id, $email, $role, $full_name, $department_name, $phone];
                
                // Only update password if provided (only for self-edit)
                if (!empty($password) && $isSelfEdit) {
                    $password_hash = password_hash($password, PASSWORD_BCRYPT);
                    $sql .= ", password_hash = ?";
                    $params[] = $password_hash;
                }
                
                $sql .= " WHERE id = ?";
                $params[] = $id;
                
                $stmt = $pdo->prepare($sql);
                $result = $stmt->execute($params);
                
                if ($result) {
                    $success = true;
                    $success_message = "User '$full_name' updated successfully!";
                    $edit_data = null;
                    $is_edit_mode = false;
                    $is_editing = false;
                    $is_editing_other = false;
                } else {
                    $errors['general'] = 'Failed to update user. Please try again.';
                }
            } catch (PDOException $e) {
                error_log("Error updating user: " . $e->getMessage());
                $errors['general'] = 'Failed to update user. Please try again.';
            }
        } else {
            // Keep the entered data for display
            $edit_data = (object)[
                'id' => $id,
                'user_id' => $user_id,
                'email' => $email,
                'full_name' => $full_name,
                'role' => $role,
                'department_id' => $department_id,
                'phone' => $phone,
                'department' => $department_name ?? null
            ];
            $is_edit_mode = true;
            $is_editing = true;
            if ($id == $admin_user_id) {
                $is_self_edit = true;
            } else {
                $is_editing_other = true;
            }
        }
    }
    
    // ===== DELETE USER =====
    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        
        try {
            if ($id == $admin_user_id) {
                $errors['general'] = 'You cannot delete your own account.';
            } else {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$id]);
                $success = true;
                $success_message = "User deleted successfully!";
            }
        } catch (PDOException $e) {
            error_log("Error deleting user: " . $e->getMessage());
            $errors['general'] = 'Failed to delete user. Please try again.';
        }
    }
    
    // ===== TOGGLE USER STATUS =====
    if ($action === 'toggle') {
        $id = intval($_POST['id'] ?? 0);
        
        try {
            if ($id == $admin_user_id) {
                $errors['general'] = 'You cannot deactivate your own account.';
            } else {
                $stmt = $pdo->prepare("UPDATE users SET is_active = NOT is_active WHERE id = ?");
                $stmt->execute([$id]);
                $success = true;
                $success_message = "User status updated successfully!";
            }
        } catch (PDOException $e) {
            error_log("Error toggling user: " . $e->getMessage());
            $errors['general'] = 'Failed to update user status.';
        }
    }
}

// =============================================
// HELPER FUNCTIONS
// =============================================
function getNextId($pdo, $role) {
    $patterns = [
        'admin' => ['prefix' => 'ADM-', 'length' => 4],
        'doctor' => ['prefix' => 'DR-', 'length' => 4],
        'nurse' => ['prefix' => 'RN-', 'length' => 4],
        'pharmacist' => ['prefix' => 'RPH-', 'length' => 3],
        'lab' => ['prefix' => 'LAB-', 'length' => 3],
        'reception' => ['prefix' => 'FD-', 'length' => 4],
        'billing' => ['prefix' => 'BIL-', 'length' => 3],
        'patient' => ['prefix' => 'PT-', 'length' => 5]
    ];
    
    $prefix = $patterns[$role]['prefix'] ?? 'USR-';
    $length = $patterns[$role]['length'] ?? 4;
    
    try {
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE user_id LIKE ? ORDER BY user_id DESC");
        $stmt->execute([$prefix . '%']);
        $results = $stmt->fetchAll();
        
        $maxNum = 0;
        foreach ($results as $row) {
            $num = intval(substr($row['user_id'], strlen($prefix)));
            if ($num > $maxNum) {
                $maxNum = $num;
            }
        }
        
        $nextNum = $maxNum + 1;
        return $prefix . str_pad($nextNum, $length, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        error_log("Failed to generate ID: " . $e->getMessage());
        return $prefix . str_pad(rand(1, 9999), $length, '0', STR_PAD_LEFT);
    }
}

// =============================================
// FETCH ALL USERS
// =============================================
try {
    $stmt = $pdo->query("SELECT * FROM users ORDER BY created_at DESC");
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching users: " . $e->getMessage());
}

// If search query exists in URL, filter for display
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search_query = trim($_GET['search']);
    $search_lower = strtolower($search_query);
    
    $filtered_users = array_filter($users, function($user) use ($search_lower) {
        return strpos(strtolower($user['user_id']), $search_lower) !== false ||
               strpos(strtolower($user['full_name']), $search_lower) !== false ||
               strpos(strtolower($user['email']), $search_lower) !== false ||
               strpos(strtolower($user['role']), $search_lower) !== false ||
               strpos(strtolower($user['department'] ?? ''), $search_lower) !== false;
    });
} else {
    $filtered_users = $users;
}

// Calculate stats
$total = count($users);
$active = count(array_filter($users, fn($u) => $u['is_active'] == 1));
$inactive = $total - $active;
$search_results = count($filtered_users);

// All roles for display
$allRoles = [
    'admin' => 'Administrator',
    'doctor' => 'Doctor / Physician',
    'nurse' => 'Staff Nurse',
    'pharmacist' => 'Pharmacist',
    'lab' => 'Lab Technician',
    'reception' => 'Receptionist',
    'billing' => 'Billing Officer',
    'patient' => 'Patient'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Carepoint HMS</title>
    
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

        .stats-bar {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }

        .stat-item {
            background: var(--surface);
            padding: 12px 16px;
            border-radius: var(--radius-sm);
            text-align: center;
            border-left: 3px solid var(--accent);
        }

        .stat-item .number {
            font-family: var(--font-display);
            font-size: 22px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .stat-item .label {
            font-size: 11px;
            color: var(--ink-soft);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }

        .search-section {
            display: flex;
            gap: 12px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            align-items: center;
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
            padding: 10px 12px 10px 38px;
            font-size: 14px;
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

        .search-wrapper input::placeholder {
            color: var(--ink-faint);
        }

        .search-loading {
            display: none;
            color: var(--accent);
            font-size: 13px;
            white-space: nowrap;
        }

        .search-loading.active {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .search-results-info {
            font-size: 13px;
            color: var(--ink-soft);
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .search-results-info .highlight {
            font-weight: 600;
            color: var(--accent-dark);
        }

        .table-wrapper { overflow-x: auto; }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        table th {
            text-align: left;
            padding: 12px 14px;
            background: var(--surface);
            color: var(--ink-soft);
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid var(--line);
        }

        table td {
            padding: 12px 14px;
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

        .status-badge.active { background: #d4edda; color: var(--good); }
        .status-badge.inactive { background: #f8d7da; color: var(--error); }

        .role-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            color: white;
        }

        .code-badge {
            font-family: var(--font-mono);
            background: var(--surface);
            padding: 2px 10px;
            border-radius: 4px;
            font-size: 12px;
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

        .highlight-match {
            background: #fff3cd;
            padding: 0 2px;
            border-radius: 2px;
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

        .form-group .input-wrap {
            position: relative;
        }

        .form-group .input-wrap .toggle-pw {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--ink-faint);
            cursor: pointer;
            padding: 4px;
        }

        .form-group .input-wrap .toggle-pw i {
            font-size: 16px;
        }

        .form-group .input-wrap .toggle-pw:hover {
            color: var(--ink-soft);
        }

        .password-strength {
            display: flex;
            gap: 6px;
            margin-top: 6px;
        }

        .password-strength .bar {
            flex: 1;
            height: 4px;
            border-radius: 4px;
            background: var(--line);
            transition: background 0.3s;
        }

        .password-strength .bar.weak { background: var(--error); }
        .password-strength .bar.fair { background: var(--warning); }
        .password-strength .bar.good { background: #5cb85c; }
        .password-strength .bar.strong { background: var(--good); }

        .password-strength-text {
            font-size: 11px;
            color: var(--ink-faint);
            margin-top: 4px;
        }

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 10px;
            padding-top: 16px;
            border-top: 1px solid var(--line-soft);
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

        .toast.error .toast-icon { background: var(--error-bg); color: var(--error); }
        .toast.success .toast-icon { background: #d4edda; color: var(--good); }
        .toast.warning .toast-icon { background: var(--warning-bg); color: #856404; }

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

        .dialog-message strong {
            color: var(--ink);
            font-weight: 700;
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

        .highlight-edit {
            animation: highlightPulse 2s ease;
        }

        @keyframes highlightPulse {
            0% { border-left-color: var(--accent); border-left-width: 4px; }
            50% { border-left-color: var(--accent); border-left-width: 8px; }
            100% { border-left-color: var(--accent); border-left-width: 4px; }
        }

        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .form-grid { grid-template-columns: 1fr; }
            .card { padding: 16px 18px; }
            .stats-bar { grid-template-columns: repeat(2, 1fr); }
            .dialog-buttons { flex-direction: column; }
            .search-section { flex-direction: column; align-items: stretch; }
            .search-wrapper { min-width: 100%; }
            .search-loading { white-space: normal; }
        }

        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
            .actions { flex-direction: column; }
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
        <div class="header">
            <div class="header-left">
                <i class="fas fa-hospital brand-icon"></i>
                <h1>Carepoint <span>Admin</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-circle"></i>
                    <?php echo htmlspecialchars($admin_name); ?> · <?php echo htmlspecialchars($admin_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-users"></i>
                    <div>
                        <h2>User Management</h2>
                        <p class="subtitle">Manage system users and their permissions</p>
                    </div>
                </div>
                <button class="btn btn-success" onclick="scrollToForm()">
                    <i class="fas fa-user-plus"></i> Add User
                </button>
            </div>

            <div class="stats-bar">
                <div class="stat-item" style="border-left-color: var(--accent);">
                    <div class="number"><?php echo $total; ?></div>
                    <div class="label">Total Users</div>
                </div>
                <div class="stat-item" style="border-left-color: var(--good);">
                    <div class="number" style="color: var(--good);"><?php echo $active; ?></div>
                    <div class="label">Active</div>
                </div>
                <div class="stat-item" style="border-left-color: var(--error);">
                    <div class="number" style="color: var(--error);"><?php echo $inactive; ?></div>
                    <div class="label">Inactive</div>
                </div>
            </div>

            <div class="search-section">
                <div class="search-wrapper">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" 
                           placeholder="Search by ID, name, email, role, or department..." 
                           value="<?php echo htmlspecialchars($search_query); ?>"
                           autocomplete="off">
                </div>
                <div class="search-loading" id="searchLoading">
                    <i class="fas fa-spinner fa-spin"></i> Searching...
                </div>
                <div class="search-results-info" id="searchResultsInfo">
                    <?php if (!empty($search_query)): ?>
                        <i class="fas fa-filter"></i>
                        Showing <span class="highlight" id="resultCount"><?php echo $search_results; ?></span> 
                        result(s) for "<span class="highlight"><?php echo htmlspecialchars($search_query); ?></span>"
                        <a href="users.php" class="btn btn-secondary btn-xs" style="color: white;">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    <?php else: ?>
                        <i class="fas fa-database"></i>
                        Showing all <span class="highlight"><?php echo $total; ?></span> users
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-wrapper" id="tableWrapper">
                <?php if (count($filtered_users) > 0): ?>
                <table id="userTable">
                    <thead>
                        <tr>
                            <th>User ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Department</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        <?php foreach ($filtered_users as $user): ?>
                        <tr id="user-<?php echo $user['id']; ?>">
                            <td><span class="code-badge"><?php echo htmlspecialchars($user['user_id']); ?></span></td>
                            <td><strong><?php echo htmlspecialchars($user['full_name']); ?></strong></td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td>
                                <span class="role-badge" style="background: <?php echo $roleColors[$user['role']] ?? '#5c6770'; ?>;">
                                    <i class="fas <?php echo $roleIcons[$user['role']] ?? 'fa-user'; ?>"></i>
                                    <?php echo $allRoles[$user['role']] ?? ucfirst($user['role']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($user['department'] ?? '-'); ?></td>
                            <td>
                                <span class="status-badge <?php echo $user['is_active'] ? 'active' : 'inactive'; ?>">
                                    <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td>
                                <?php 
                                    $last_login = $user['last_login'] ? date('M d, Y H:i', strtotime($user['last_login'])) : 'Never';
                                    echo htmlspecialchars($last_login);
                                ?>
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="users.php?edit=<?php echo $user['id']; ?><?php echo !empty($search_query) ? '&search=' . urlencode($search_query) : ''; ?>" 
                                       class="btn btn-primary btn-xs" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($user['id'] != $admin_user_id): ?>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?php echo $user['id']; ?>">
                                        <button type="submit" class="btn <?php echo $user['is_active'] ? 'btn-warning' : 'btn-success'; ?> btn-xs" 
                                                title="<?php echo $user['is_active'] ? 'Deactivate' : 'Activate'; ?>">
                                            <i class="fas <?php echo $user['is_active'] ? 'fa-pause' : 'fa-play'; ?>"></i>
                                        </button>
                                    </form>
                                    <button onclick="showDeleteDialog(<?php echo $user['id']; ?>, '<?php echo addslashes($user['full_name']); ?>')" 
                                            class="btn btn-danger btn-xs" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <?php else: ?>
                                    <span class="btn btn-secondary btn-xs" style="cursor: not-allowed; opacity: 0.6;" title="Cannot modify your own account">
                                        <i class="fas fa-lock"></i>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state" id="emptyState">
                    <i class="fas fa-search"></i>
                    <p>No users found matching "<strong><?php echo htmlspecialchars($search_query); ?></strong>"</p>
                    <p style="margin-top: 8px; font-size: 13px;">
                        <a href="users.php" style="color: var(--accent);">Clear search</a> or 
                        <a href="#" onclick="scrollToForm(); return false;" style="color: var(--accent);">add a new user</a>
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card <?php echo $edit_data ? 'highlight-edit' : ''; ?>" id="userForm">
            <div class="card-header">
                <div class="left">
                    <i class="fas <?php echo $edit_data ? 'fa-edit' : 'fa-user-plus'; ?>"></i>
                    <div>
                        <h2><?php echo $edit_data ? 'Edit User' : 'Add New User'; ?></h2>
                        <p class="subtitle">
                            <?php echo $edit_data ? 'Update user information' : 'Create a new user account in the system'; ?>
                            <?php if ($is_editing): ?>
                            <span style="color: var(--warning); display: block; font-size: 12px; margin-top: 4px;">
                                <i class="fas fa-lock"></i> Role is locked for editing users
                            </span>
                            <?php endif; ?>
                            <?php if ($is_self_edit): ?>
                            <span style="color: var(--good); display: block; font-size: 12px; margin-top: 4px;">
                                <i class="fas fa-key"></i> You can change your password here
                            </span>
                            <?php endif; ?>
                            <?php if ($is_editing_other): ?>
                            <span style="color: var(--error); display: block; font-size: 12px; margin-top: 4px;">
                                <i class="fas fa-lock"></i> Password change disabled for other users
                            </span>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <?php if ($edit_data): ?>
                <a href="users.php<?php echo !empty($search_query) ? '?search=' . urlencode($search_query) : ''; ?>" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Cancel Edit
                </a>
                <?php endif; ?>
            </div>

            <form method="POST" id="userFormSubmit" novalidate>
                <input type="hidden" name="action" value="<?php echo $edit_data ? 'update' : 'add'; ?>">
                <?php if ($edit_data && isset($edit_data->id)): ?>
                <input type="hidden" name="id" value="<?php echo $edit_data->id; ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="user_id">
                            User ID <span class="required">*</span>
                            <span class="hint">(auto-generated based on role)</span>
                        </label>
                        <input type="text" id="user_id" name="user_id" 
                               placeholder="Select a role to auto-generate ID" 
                               value="<?php echo htmlspecialchars($edit_data->user_id ?? ''); ?>" 
                               readonly>
                        <div class="field-error" id="user_id_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">
                            <?php if ($is_editing): ?>
                            <i class="fas fa-lock" style="color: var(--warning);"></i> 
                            User ID is locked and cannot be changed.
                            <?php else: ?>
                            Select a role to auto-generate the User ID
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email">Email Address <span class="required">*</span></label>
                        <input type="email" id="email" name="email" 
                               placeholder="user@example.com" 
                               value="<?php echo htmlspecialchars($edit_data->email ?? ''); ?>">
                        <div class="field-error" id="email_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="full_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="full_name" name="full_name" 
                               placeholder="e.g., Dr. John Smith" 
                               value="<?php echo htmlspecialchars($edit_data->full_name ?? ''); ?>">
                        <div class="field-error" id="full_name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="role">
                            Role <span class="required">*</span>
                            <?php if ($is_editing): ?>
                            <span class="hint">(Role cannot be changed after creation)</span>
                            <?php endif; ?>
                        </label>
                        <select id="role" name="role" <?php echo $is_editing ? 'disabled' : ''; ?>>
                            <option value="">Select Role</option>
                            <?php foreach ($roles as $key => $label): ?>
                            <option value="<?php echo $key; ?>" <?php echo ($edit_data->role ?? '') === $key ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($label); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($is_editing): ?>
                        <input type="hidden" name="role" value="<?php echo $edit_data->role ?? ''; ?>">
                        <?php endif; ?>
                        <div class="field-error" id="role_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">
                            <?php if ($is_editing): ?>
                            <i class="fas fa-lock" style="color: var(--warning);"></i> 
                            Role is locked. To change a user's role, please delete and recreate the user.
                            <?php else: ?>
                            Select a role for the user. This cannot be changed later.
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Department -->
                    <div class="form-group">
                        <label for="department_id">Department</label>
                        <select id="department_id" name="department_id">
                            <option value="">Select Department</option>
                            <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo $dept['id']; ?>" 
                                <?php 
                                    $selected = false;
                                    // Check if this department matches the user's current department
                                    if ($edit_data && isset($edit_data->department)) {
                                        if ($edit_data->department == $dept['name']) {
                                            $selected = true;
                                        }
                                    }
                                    // Also check if department_id was set in edit_data
                                    if ($edit_data && isset($edit_data->department_id) && $edit_data->department_id == $dept['id']) {
                                        $selected = true;
                                    }
                                    echo $selected ? 'selected' : '';
                                ?>>
                                <?php echo htmlspecialchars($dept['code'] . ' - ' . $dept['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="field-error" id="department_id_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <?php if (count($departments) === 0): ?>
                        <div class="field-hint" style="color: var(--warning);">
                            <i class="fas fa-exclamation-triangle"></i> 
                            No active departments found. <a href="departments.php" style="color: var(--accent);">Add departments</a> first.
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" 
                               placeholder="e.g., +92 300 1234567" 
                               value="<?php echo htmlspecialchars($edit_data->phone ?? ''); ?>">
                        <div class="field-error" id="phone_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Password -->
                    <div class="form-group">
                        <label for="password">
                            Password 
                            <?php if ($is_self_edit): ?>
                            <span class="hint">(leave empty to keep current)</span>
                            <?php elseif ($is_editing_other): ?>
                            <span class="hint">(Cannot change other user's password)</span>
                            <?php else: ?>
                            <span class="required">*</span>
                            <?php endif; ?>
                        </label>
                        <div class="input-wrap">
                            <input type="password" id="password" name="password" 
                                   placeholder="<?php 
                                       echo $is_self_edit ? 'Enter new password (optional)' : 
                                           ($is_editing_other ? 'Password change disabled for other users' : 'Enter password'); 
                                   ?>" 
                                   <?php echo $is_editing_other ? 'disabled' : ''; ?>>
                            <?php if (!$is_editing_other): ?>
                            <button type="button" class="toggle-pw" id="togglePassword">
                                <i class="fas fa-eye" id="passwordIcon"></i>
                            </button>
                            <?php endif; ?>
                        </div>
                        <?php if (!$is_editing_other): ?>
                        <div class="password-strength" id="passwordStrength">
                            <span class="bar" data-strength="0"></span>
                            <span class="bar" data-strength="1"></span>
                            <span class="bar" data-strength="2"></span>
                            <span class="bar" data-strength="3"></span>
                        </div>
                        <div class="password-strength-text" id="passwordStrengthText">Password strength: Weak</div>
                        <?php endif; ?>
                        <div class="field-error" id="password_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">
                            <?php if ($is_self_edit): ?>
                            Min 8 chars: uppercase, lowercase, number & special character
                            <?php elseif ($is_editing_other): ?>
                            <i class="fas fa-lock" style="color: var(--warning);"></i> 
                            Password changes are only allowed for your own account.
                            <?php else: ?>
                            Min 8 chars: uppercase, lowercase, number & special character
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Confirm Password -->
                    <div class="form-group">
                        <label for="confirm_password">
                            Confirm Password 
                            <?php if ($is_self_edit): ?>
                            <span class="hint">(if changing password)</span>
                            <?php elseif ($is_editing_other): ?>
                            <span class="hint">(Disabled for other users)</span>
                            <?php else: ?>
                            <span class="required">*</span>
                            <?php endif; ?>
                        </label>
                        <div class="input-wrap">
                            <input type="password" id="confirm_password" name="confirm_password" 
                                   placeholder="<?php 
                                       echo $is_self_edit ? 'Confirm new password' : 
                                           ($is_editing_other ? 'Password change disabled' : 'Confirm password'); 
                                   ?>" 
                                   <?php echo $is_editing_other ? 'disabled' : ''; ?>>
                            <?php if (!$is_editing_other): ?>
                            <button type="button" class="toggle-pw" id="toggleConfirmPassword">
                                <i class="fas fa-eye" id="confirmPasswordIcon"></i>
                            </button>
                            <?php endif; ?>
                        </div>
                        <div class="field-error" id="confirm_password_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">
                            <?php if ($is_self_edit): ?>
                            Re-enter the new password to confirm
                            <?php elseif ($is_editing_other): ?>
                            <i class="fas fa-lock" style="color: var(--warning);"></i> 
                            Password changes are restricted to your own account only.
                            <?php else: ?>
                            Re-enter the password to confirm
                            <?php endif; ?>
                        </div>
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
                            <i class="fas <?php echo $edit_data ? 'fa-save' : 'fa-user-plus'; ?>"></i>
                            <?php echo $edit_data ? 'Update User' : 'Add User'; ?>
                        </button>
                        <?php if ($edit_data): ?>
                        <a href="users.php<?php echo !empty($search_query) ? '?search=' . urlencode($search_query) : ''; ?>" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                        <?php endif; ?>
                        <button type="button" class="btn btn-secondary" id="resetBtn">
                            <i class="fas fa-undo"></i> Reset
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ============================================
        // EDIT MODE FLAGS
        // ============================================
        const isEditing = <?php echo $is_editing ? 'true' : 'false'; ?>;
        const isSelfEdit = <?php echo $is_self_edit ? 'true' : 'false'; ?>;
        const isEditingOther = <?php echo $is_editing_other ? 'true' : 'false'; ?>;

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
        // DELETE CONFIRMATION
        // ============================================
        function showDeleteDialog(id, name) {
            const overlay = document.getElementById('dialogOverlay');
            if (overlay.classList.contains('active')) {
                overlay.classList.remove('active');
            }
            
            showDialog(
                'Delete User',
                'Are you sure you want to delete <strong>"' + name + '"</strong>?<br><br>This action cannot be undone. All user data will be permanently removed.',
                'danger',
                'Delete',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.style.display = 'none';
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
        // AUTO-GENERATE USER ID
        // ============================================
        // ============================================
// AUTO-GENERATE USER ID - Fixed for all roles
// ============================================
function generateUserId(role) {
    if (!role) return '';
    
    const patterns = {
        'admin': { prefix: 'ADM-', length: 4 },
        'doctor': { prefix: 'DR-', length: 4 },
        'nurse': { prefix: 'RN-', length: 4 },
        'pharmacist': { prefix: 'RPH-', length: 3 },
        'lab': { prefix: 'LAB-', length: 3 },
        'reception': { prefix: 'FD-', length: 4 },
        'billing': { prefix: 'BIL-', length: 3 },
        'patient': { prefix: 'PT-', length: 5 }
    };
    
    const pattern = patterns[role];
    if (!pattern) return '';
    
    const prefix = pattern.prefix;
    const length = pattern.length;
    
    // Get all existing IDs from the table
    const existingIds = [];
    document.querySelectorAll('#userTable tbody tr').forEach(row => {
        const idCell = row.querySelector('td:first-child .code-badge');
        if (idCell) {
            existingIds.push(idCell.textContent);
        }
    });
    
    let maxNum = 0;
    existingIds.forEach(id => {
        if (id.startsWith(prefix)) {
            const num = parseInt(id.substring(prefix.length));
            if (!isNaN(num) && num > maxNum) {
                maxNum = num;
            }
        }
    });
    
    const nextNum = maxNum + 1;
    const generatedId = prefix + String(nextNum).padStart(length, '0');
    
    // Double-check if this ID exists in the table
    if (existingIds.includes(generatedId)) {
        let checkNum = nextNum + 1;
        while (existingIds.includes(prefix + String(checkNum).padStart(length, '0'))) {
            checkNum++;
        }
        return prefix + String(checkNum).padStart(length, '0');
    }
    
    return generatedId;
}

        // ============================================
        // ROLE CHANGE HANDLER
        // ============================================
        // Role change handler
if (!isEditing) {
    document.getElementById('role').addEventListener('change', function() {
        const role = this.value;
        const userIdInput = document.getElementById('user_id');
        
        userIdInput.classList.remove('error');
        document.getElementById('user_id_error').classList.remove('visible');
        
        if (role) {
            const generatedId = generateUserId(role);
            userIdInput.value = generatedId;
        }
        
        const patterns = {
            'admin': { prefix: 'ADM-', length: 4 },
            'doctor': { prefix: 'DR-', length: 4 },
            'nurse': { prefix: 'RN-', length: 4 },
            'pharmacist': { prefix: 'RPH-', length: 3 },
            'lab': { prefix: 'LAB-', length: 3 },
            'reception': { prefix: 'FD-', length: 4 },
            'billing': { prefix: 'BIL-', length: 3 },
            'patient': { prefix: 'PT-', length: 5 }
        };
        
        const hint = document.querySelector('#user_id + .field-hint');
        if (role && patterns[role]) {
            const p = patterns[role];
            hint.textContent = `Format: ${p.prefix} followed by ${p.length} digits (auto-generated)`;
        } else {
            hint.textContent = 'Select a role to auto-generate ID';
        }
    });
} else {
            // In edit mode, disable role change and show lock message
            const roleSelect = document.getElementById('role');
            if (roleSelect) {
                roleSelect.disabled = true;
                const hint = document.querySelector('#user_id + .field-hint');
                if (hint) {
                    hint.textContent = '🔒 Role is locked for editing users';
                }
            }
        }

        // ============================================
        // PASSWORD VALIDATION - Only for self-edit or new user
        // ============================================
        if (!isEditingOther) {
            // Password toggle
            document.getElementById('togglePassword').addEventListener('click', function() {
                const input = document.getElementById('password');
                const icon = document.getElementById('passwordIcon');
                const type = input.type === 'password' ? 'text' : 'password';
                input.type = type;
                icon.className = type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
            });

            document.getElementById('toggleConfirmPassword').addEventListener('click', function() {
                const input = document.getElementById('confirm_password');
                const icon = document.getElementById('confirmPasswordIcon');
                const type = input.type === 'password' ? 'text' : 'password';
                input.type = type;
                icon.className = type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
            });

            // Password strength
            document.getElementById('password').addEventListener('input', function() {
                const password = this.value;
                let score = 0;
                if (password.length >= 8) score++;
                if (/[A-Z]/.test(password)) score++;
                if (/[a-z]/.test(password)) score++;
                if (/[0-9]/.test(password)) score++;
                if (/[!@#$%^&*()\-_=+{};:,<.>]/.test(password)) score++;
                const strengthTexts = ['Very Weak', 'Weak', 'Fair', 'Good', 'Strong'];
                const strengthClasses = ['', 'weak', 'fair', 'good', 'strong'];
                const displayScore = Math.min(score, 4);
                const bars = document.querySelectorAll('#passwordStrength .bar');
                bars.forEach((bar, index) => {
                    bar.className = 'bar';
                    if (index < displayScore) {
                        bar.classList.add(strengthClasses[displayScore] || 'fair');
                    }
                });
                document.getElementById('passwordStrengthText').textContent = `Password strength: ${strengthTexts[displayScore]}`;
            });

            // Confirm password match
            document.getElementById('confirm_password').addEventListener('input', function() {
                const password = document.getElementById('password').value;
                const errorEl = document.getElementById('confirm_password_error');
                if (this.value && this.value !== password) {
                    this.classList.add('error');
                    errorEl.querySelector('span').textContent = 'Passwords do not match';
                    errorEl.classList.add('visible');
                } else {
                    this.classList.remove('error');
                    errorEl.classList.remove('visible');
                }
            });
        }

        // ============================================
        // INITIALIZE ON PAGE LOAD
        // ============================================
        document.addEventListener('DOMContentLoaded', function() {
            const role = document.getElementById('role').value;
            const userIdInput = document.getElementById('user_id');
            const isEdit = <?php echo $edit_data ? 'true' : 'false'; ?>;
            
            if (isEditing) {
                const hint = document.querySelector('#user_id + .field-hint');
                if (hint) {
                    hint.textContent = '🔒 User ID is locked for editing users';
                }
                return;
            }
            
            if (role && (!isEdit || userIdInput.value === '')) {
                const generatedId = generateUserId(role);
                userIdInput.value = generatedId;
            }
        });

        // ============================================
        // SEARCH FUNCTIONALITY
        // ============================================
        let searchTimeout;
        const searchInput = document.getElementById('searchInput');
        const searchLoading = document.getElementById('searchLoading');
        const tableBody = document.getElementById('tableBody');
        const emptyState = document.getElementById('emptyState');
        const searchResultsInfo = document.getElementById('searchResultsInfo');

        function performSearch() {
            const query = searchInput.value.trim();
            searchLoading.classList.add('active');
            
            const url = new URL(window.location.href);
            url.searchParams.set('ajax_search', '1');
            url.searchParams.set('search', query);
            
            fetch(url.toString())
                .then(response => response.json())
                .then(data => {
                    searchLoading.classList.remove('active');
                    if (data.success) {
                        updateTable(data.data, query);
                        updateSearchInfo(data.total, query);
                    }
                })
                .catch(() => {
                    searchLoading.classList.remove('active');
                });
        }

        function updateTable(users, query) {
            if (users.length === 0) {
                if (emptyState) {
                    tableBody.innerHTML = '';
                    emptyState.style.display = 'block';
                }
                return;
            }
            
            if (emptyState) {
                emptyState.style.display = 'none';
            }
            
            const roleColors = <?php echo json_encode($roleColors); ?>;
            const roleIcons = <?php echo json_encode($roleIcons); ?>;
            const allRoles = <?php echo json_encode($allRoles); ?>;
            const currentUserId = <?php echo $admin_user_id; ?>;
            
            let html = '';
            users.forEach(user => {
                let name = user.full_name;
                let email = user.email;
                
                if (query) {
                    const searchLower = query.toLowerCase();
                    const nameLower = name.toLowerCase();
                    const emailLower = email.toLowerCase();
                    
                    if (nameLower.includes(searchLower)) {
                        const parts = name.split(new RegExp('(' + query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi'));
                        name = parts.map((part, i) => {
                            if (i % 2 === 1) {
                                return `<span class="highlight-match">${part}</span>`;
                            }
                            return part;
                        }).join('');
                    }
                    
                    if (emailLower.includes(searchLower)) {
                        const parts = email.split(new RegExp('(' + query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi'));
                        email = parts.map((part, i) => {
                            if (i % 2 === 1) {
                                return `<span class="highlight-match">${part}</span>`;
                            }
                            return part;
                        }).join('');
                    }
                }
                
                const statusClass = user.is_active ? 'active' : 'inactive';
                const statusText = user.is_active ? 'Active' : 'Inactive';
                const roleColor = roleColors[user.role] || '#5c6770';
                const roleIcon = roleIcons[user.role] || 'fa-user';
                const roleLabel = allRoles[user.role] || user.role;
                const editUrl = `users.php?edit=${user.id}${query ? '&search=' + encodeURIComponent(query) : ''}`;
                const isSelf = user.id == currentUserId;
                
                html += `
                    <tr id="user-${user.id}">
                        <td><span class="code-badge">${user.user_id}</span></td>
                        <td><strong>${name}</strong></td>
                        <td>${email}</td>
                        <td>
                            <span class="role-badge" style="background: ${roleColor};">
                                <i class="fas ${roleIcon}"></i>
                                ${roleLabel}
                            </span>
                        </td>
                        <td>${user.department || '-'}</td>
                        <td>
                            <span class="status-badge ${statusClass}">
                                ${statusText}
                            </span>
                        </td>
                        <td>${user.last_login}</td>
                        <td>
                            <div class="actions">
                                <a href="${editUrl}" class="btn btn-primary btn-xs" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                ${!isSelf ? `
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="${user.id}">
                                    <button type="submit" class="btn ${user.is_active ? 'btn-warning' : 'btn-success'} btn-xs" 
                                            title="${user.is_active ? 'Deactivate' : 'Activate'}">
                                        <i class="fas ${user.is_active ? 'fa-pause' : 'fa-play'}"></i>
                                    </button>
                                </form>
                                <button onclick="showDeleteDialog(${user.id}, '${user.full_name.replace(/'/g, "\\'")}')" 
                                        class="btn btn-danger btn-xs" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                                ` : `
                                <span class="btn btn-secondary btn-xs" style="cursor: not-allowed; opacity: 0.6;" title="Cannot modify your own account">
                                    <i class="fas fa-lock"></i>
                                </span>
                                `}
                            </div>
                        </td>
                    </tr>
                `;
            });
            
            tableBody.innerHTML = html;
            
            const url = new URL(window.location.href);
            if (query) {
                url.searchParams.set('search', query);
            } else {
                url.searchParams.delete('search');
            }
            url.searchParams.delete('ajax_search');
            window.history.replaceState({}, '', url.toString());
        }

        function updateSearchInfo(total, query) {
            if (query) {
                searchResultsInfo.innerHTML = `
                    <i class="fas fa-filter"></i>
                    Showing <span class="highlight">${total}</span> 
                    result(s) for "<span class="highlight">${query}</span>"
                    <a href="users.php" class="btn btn-secondary btn-xs" style="color: white;">
                        <i class="fas fa-times"></i> Clear
                    </a>
                `;
            } else {
                const totalUsers = <?php echo $total; ?>;
                searchResultsInfo.innerHTML = `
                    <i class="fas fa-database"></i>
                    Showing all <span class="highlight">${totalUsers}</span> users
                `;
            }
        }

        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchLoading.classList.add('active');
            searchTimeout = setTimeout(() => performSearch(), 400);
        });

        // ============================================
        // SCROLL TO FORM
        // ============================================
        function scrollToForm() {
            const form = document.getElementById('userForm');
            if (form) {
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
                form.classList.remove('highlight-edit');
                setTimeout(() => {
                    form.classList.add('highlight-edit');
                }, 100);
                const firstInput = form.querySelector('input:not([type="hidden"])');
                if (firstInput) {
                    setTimeout(() => firstInput.focus(), 500);
                }
            }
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
        // RESET FORM
        // ============================================
        document.getElementById('resetBtn').addEventListener('click', function(e) {
            e.preventDefault();
            const overlay = document.getElementById('dialogOverlay');
            if (overlay.classList.contains('active')) {
                overlay.classList.remove('active');
            }
            showDialog(
                'Reset Form',
                'Are you sure you want to reset the form? All entered data will be cleared.',
                'warning',
                'Reset',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    document.getElementById('userFormSubmit').reset();
                    document.querySelectorAll('.field-error').forEach(el => el.classList.remove('visible'));
                    document.querySelectorAll('input, select').forEach(el => el.classList.remove('error'));
                    document.querySelectorAll('#passwordStrength .bar').forEach(bar => bar.className = 'bar');
                    document.getElementById('passwordStrengthText').textContent = 'Password strength: Weak';
                    <?php if ($edit_data): ?>
                    const query = '<?php echo !empty($search_query) ? '?search=' . urlencode($search_query) : ''; ?>';
                    window.location.href = 'users.php' + query;
                    <?php endif; ?>
                    showToast('Form Reset', 'The form has been cleared.', 'success');
                }
            });
        });

        // ============================================
        // FORM VALIDATION
        // ============================================
        document.getElementById('email').addEventListener('blur', function() {
            const email = this.value.trim();
            const errorEl = document.getElementById('email_error');
            if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                this.classList.add('error');
                errorEl.querySelector('span').textContent = 'Please enter a valid email address';
                errorEl.classList.add('visible');
            } else {
                this.classList.remove('error');
                errorEl.classList.remove('visible');
            }
        });

        document.getElementById('full_name').addEventListener('blur', function() {
            const value = this.value.trim();
            const errorEl = document.getElementById('full_name_error');
            if (value === '') {
                this.classList.add('error');
                errorEl.querySelector('span').textContent = 'Full name is required';
                errorEl.classList.add('visible');
            } else if (value.length < 3) {
                this.classList.add('error');
                errorEl.querySelector('span').textContent = 'Full name must be at least 3 characters';
                errorEl.classList.add('visible');
            } else {
                this.classList.remove('error');
                errorEl.classList.remove('visible');
            }
        });

        document.getElementById('userFormSubmit').addEventListener('submit', function(e) {
    let isValid = true;
    
    const userId = document.getElementById('user_id').value.trim();
    const email = document.getElementById('email').value.trim();
    const fullName = document.getElementById('full_name').value.trim();
    const role = document.getElementById('role').value;
    const password = document.getElementById('password').value;
    const confirmPassword = document.getElementById('confirm_password').value;
    const isEdit = <?php echo $edit_data ? 'true' : 'false'; ?>;
    const isSelfEdit = <?php echo $is_self_edit ? 'true' : 'false'; ?>;
    const isEditingOther = <?php echo $is_editing_other ? 'true' : 'false'; ?>;
    
    // Skip role validation for admin self-edit
    const isAdminSelfEdit = <?php echo ($is_self_edit && $edit_data && $edit_data->role === 'admin') ? 'true' : 'false'; ?>;
    
    if (!userId) {
        showFieldError('user_id', 'User ID is required');
        isValid = false;
    }
    
    if (!email) {
        showFieldError('email', 'Email is required');
        isValid = false;
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        showFieldError('email', 'Please enter a valid email address');
        isValid = false;
    }
    
    if (!fullName) {
        showFieldError('full_name', 'Full name is required');
        isValid = false;
    } else if (fullName.length < 3) {
        showFieldError('full_name', 'Full name must be at least 3 characters');
        isValid = false;
    }
    
    // Skip role validation for admin self-edit
    // Role validation - skip only for admin self-edit
// For new users (isEdit = false) and editing other users, role is required
if (!isAdminSelfEdit) {
    if (!role) {
        showFieldError('role', 'Please select a role');
        isValid = false;
    }
}
    
    // Password validation - only for new user OR self-edit with password entered
    if (!isEdit || (isSelfEdit && password)) {
        if (!password) {
            if (!isEdit) {
                showFieldError('password', 'Password is required');
                isValid = false;
            }
            // For self-edit, password is optional
        } else if (password.length < 8) {
            showFieldError('password', 'Password must be at least 8 characters');
            isValid = false;
        } else if (!/[A-Z]/.test(password)) {
            showFieldError('password', 'Password must contain at least one uppercase letter');
            isValid = false;
        } else if (!/[a-z]/.test(password)) {
            showFieldError('password', 'Password must contain at least one lowercase letter');
            isValid = false;
        } else if (!/[0-9]/.test(password)) {
            showFieldError('password', 'Password must contain at least one number');
            isValid = false;
        } else if (!/[!@#$%^&*()\-_=+{};:,<.>]/.test(password)) {
            showFieldError('password', 'Password must contain at least one special character');
            isValid = false;
        }
        
        // Confirm password validation
        if (password && !confirmPassword) {
            showFieldError('confirm_password', 'Please confirm your password');
            isValid = false;
        } else if (password && confirmPassword && password !== confirmPassword) {
            showFieldError('confirm_password', 'Passwords do not match');
            isValid = false;
        }
    }
    
    // Skip password validation for editing other users
    if (isEditingOther) {
        // Password fields are disabled, skip validation
    }
    
    if (!isValid) {
        e.preventDefault();
        showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
        const firstError = document.querySelector('.field-error.visible');
        if (firstError) {
            firstError.closest('.form-group').scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
});

        function showFieldError(fieldId, message) {
            const input = document.getElementById(fieldId);
            const errorEl = document.getElementById(fieldId + '_error');
            if (input) input.classList.add('error');
            if (errorEl) {
                errorEl.querySelector('span').textContent = message;
                errorEl.classList.add('visible');
            }
        }

        // ============================================
        // SHOW SUCCESS/ERROR TOASTS FROM PHP
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
            <?php if ($edit_data): ?>
            setTimeout(() => {
                const query = '<?php echo !empty($search_query) ? '?search=' . urlencode($search_query) : ''; ?>';
                window.location.href = 'users.php' + query;
            }, 2000);
            <?php endif; ?>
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
            const firstError = document.querySelector('.field-error.visible');
            if (firstError) {
                setTimeout(() => {
                    firstError.closest('.form-group').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 300);
            }
        });
        <?php endif; ?>

        // ============================================
        // SCROLL TO FORM ON EDIT
        // ============================================
        <?php if ($edit_data): ?>
        window.addEventListener('DOMContentLoaded', function() {
            setTimeout(() => {
                const form = document.getElementById('userForm');
                if (form) {
                    form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    form.classList.add('highlight-edit');
                    const firstInput = form.querySelector('input:not([type="hidden"])');
                    if (firstInput) {
                        setTimeout(() => firstInput.focus(), 500);
                    }
                }
            }, 300);
        });
        <?php endif; ?>
    </script>
</body>
</html>