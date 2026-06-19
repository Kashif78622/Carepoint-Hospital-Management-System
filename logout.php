<?php
// logout.php - Secure logout

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clear all session variables
$_SESSION = array();

// Destroy session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy the session
session_destroy();

// Clear remember me cookie
if (isset($_COOKIE['remember_me'])) {
    // Delete from database if needed
    try {
        require_once 'config.php';
        $pdo = getDBConnection();
        if ($pdo) {
            $stmt = $pdo->prepare("DELETE FROM session_tokens WHERE token = ?");
            $stmt->execute([$_COOKIE['remember_me']]);
        }
    } catch (Exception $e) {
        // Ignore database errors during logout
    }
    
    // Delete the cookie
    setcookie('remember_me', '', time() - 3600, '/');
}

// Redirect to login page
header("Location: index.html");
exit;
?>