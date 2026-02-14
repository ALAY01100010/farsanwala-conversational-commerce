<?php
declare(strict_types=1);

/**
 * logout.php
 *
 * Logs the admin/user out by destroying their session
 * and redirecting them to the login page.
 */

// Start session if it's not already active
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Clear all session variables
$_SESSION = [];

// If session uses cookies, remove the session cookie as well
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,           // Expire in the past
        $params['path'] ?? '/',
        $params['domain'] ?? '',
        $params['secure'] ?? false,
        $params['httponly'] ?? true
    );
}

// Destroy the session
session_destroy();

// Redirect to login page
header('Location: login.php');
exit;
