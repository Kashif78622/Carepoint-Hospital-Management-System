<?php
// admin/dashboard.php - Admin Dashboard with user management

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../dashboard.php");
    exit;
}

$full_name = $_SESSION['full_name'];
$user_id = $_SESSION['user_identifier'];
$email = $_SESSION['email'];

// Database connection for user count
require_once '../config.php';
$pdo = getDBConnection();

// Get user statistics
$userCount = 0;
$activeUsers = 0;
if ($pdo) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM users");
        $userCount = $stmt->fetch()['total'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as active FROM users WHERE is_active = 1");
        $activeUsers = $stmt->fetch()['active'];
    } catch (PDOException $e) {
        error_log("Failed to get user stats: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Carepoint HMS</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Inter', sans-serif;
            background: #f3f7f8;
            min-height: 100vh;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            background: #0a2540;
            color: white;
            padding: 20px 30px;
            border-radius: 12px;
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .header h1 {
            font-size: 24px;
            font-weight: 700;
        }
        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        .header-right .user-info {
            font-size: 14px;
            opacity: 0.8;
        }
        .logout-btn {
            background: #e2625f;
            color: white;
            padding: 8px 20px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 600;
            transition: background 0.2s;
        }
        .logout-btn:hover {
            background: #c9534f;
        }
        .welcome-card {
            background: white;
            padding: 24px 30px;
            border-radius: 12px;
            margin-bottom: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        .welcome-card h2 {
            color: #0a2540;
            margin-bottom: 8px;
        }
        .welcome-card p {
            color: #5b6b73;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: white;
            padding: 20px 24px;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border-left: 4px solid #2a5c9a;
        }
        .stat-card h3 {
            color: #5b6b73;
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }
        .stat-card .number {
            font-size: 32px;
            font-weight: 700;
            color: #0a2540;
        }
        .quick-actions {
            background: white;
            padding: 24px 30px;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        .quick-actions h3 {
            color: #0a2540;
            margin-bottom: 16px;
            font-size: 18px;
        }
        .action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 12px;
        }
        .action-btn {
            display: inline-block;
            background: #2a5c9a;
            color: white;
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            text-align: center;
            transition: background 0.2s, transform 0.1s;
        }
        .action-btn:hover {
            background: #1e4a7a;
            transform: translateY(-2px);
        }
        .action-btn.green {
            background: #0e7c7b;
        }
        .action-btn.green:hover {
            background: #0b5f5e;
        }
        .action-btn.gray {
            background: #5c6770;
        }
        .action-btn.gray:hover {
            background: #4a545c;
        }
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
            }
            .header-right {
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🏥 Admin Dashboard</h1>
            <div class="header-right">
                <span class="user-info"><?php echo htmlspecialchars($full_name); ?> · <?php echo htmlspecialchars($user_id); ?></span>
                <a href="../logout.php" class="logout-btn">Logout</a>
            </div>
        </div>
        
        <div class="welcome-card">
            <h2>Welcome, <?php echo htmlspecialchars($full_name); ?>!</h2>
            <p>You are logged in as <strong><?php echo htmlspecialchars($user_id); ?></strong> · <?php echo htmlspecialchars($email); ?></p>
            <p style="margin-top: 8px; font-size: 13px; color: #8a98a0;">
                <strong>Note:</strong> This is the initial admin account. You can add more users and assign roles from the User Management section.
            </p>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Users</h3>
                <div class="number"><?php echo $userCount; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #0e7c7b;">
                <h3>Active Users</h3>
                <div class="number"><?php echo $activeUsers; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #c97a2e;">
                <h3>Admin Users</h3>
                <div class="number">1</div>
            </div>
            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <h3>System Status</h3>
                <div class="number" style="font-size: 18px;">✅ Online</div>
            </div>
        </div>
        
        <div class="quick-actions">
            <h3>Quick Actions</h3>
            <div class="action-grid">
                <a href="users.php" class="action-btn">👥 User Management</a>
                <a href="add-user.php" class="action-btn green">➕ Add New User</a>
                <a href="#" class="action-btn gray">📊 System Reports</a>
                <a href="#" class="action-btn gray">⚙️ System Settings</a>
                <a href="#" class="action-btn gray">📋 Audit Logs</a>
                <a href="#" class="action-btn gray">📈 Analytics</a>
            </div>
        </div>
    </div>
</body>
</html>