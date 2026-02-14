<?php
declare(strict_types=1);

/**
 * db.php
 */

function get_pdo(): PDO
{
    static $pdo = null;

    // Reuse existing connection
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // CORRECT DATABASE CREDENTIALS 
    $db_host = 'localhost';
    $db_name = '********_alaybot'; 
    $db_user = '********_alaybot';
    $db_pass = '********'// Update * with your actual DB credentials ;


    try {
        $dsn = "mysql:host={$db_host};dbname={$db_name};charset=utf8mb4";

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+05:30'"
        ];

        $pdo = new PDO($dsn, $db_user, $db_pass, $options);
        return $pdo;

    } catch (PDOException $e) {
        error_log('[DB ERROR] ' . $e->getMessage());
        // Show detailed error for debugging if needed (remove in production)
        die("Database Connection Failed: " . $e->getMessage());
    }
}