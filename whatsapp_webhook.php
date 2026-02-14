<?php
declare(strict_types=1);

// whatsapp_webhook.php -
// 1. Cleans ID to pure digits.
// 2. Uses DB Locking to stop duplicates.

// 1. INSTANT RESPONSE (Stops Retries)
http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['status' => 'success']);
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/WawpClient.php';
require_once __DIR__ . '/WhatsappBot.php';

// 2. CAPTURE DATA
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// 3. FILTERS 
if (!isset($data['event']) || $data['event'] !== 'message') exit;
if (isset($data['payload']['fromMe']) && $data['payload']['fromMe'] === true) exit;

$rawId = isset($data['payload']['id']) ? $data['payload']['id'] : null;
if (!$rawId) exit;

$message = isset($data['payload']['body']) ? trim($data['payload']['body']) : null;
$rawSender = isset($data['payload']['from']) ? $data['payload']['from'] : null;

// 3.5. FALLBACK FOR SENDER (Some versions use SenderAlt)
if (empty($rawSender) || strpos($rawSender, '@lid') !== false) {
    if (isset($data['payload']['_data']['Info']['SenderAlt'])) {
        $rawSender = $data['payload']['_data']['Info']['SenderAlt'];
    }
}

// 4. CLEAN ID (The Magic Fix)
// Remove @c.us, @s.whatsapp.net, +, -
// Result: "*********" (Pure Digits)
$sender = preg_replace('/[^0-9]/', '', $rawSender);

if (!$sender || !$message) exit;

// 5. DB LOCK (The Double Reply Killer)
try {
    $pdo = get_pdo();
    
    // Check if we already processed this ID
    $stmt = $pdo->prepare("SELECT last_msg_id FROM user_sessions WHERE chat_id = ?");
    $stmt->execute([$sender]);
    $session = $stmt->fetch(PDO::FETCH_ASSOC);

    // If ID matches, we already replied. STOP.
    if ($session && isset($session['last_msg_id']) && $session['last_msg_id'] === $rawId) {
        exit; 
    }

    // LOCK ID NOW
    // We insert/update the session with the new Message ID
    $upSql = "INSERT INTO user_sessions (chat_id, last_msg_id, cart_data) VALUES (?, ?, '[]') 
              ON DUPLICATE KEY UPDATE last_msg_id = ?";
    $upStmt = $pdo->prepare($upSql);
    $upStmt->execute([$sender, $rawId, $rawId]);

} catch (Exception $e) {
    error_log("DB Lock Error: " . $e->getMessage());
    exit;
}

// 6. TRIGGER BOT
// We pass the clean $sender (e.g., 9198...) to the bot.
try {
    $bot = new WhatsappBot();
    $bot->handleIncoming($sender, $message);
} catch (Throwable $e) {
    error_log("Bot Error: " . $e->getMessage());
}