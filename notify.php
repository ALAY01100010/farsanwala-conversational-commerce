<?php
// notify.php

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../WawpClient.php';

$pdo = get_pdo();
if (!$pdo) {
    http_response_code(500);
    exit('DB ERROR: Could not connect.');
}

$client  = new WawpClient();
$error   = '';
$info    = '';
$message = '';

/**
 * (Optional) simple file logger for WAWP debugging.
 * Uncomment call to this function where needed.
 */
// function log_wawp_error(string $text): void
// {
//     $line = '[' . date('Y-m-d H:i:s') . '] ' . $text . PHP_EOL;
//     @file_put_contents(__DIR__ . '/../wawp_error.log', $line, FILE_APPEND);
// }

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $message = trim($_POST['message'] ?? '');

    if ($message === '') {
        $error = 'Please enter a message.';
    } else {
        try {
            // Get distinct, non-empty chat IDs
            $stmt = $pdo->query("
                SELECT DISTINCT chat_id
                FROM orders
                WHERE chat_id IS NOT NULL
                  AND chat_id <> ''
            ");

            $chatIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $sent    = 0;

            if (!empty($chatIds)) {
                foreach ($chatIds as $rawChatId) {
                    // Strip spaces from stored numbers
                    $chatId = preg_replace('/\s+/', '', (string) $rawChatId);

                    if ($chatId === '') {
                        continue;
                    }

                    // Ensure full WhatsApp JID format for WAWP
                    $jid = (strpos($chatId, '@') === false)
                        ? $chatId . '@s.whatsapp.net'
                        : $chatId;

                    try {
                        $client->sendText($jid, $message);
                        $sent++;
                    } catch (Throwable $e) {
                        // Ignore individual send failures and continue
                        // log_wawp_error("Failed to send to {$jid}: " . $e->getMessage());
                        continue;
                    }
                }
            }

            $info    = "Message sent to {$sent} customers.";
            $message = ''; // clear textarea after successful send
        } catch (Throwable $e) {
            // log_wawp_error('Broadcast failed: ' . $e->getMessage());
            $error = 'An error occurred while sending notifications. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Notify Customers</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            padding: 20px;
            background: #f5f5f5;
        }
        .box {
            background: #ffffff;
            padding: 20px;
            border-radius: 8px;
            max-width: 600px;
            margin: 0 auto;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        }
        h2 {
            margin-top: 0;
        }
        textarea {
            width: 100%;
            height: 150px;
            padding: 10px;
            font-size: 14px;
            border-radius: 6px;
            border: 1px solid #d1d5db;
            box-sizing: border-box;
            resize: vertical;
        }
        button {
            padding: 10px 16px;
            background: #f97316;
            color: #ffffff;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
        }
        button:hover {
            background: #ea580c;
        }
        .msg {
            margin-top: 10px;
            font-size: 14px;
            padding: 8px 10px;
            border-radius: 4px;
        }
        .msg.error {
            color: #b91c1c;
            background: #fee2e2;
            border: 1px solid #fecaca;
        }
        .msg.info {
            color: #15803d;
            background: #dcfce7;
            border: 1px solid #bbf7d0;
        }
        .hint {
            margin-top: 10px;
            font-size: 12px;
            color: #6b7280;
        }
        a {
            color: #2563eb;
            text-decoration: none;
        }
        a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<div class="box">
    <h2>Notify Customers</h2>
    <p>Send a WhatsApp broadcast message to all customers who have placed orders.</p>

    <?php if ($error): ?>
        <div class="msg error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($info): ?>
        <div class="msg info"><?= htmlspecialchars($info, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="post">
        <textarea
            name="message"
            placeholder="Type your broadcast message here..."
        ><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></textarea>
        <br><br>
        <button type="submit">Send Notification</button>
    </form>

    <p class="hint">
        This uses the WAWP API and may take some time if there are many customers.
    </p>
    <p class="hint">
        <a href="indexad.php">← Back to dashboard</a>
    </p>
</div>
</body>
</html>
