<?php
// config.php - CENTRALIZED CONFIGURATION
declare(strict_types=1);

require_once __DIR__ . '/db.php';

// 1. Timezone
date_default_timezone_set('Asia/Kolkata');

// 2. Load Settings from DB
try {
    $pdo = get_pdo();
    
    // Fetch all keys from app_settings table
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM app_settings");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // --- DEFINE CONSTANTS FROM DB (With Fallbacks) ---
    
    // WhatsApp API (If DB is empty, these default to '')
    if (!defined('WAWP_INSTANCE_ID'))  define('WAWP_INSTANCE_ID',  $settings['WAWP_INSTANCE_ID'] ?? '');
    if (!defined('WAWP_ACCESS_TOKEN')) define('WAWP_ACCESS_TOKEN', $settings['WAWP_ACCESS_TOKEN'] ?? '');
    if (!defined('WAWP_DEFAULT_CHAT')) define('WAWP_DEFAULT_CHAT', $settings['WAWP_DEFAULT_CHAT'] ?? '');

    // Razorpay Settings
    if (!defined('RAZORPAY_KEY_ID'))         define('RAZORPAY_KEY_ID',         $settings['RAZORPAY_KEY_ID'] ?? '');
    if (!defined('RAZORPAY_KEY_SECRET'))     define('RAZORPAY_KEY_SECRET',     $settings['RAZORPAY_KEY_SECRET'] ?? '');
    if (!defined('RAZORPAY_WEBHOOK_SECRET')) define('RAZORPAY_WEBHOOK_SECRET', $settings['RAZORPAY_WEBHOOK_SECRET'] ?? '');

    // Admin Credentials
    if (!defined('ADMIN_USER')) define('ADMIN_USER', $settings['ADMIN_USERNAME'] ?? 'admin');
    if (!defined('ADMIN_PASS')) define('ADMIN_PASS', $settings['ADMIN_PASSWORD'] ?? 'admin123');//Defaults are weak, make sure to change in DB for production!

    // Static Business Settings (Can be moved to DB later if needed)
    if (!defined('SHOP_NAME')) define('SHOP_NAME', 'Farsanwala');
    if (!defined('ORDER_READY_MINUTES')) define('ORDER_READY_MINUTES', 30);
    if (!defined('SITE_BASE_URL')) define('SITE_BASE_URL', 'https://alaybot.websitetest.win');

} catch (Exception $e) {
    // Fallback if DB fails (prevents total crash)
    error_log("Config Error: " . $e->getMessage());
    die("System Configuration Failed.");
}

// 3. Error Reporting
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);