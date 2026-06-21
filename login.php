<?php
// login.php - Production-ready login handler with proper validation

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/error.log');

// Set JSON response header
header('Content-Type: application/json');

// =============================================
// DATABASE CONFIGURATION
// =============================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'carepoint_hms');
define('DB_USER', 'root');
define('DB_PASS', '');
define('SESSION_LIFETIME', 3600);
define('REMEMBER_ME_DAYS', 30);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_DURATION', 900);

// =============================================
// SESSION START
// =============================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =============================================
// DATABASE CONNECTION
// =============================================
function getDBConnection() {
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        error_log("Database connection failed: " . $e->getMessage());
        return null;
    }
}

// =============================================
// HELPER FUNCTIONS
// =============================================
function getClientIP() {
    $ipaddress = '';
    if (isset($_SERVER['HTTP_CLIENT_IP']))
        $ipaddress = $_SERVER['HTTP_CLIENT_IP'];
    else if(isset($_SERVER['HTTP_X_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_X_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED'];
    else if(isset($_SERVER['HTTP_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_FORWARDED'];
    else if(isset($_SERVER['REMOTE_ADDR']))
        $ipaddress = $_SERVER['REMOTE_ADDR'];
    else
        $ipaddress = '0.0.0.0';
    return $ipaddress;
}

function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function validateRole($role) {
    $valid_roles = ['admin', 'doctor', 'nurse', 'pharmacist', 'lab', 'reception', 'billing', 'patient'];
    return in_array($role, $valid_roles) ? $role : null;
}

function getRoleDashboard($role) {
    $dashboards = [
        'admin' => '/carepoint/admin/dashboard.php',
        'doctor' => '/carepoint/doctor/dashboard.php',
        'nurse' => '/carepoint/nurse/dashboard.php',
        'pharmacist' => '/carepoint/pharmacist/dashboard.php',
        'lab' => '/carepoint/lab/dashboard.php',
        'reception' => '/carepoint/reception/dashboard.php',
        'billing' => '/carepoint/billing/dashboard.php',
        'patient' => '/carepoint/patient/dashboard.php'
    ];
    return isset($dashboards[$role]) ? $dashboards[$role] : '/carepoint/dashboard.php';
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// =============================================
// LOGIN ATTEMPT LOGGING
// =============================================
function logLoginAttempt($user_id, $email, $ip, $user_agent, $success) {
    try {
        $pdo = getDBConnection();
        if (!$pdo) return false;
        
        $stmt = $pdo->prepare("INSERT INTO login_attempts (user_id, email, ip_address, user_agent, success) VALUES (?, ?, ?, ?, ?)");
        return $stmt->execute([$user_id, $email, $ip, $user_agent, $success ? 1 : 0]);
    } catch (PDOException $e) {
        error_log("Failed to log login attempt: " . $e->getMessage());
        return false;
    }
}

function updateLastLogin($user_id) {
    try {
        $pdo = getDBConnection();
        if (!$pdo) return false;
        
        $stmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        return $stmt->execute([$user_id]);
    } catch (PDOException $e) {
        error_log("Failed to update last login: " . $e->getMessage());
        return false;
    }
}

function checkLoginAttempts($identifier) {
    try {
        $pdo = getDBConnection();
        if (!$pdo) return false;
        
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as attempts 
            FROM login_attempts 
            WHERE (user_id = ? OR email = ?) 
            AND attempt_time > DATE_SUB(NOW(), INTERVAL ? SECOND)
            AND success = 0
        ");
        $stmt->execute([$identifier, $identifier, LOCKOUT_DURATION]);
        $result = $stmt->fetch();
        return $result['attempts'] >= MAX_LOGIN_ATTEMPTS;
    } catch (PDOException $e) {
        error_log("Failed to check login attempts: " . $e->getMessage());
        return false;
    }
}

// =============================================
// FIND USER BY ID OR EMAIL (with patient support)
// =============================================
function findUser($pdo, $identifier) {
    // First try to find in users table
    $stmt = $pdo->prepare("
        SELECT id, user_id, email, password_hash, role, full_name, is_active 
        FROM users 
        WHERE user_id = ? OR email = ?
        LIMIT 1
    ");
    $stmt->execute([$identifier, $identifier]);
    $user = $stmt->fetch();
    
    // If found, return it
    if ($user) {
        return $user;
    }
    
    // If not found, check if it's a patient
    // Patient ID format: PT-XXXXX
    if (strpos($identifier, 'PT-') === 0) {
        // Try to find patient in patients table
        $stmt = $pdo->prepare("
            SELECT id, patient_id as user_id, email, full_name 
            FROM patients 
            WHERE patient_id = ? OR email = ?
            LIMIT 1
        ");
        $stmt->execute([$identifier, $identifier]);
        $patient = $stmt->fetch();
        
        if ($patient) {
            // Check if this patient has a user account
            $stmt = $pdo->prepare("
                SELECT id, user_id, email, password_hash, role, full_name, is_active 
                FROM users 
                WHERE user_id = ? OR email = ?
                LIMIT 1
            ");
            $stmt->execute([$patient['user_id'], $patient['email']]);
            $existing_user = $stmt->fetch();
            
            if ($existing_user) {
                return $existing_user;
            }
            
            // Create a user account for this patient
            // Generate a default password hash (the patient will need to reset)
            // For now, we'll check if the password matches a default or use patient ID
            $default_password = $patient['user_id']; // Use patient ID as default password
            $password_hash = password_hash($default_password, PASSWORD_BCRYPT);
            
            $stmt = $pdo->prepare("
                INSERT INTO users (user_id, email, password_hash, role, full_name, is_active)
                VALUES (?, ?, ?, 'patient', ?, 1)
            ");
            
            try {
                $stmt->execute([
                    $patient['user_id'],
                    $patient['email'],
                    $password_hash,
                    $patient['full_name']
                ]);
                
                // Get the newly created user
                $user_id = $pdo->lastInsertId();
                $stmt = $pdo->prepare("
                    SELECT id, user_id, email, password_hash, role, full_name, is_active 
                    FROM users 
                    WHERE id = ?
                ");
                $stmt->execute([$user_id]);
                return $stmt->fetch();
            } catch (PDOException $e) {
                error_log("Failed to create patient user account: " . $e->getMessage());
                return null;
            }
        }
    }
    
    // Also check if it's a patient email
    $stmt = $pdo->prepare("
        SELECT id, patient_id as user_id, email, full_name 
        FROM patients 
        WHERE email = ?
        LIMIT 1
    ");
    $stmt->execute([$identifier]);
    $patient = $stmt->fetch();
    
    if ($patient) {
        // Check if this patient has a user account
        $stmt = $pdo->prepare("
            SELECT id, user_id, email, password_hash, role, full_name, is_active 
            FROM users 
            WHERE user_id = ? OR email = ?
            LIMIT 1
        ");
        $stmt->execute([$patient['user_id'], $patient['email']]);
        $existing_user = $stmt->fetch();
        
        if ($existing_user) {
            return $existing_user;
        }
        
        // Create a user account for this patient
        $default_password = $patient['user_id'];
        $password_hash = password_hash($default_password, PASSWORD_BCRYPT);
        
        $stmt = $pdo->prepare("
            INSERT INTO users (user_id, email, password_hash, role, full_name, is_active)
            VALUES (?, ?, ?, 'patient', ?, 1)
        ");
        
        try {
            $stmt->execute([
                $patient['user_id'],
                $patient['email'],
                $password_hash,
                $patient['full_name']
            ]);
            
            $user_id = $pdo->lastInsertId();
            $stmt = $pdo->prepare("
                SELECT id, user_id, email, password_hash, role, full_name, is_active 
                FROM users 
                WHERE id = ?
            ");
            $stmt->execute([$user_id]);
            return $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Failed to create patient user account: " . $e->getMessage());
            return null;
        }
    }
    
    return null;
}

// =============================================
// MAIN LOGIN LOGIC
// =============================================
try {
    // Only accept POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Invalid request method']);
        exit;
    }

    // Get POST data
    $user_id = trim($_POST['userId'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? '';
    $remember = isset($_POST['remember']);
    
    // Get client info
    $ip = getClientIP();
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    // =============================================
    // INPUT VALIDATION
    // =============================================
    if (empty($user_id)) {
        echo json_encode(['success' => false, 'message' => 'Please enter your User ID or Email']);
        exit;
    }
    
    if (empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Please enter your password']);
        exit;
    }
    
    // Sanitize
    $user_id = sanitizeInput($user_id);
    $role = sanitizeInput($role);
    
    // Validate role
    if (!empty($role) && !validateRole($role)) {
        echo json_encode(['success' => false, 'message' => 'Invalid role selected.']);
        exit;
    }
    
    // Check for too many attempts
    if (checkLoginAttempts($user_id)) {
        logLoginAttempt($user_id, $user_id, $ip, $user_agent, false);
        echo json_encode([
            'success' => false,
            'message' => 'Too many failed login attempts. Please try again after 15 minutes.'
        ]);
        exit;
    }
    
    // =============================================
    // DATABASE QUERY
    // =============================================
    $pdo = getDBConnection();
    if (!$pdo) {
        echo json_encode(['success' => false, 'message' => 'System error. Please try again later.']);
        exit;
    }
    
    // Find user (including patient support)
    $user = findUser($pdo, $user_id);
    
    // User not found
    if (!$user) {
        logLoginAttempt($user_id, $user_id, $ip, $user_agent, false);
        echo json_encode([
            'success' => false,
            'message' => 'User not found. Please check your User ID or Email.'
        ]);
        exit;
    }
    
    // =============================================
    // VERIFY PASSWORD
    // =============================================
    // Special handling for patient default password
    if ($user['role'] === 'patient') {
        // Check if patient exists and password matches patient ID
        $stmt = $pdo->prepare("SELECT patient_id FROM patients WHERE patient_id = ? OR email = ?");
        $stmt->execute([$user['user_id'], $user['email']]);
        $patient = $stmt->fetch();
        
        if ($patient) {
            // If password is the patient ID, allow login
            if ($password === $patient['patient_id']) {
                // This is the default password, allow login
                $password_valid = true;
            } else {
                $password_valid = verifyPassword($password, $user['password_hash']);
            }
        } else {
            $password_valid = verifyPassword($password, $user['password_hash']);
        }
    } else {
        $password_valid = verifyPassword($password, $user['password_hash']);
    }
    
    if (!$password_valid) {
        logLoginAttempt($user['user_id'], $user['email'], $ip, $user_agent, false);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid password. Please try again.'
        ]);
        exit;
    }
    
    // =============================================
    // CHECK ACCOUNT STATUS
    // =============================================
    if (!$user['is_active']) {
        logLoginAttempt($user['user_id'], $user['email'], $ip, $user_agent, false);
        echo json_encode([
            'success' => false,
            'message' => 'Your account has been deactivated. Please contact IT support.'
        ]);
        exit;
    }
    
    // =============================================
    // ROLE VALIDATION
    // =============================================
    if (!empty($role) && $role !== $user['role']) {
        logLoginAttempt($user['user_id'], $user['email'], $ip, $user_agent, false);
        echo json_encode([
            'success' => false,
            'message' => 'Role mismatch. Please select your assigned role.'
        ]);
        exit;
    }
    
    // =============================================
    // SUCCESSFUL LOGIN
    // =============================================
    logLoginAttempt($user['user_id'], $user['email'], $ip, $user_agent, true);
    updateLastLogin($user['id']);
    
    // Set session
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_identifier'] = $user['user_id'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['logged_in'] = true;
    $_SESSION['login_time'] = time();
    
    // Regenerate session for security
    session_regenerate_id(true);
    
    // Get redirect URL
    $dashboard = getRoleDashboard($user['role']);
    
    // Return success
    echo json_encode([
        'success' => true,
        'message' => 'Login successful!',
        'full_name' => $user['full_name'],
        'role' => $user['role'],
        'redirect' => $dashboard
    ]);
    exit;
    
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'A system error occurred. Please try again later.']);
    exit;
} catch (Exception $e) {
    error_log("Login error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An unexpected error occurred. Please try again.']);
    exit;
}
?>