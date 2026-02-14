<?php
declare(strict_types=1);

/**
 * _auth.php
 */

// 1. Ensure session is active
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// 2. CHECK LOGIN STATUS
if (
    empty($_SESSION['admin_logged_in']) ||
    $_SESSION['admin_logged_in'] !== true ||
    empty($_SESSION['admin_role'])
) {
    header('Location: login.php');
    exit;
}

// 3. ROLE VALIDATION (Prevents tampering)
$allowedRoles = ['PASSWORD', 'OTP', 'VIP', 'GUEST'];

if (!in_array($_SESSION['admin_role'], $allowedRoles, true)) {
    // Invalid or tampered role
    session_unset();
    session_destroy();
    header('Location: login.php?error=invalid_role');
    exit;
}

// 4. SESSION TIMEOUT (Security)
// Logout after 30 minutes of inactivity
$timeout_duration = 1800;
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY']) > $timeout_duration) {
    session_unset();
    session_destroy();
    header("Location: login.php?msg=Session expired");
    exit;
}
$_SESSION['LAST_ACTIVITY'] = time();

// 5. HELPER FUNCTIONS (Global)

// Check if current user is Guest
if (!function_exists('is_guest')) {
    function is_guest() {
        return (isset($_SESSION['role']) && $_SESSION['role'] === 'guest');
    }
}

// Check if current user is Admin
if (!function_exists('is_admin')) {
    function is_admin() {
        return (!is_guest());
    }
}

// Safe Echo Helper (prevents XSS)
if (!function_exists('h')) {
    function h($string) {
        return htmlspecialchars((string)$string, ENT_QUOTES, 'UTF-8');
    }
}
?>