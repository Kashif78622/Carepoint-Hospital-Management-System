<?php
// setup.php - Complete database setup script
// Run this once to set up the entire system

// =============================================
// CONFIGURATION
// =============================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'carepoint_hms');

// Admin credentials
define('ADMIN_USER_ID', 'ADM-0001');
define('ADMIN_EMAIL', 'admin@carepoint.com');
define('ADMIN_PASSWORD', 'Admin@123');
define('ADMIN_FULL_NAME', 'System Administrator');
define('ADMIN_DEPARTMENT', 'Information Technology');

// =============================================
// SETUP FUNCTIONS
// =============================================

/**
 * Create database connection without database selection
 */
function getConnectionWithoutDB() {
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Create database connection with database selected
 */
function getConnectionWithDB() {
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Create tables SQL
 */
function getCreateTablesSQL() {
    return "
    -- Users table
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id VARCHAR(50) UNIQUE NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(30) NOT NULL DEFAULT 'admin',
        full_name VARCHAR(100) NOT NULL,
        department VARCHAR(50) DEFAULT 'Hospital Administration',
        phone VARCHAR(20),
        is_active TINYINT(1) DEFAULT 1,
        last_login DATETIME,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_role (role),
        INDEX idx_user_id (user_id),
        INDEX idx_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    -- Login attempts log
    CREATE TABLE IF NOT EXISTS login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id VARCHAR(50),
        email VARCHAR(100),
        ip_address VARCHAR(45),
        user_agent TEXT,
        attempt_time DATETIME DEFAULT CURRENT_TIMESTAMP,
        success TINYINT(1) DEFAULT 0,
        INDEX idx_user (user_id),
        INDEX idx_email (email),
        INDEX idx_time (attempt_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    -- Session tokens
    CREATE TABLE IF NOT EXISTS session_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token VARCHAR(255) UNIQUE NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_token (token),
        INDEX idx_expires (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
}

/**
 * Check if admin exists
 */
function adminExists($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE user_id = ? OR email = ?");
        $stmt->execute([ADMIN_USER_ID, ADMIN_EMAIL]);
        return $stmt->fetch() !== false;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Create or update admin user
 */
function createAdminUser($pdo) {
    // Generate proper password hash
    $password_hash = password_hash(ADMIN_PASSWORD, PASSWORD_BCRYPT);
    
    try {
        // Check if admin exists
        if (adminExists($pdo)) {
            // Update existing admin
            $stmt = $pdo->prepare("
                UPDATE users 
                SET password_hash = ?, 
                    full_name = ?, 
                    department = ?,
                    email = ?,
                    is_active = 1
                WHERE user_id = ? OR email = ?
            ");
            $stmt->execute([
                $password_hash,
                ADMIN_FULL_NAME,
                ADMIN_DEPARTMENT,
                ADMIN_EMAIL,
                ADMIN_USER_ID,
                ADMIN_EMAIL
            ]);
            return ['status' => 'updated', 'message' => 'Admin user updated successfully'];
        } else {
            // Create new admin
            $stmt = $pdo->prepare("
                INSERT INTO users (user_id, email, password_hash, role, full_name, department) 
                VALUES (?, ?, ?, 'admin', ?, ?)
            ");
            $stmt->execute([
                ADMIN_USER_ID,
                ADMIN_EMAIL,
                $password_hash,
                ADMIN_FULL_NAME,
                ADMIN_DEPARTMENT
            ]);
            return ['status' => 'created', 'message' => 'Admin user created successfully'];
        }
    } catch (PDOException $e) {
        return ['status' => 'error', 'message' => 'Failed to create/update admin: ' . $e->getMessage()];
    }
}

// =============================================
// MAIN EXECUTION
// =============================================

// Set display for CLI or browser
$is_cli = php_sapi_name() === 'cli';

function output($message, $type = 'info') {
    global $is_cli;
    if ($is_cli) {
        echo $message . "\n";
    } else {
        $colors = [
            'success' => '#28a745',
            'error' => '#dc3545',
            'warning' => '#ffc107',
            'info' => '#17a2b8'
        ];
        $color = $colors[$type] ?? '#333';
        echo "<div style='padding: 8px 12px; margin: 4px 0; border-left: 4px solid {$color}; background: #f8f9fa;'>" . htmlspecialchars($message) . "</div>\n";
    }
}

function outputTitle($message) {
    global $is_cli;
    if ($is_cli) {
        echo "\n" . str_repeat('=', 60) . "\n";
        echo "  " . $message . "\n";
        echo str_repeat('=', 60) . "\n";
    } else {
        echo "<h2 style='color: #0a2540; border-bottom: 2px solid #0e7c7b; padding-bottom: 8px;'>" . htmlspecialchars($message) . "</h2>\n";
    }
}

// Start HTML output for browser
if (!$is_cli) {
    echo "<!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Carepoint HMS - Setup</title>
        <style>
            body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; max-width: 800px; margin: 40px auto; padding: 20px; background: #f5f7fa; }
            .container { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
            h1 { color: #0a2540; }
            .success { color: #28a745; }
            .error { color: #dc3545; }
            .warning { color: #856404; }
            .info { color: #0c5460; }
            .credentials { background: #f8f9fa; padding: 16px; border-radius: 8px; border: 1px solid #dee2e6; margin: 16px 0; }
            .credentials code { background: #e9ecef; padding: 2px 6px; border-radius: 4px; font-weight: bold; }
            .btn { display: inline-block; padding: 10px 20px; background: #0e7c7b; color: white; text-decoration: none; border-radius: 6px; margin-top: 10px; }
            .btn:hover { background: #0b5f5e; }
        </style>
    </head>
    <body>
        <div class='container'>
            <h1>🏥 Carepoint HMS Setup</h1>
            <hr style='border-color: #e9ecef;'>
    ";
}

outputTitle("Database Setup");

// Step 1: Connect without database
output("Connecting to MySQL server...", 'info');
$pdo = getConnectionWithoutDB();

if (!$pdo) {
    output("❌ Failed to connect to MySQL server. Please make sure MySQL is running.", 'error');
    if (!$is_cli) {
        echo "<p>Error: Could not connect to MySQL. Make sure XAMPP MySQL is running.</p>";
        echo "</div></body></html>";
    }
    exit(1);
}
output("✅ Connected to MySQL server", 'success');

// Step 2: Create database
output("Creating database " . DB_NAME . "...", 'info');
try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    output("✅ Database created/verified", 'success');
} catch (PDOException $e) {
    output("❌ Failed to create database: " . $e->getMessage(), 'error');
    if (!$is_cli) {
        echo "</div></body></html>";
    }
    exit(1);
}

// Step 3: Connect with database
output("Connecting to database " . DB_NAME . "...", 'info');
$pdo_db = getConnectionWithDB();

if (!$pdo_db) {
    output("❌ Failed to connect to database", 'error');
    if (!$is_cli) {
        echo "</div></body></html>";
    }
    exit(1);
}
output("✅ Connected to database", 'success');

// Step 4: Create tables
output("Creating tables...", 'info');
try {
    $pdo_db->exec(getCreateTablesSQL());
    output("✅ Tables created/verified", 'success');
} catch (PDOException $e) {
    output("❌ Failed to create tables: " . $e->getMessage(), 'error');
    if (!$is_cli) {
        echo "</div></body></html>";
    }
    exit(1);
}

// Step 5: Create admin user
output("Creating admin user...", 'info');
$result = createAdminUser($pdo_db);

if ($result['status'] === 'error') {
    output("❌ " . $result['message'], 'error');
    if (!$is_cli) {
        echo "</div></body></html>";
    }
    exit(1);
}

output("✅ " . $result['message'], 'success');

// Step 6: Display credentials
outputTitle("Setup Complete!");

if (!$is_cli) {
    echo "<div class='credentials'>";
    echo "<h3 style='margin-top: 0;'>🔐 Login Credentials</h3>";
    echo "<p><strong>User ID:</strong> <code>" . ADMIN_USER_ID . "</code></p>";
    echo "<p><strong>Email:</strong> <code>" . ADMIN_EMAIL . "</code></p>";
    echo "<p><strong>Password:</strong> <code>" . ADMIN_PASSWORD . "</code></p>";
    echo "<p><strong>Role:</strong> Administrator</p>";
    echo "<p style='color: #856404; font-size: 14px;'>⚠️ Please change this password after your first login for security.</p>";
    echo "</div>";
    
    // Verify password works
    $test_hash = password_hash(ADMIN_PASSWORD, PASSWORD_BCRYPT);
    $verify = password_verify(ADMIN_PASSWORD, $test_hash);
    
    if ($verify) {
        echo "<p style='color: #28a745;'>✅ Password hash verification: PASSED</p>";
    } else {
        echo "<p style='color: #dc3545;'>❌ Password hash verification: FAILED</p>";
    }
    
    echo "<a href='index.html' class='btn'>Go to Login Page →</a>";
    echo "</div></body></html>";
} else {
    echo "\n🔐 Login Credentials:\n";
    echo "  User ID: " . ADMIN_USER_ID . "\n";
    echo "  Email: " . ADMIN_EMAIL . "\n";
    echo "  Password: " . ADMIN_PASSWORD . "\n";
    echo "  Role: Administrator\n";
    echo "\n⚠️  Please change this password after your first login for security.\n";
    
    // Verify password works
    $test_hash = password_hash(ADMIN_PASSWORD, PASSWORD_BCRYPT);
    $verify = password_verify(ADMIN_PASSWORD, $test_hash);
    echo ($verify ? "✅ Password hash verification: PASSED" : "❌ Password hash verification: FAILED") . "\n";
}