<?php
// config.php - Complete Configuration with Global Settings

// =============================================
// DATABASE CONFIGURATION
// =============================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'carepoint_hms');
define('DB_USER', 'root');
define('DB_PASS', '');

// =============================================
// APPLICATION CONFIGURATION
// =============================================
define('APP_NAME', 'Carepoint HMS');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://localhost/carepoint/');

// =============================================
// SECURITY CONFIGURATION
// =============================================
define('SESSION_LIFETIME', 3600); // 1 hour
define('REMEMBER_ME_DAYS', 30);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_DURATION', 900); // 15 minutes
define('PASSWORD_HASH_COST', 12);

// =============================================
// ERROR HANDLING
// =============================================
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/error.log');

// =============================================
// SESSION CONFIGURATION
// =============================================
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 0);

// =============================================
// START SESSION
// =============================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =============================================
// SECURITY HEADERS
// =============================================
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
}

// =============================================
// DEFAULT SETTINGS
// =============================================
$default_settings = [
    'site_name' => 'Carepoint HMS',
    'site_url' => 'http://localhost/carepoint/',
    'timezone' => 'Asia/Karachi',
    'date_format' => 'Y-m-d',
    'time_format' => 'H:i',
    'session_timeout' => 3600,
    'max_login_attempts' => 5,
    'lockout_duration' => 900,
    'maintenance_mode' => 0,
    'allow_registration' => 1
];

// =============================================
// DATABASE CONNECTION FUNCTION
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
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4",
                PDO::ATTR_TIMEOUT => 5
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        error_log("Database connection failed: " . $e->getMessage());
        return null;
    }
}

// =============================================
// LOAD GLOBAL SETTINGS FROM DATABASE
// =============================================
function loadGlobalSettings() {
    global $default_settings;
    
    $settings = $default_settings;
    
    try {
        $pdo = getDBConnection();
        if ($pdo) {
            // Check if settings table exists
            $stmt = $pdo->query("SHOW TABLES LIKE 'settings'");
            if ($stmt->rowCount() > 0) {
                $stmt = $pdo->query("SELECT * FROM settings WHERE id = 1");
                $db_settings = $stmt->fetch();
                if ($db_settings) {
                    foreach ($db_settings as $key => $value) {
                        if ($key !== 'id' && isset($settings[$key])) {
                            $settings[$key] = $value;
                        }
                    }
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Error loading settings: " . $e->getMessage());
    }
    
    return $settings;
}

// Load settings
$settings = loadGlobalSettings();

// Apply timezone globally
if (isset($settings['timezone']) && !empty($settings['timezone'])) {
    date_default_timezone_set($settings['timezone']);
}

// Store settings in session for quick access
$_SESSION['system_settings'] = $settings;

// =============================================
// GLOBAL HELPER FUNCTIONS
// =============================================

/**
 * Format date according to system settings
 */
function formatDate($timestamp, $format = null) {
    global $settings;
    
    if ($format === null) {
        $format = $settings['date_format'] ?? 'Y-m-d';
    }
    
    if (is_string($timestamp)) {
        $timestamp = strtotime($timestamp);
    }
    
    return date($format, $timestamp);
}

/**
 * Format time according to system settings
 */
function formatTime($timestamp, $format = null) {
    global $settings;
    
    if ($format === null) {
        $format = $settings['time_format'] ?? 'H:i';
    }
    
    if (is_string($timestamp)) {
        $timestamp = strtotime($timestamp);
    }
    
    return date($format, $timestamp);
}

/**
 * Format datetime according to system settings
 */
function formatDateTime($timestamp, $date_format = null, $time_format = null) {
    global $settings;
    
    if ($date_format === null) {
        $date_format = $settings['date_format'] ?? 'Y-m-d';
    }
    if ($time_format === null) {
        $time_format = $settings['time_format'] ?? 'H:i';
    }
    
    if (is_string($timestamp)) {
        $timestamp = strtotime($timestamp);
    }
    
    return date($date_format . ' ' . $time_format, $timestamp);
}

/**
 * Format date for display with nice relative time
 */
function formatDateNice($timestamp) {
    if (is_string($timestamp)) {
        $timestamp = strtotime($timestamp);
    }
    
    $diff = time() - $timestamp;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $minutes = floor($diff / 60);
        return $minutes . ' minute' . ($minutes > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } else {
        return formatDate($timestamp);
    }
}

/**
 * Get current time in system timezone
 */
function getCurrentTime() {
    global $settings;
    $timezone = $settings['timezone'] ?? 'Asia/Karachi';
    $datetime = new DateTime('now', new DateTimeZone($timezone));
    return $datetime;
}

/**
 * Get current timestamp in system timezone
 */
function getCurrentTimestamp() {
    return getCurrentTime()->getTimestamp();
}

/**
 * Convert UTC to system timezone
 */
function convertToSystemTimezone($datetime) {
    global $settings;
    $timezone = $settings['timezone'] ?? 'Asia/Karachi';
    
    if (is_string($datetime)) {
        $datetime = new DateTime($datetime);
    }
    
    $datetime->setTimezone(new DateTimeZone($timezone));
    return $datetime;
}

// =============================================
// IP ADDRESS FUNCTIONS
// =============================================

/**
 * Get client IP address - Comprehensive detection
 */
function getClientIP() {
    $ip_keys = [
        'HTTP_CLIENT_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_FORWARDED',
        'HTTP_X_CLUSTER_CLIENT_IP',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
        'REMOTE_ADDR'
    ];
    
    $ip = '0.0.0.0';
    
    foreach ($ip_keys as $key) {
        if (isset($_SERVER[$key]) && !empty($_SERVER[$key])) {
            $ip = trim($_SERVER[$key]);
            
            // If X-Forwarded-For, get the first IP
            if (strpos($ip, ',') !== false) {
                $ips = explode(',', $ip);
                $ip = trim($ips[0]);
            }
            
            // Validate IP
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                break;
            }
        }
    }
    
    // Convert IPv6 loopback to IPv4
    if ($ip === '::1') {
        $ip = '127.0.0.1';
    }
    
    // If localhost or empty, use 127.0.0.1
    if ($ip === 'localhost' || $ip === '' || $ip === '0.0.0.0') {
        $ip = '127.0.0.1';
    }
    
    return $ip;
}

/**
 * Format IP address for display
 */
function formatIP($ip) {
    if (empty($ip) || $ip === '::1') {
        return '127.0.0.1';
    }
    return $ip;
}

// =============================================
// HELPER FUNCTIONS
// =============================================

/**
 * Hash a password using bcrypt
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => PASSWORD_HASH_COST]);
}

/**
 * Verify password against hash
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Generate secure random token
 */
function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

/**
 * Sanitize input
 */
function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate email
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Create logs directory if it doesn't exist
 */
function ensureLogDirectory() {
    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    return $logDir;
}

// Ensure logs directory exists
ensureLogDirectory();

// =============================================
// CHECK MAINTENANCE MODE (except for admin)
// =============================================
function checkMaintenanceMode() {
    global $settings;
    
    if (isset($settings['maintenance_mode']) && $settings['maintenance_mode'] == 1) {
        // Allow admin to bypass
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            die("
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Under Maintenance</title>
                    <style>
                        body { 
                            font-family: Arial, sans-serif; 
                            display: flex; 
                            justify-content: center; 
                            align-items: center; 
                            height: 100vh; 
                            background: #f5f7fa; 
                            margin: 0;
                        }
                        .container { 
                            text-align: center; 
                            padding: 40px; 
                            background: white; 
                            border-radius: 12px; 
                            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                            max-width: 500px;
                        }
                        h1 { color: #0a2540; }
                        p { color: #5b6b73; }
                        .icon { font-size: 64px; margin-bottom: 20px; }
                    </style>
                </head>
                <body>
                    <div class=\"container\">
                        <div class=\"icon\">🔧</div>
                        <h1>System Under Maintenance</h1>
                        <p>We're currently performing scheduled maintenance. Please check back later.</p>
                        <p style=\"font-size: 12px; color: #8a98a0; margin-top: 20px;\">Administrators can still log in.</p>
                    </div>
                </body>
                </html>
            ");
        }
    }
}

// =============================================
// APPLY MAINTENANCE MODE CHECK FOR NON-ADMIN
// =============================================
// Uncomment the line below to enable maintenance mode checking
// checkMaintenanceMode();
?>