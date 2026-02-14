<?php
// razorpay_webhook.php — Handles Razorpay Webhooks for Payment Link Paid Events
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

/* -------------------------
   SIMPLE FILE LOGGER
------------------------- */
function writeLog(string $text): void {
    $file = __DIR__ . '/webhook_logs.txt';
    $time = date('Y-m-d H:i:s');
    file_put_contents($file, "[$time] $text\n", FILE_APPEND);
}

writeLog("=== Razorpay Webhook Triggered ===");

try {
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/db.php';
    require_once __DIR__ . '/WawpClient.php';
    require_once __DIR__ . '/invoice_helper.php';

    /* -------------------------
       1. READ RAW PAYLOAD
    ------------------------- */
    $payload   = file_get_contents('php://input');
    $signature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';

    if (!$payload || !$signature) {
        writeLog("❌ Missing payload or signature");
        http_response_code(400);
        exit;
    }

    /* -------------------------
       2. VERIFY SIGNATURE
    ------------------------- */
    $expected = hash_hmac('sha256', $payload, RAZORPAY_WEBHOOK_SECRET);
    if (!hash_equals($expected, $signature)) {
        writeLog("❌ Signature mismatch");
        http_response_code(400);
        exit;
    }

    $data  = json_decode($payload, true);
    $event = $data['event'] ?? 'unknown';

    writeLog("Event: {$event}");

    /* -------------------------
       3. HANDLE PAYMENT LINK PAID
    ------------------------- */
    if ($event === 'payment_link.paid') {

        $plEntity   = $data['payload']['payment_link']['entity'] ?? [];
        $shortUrl   = $plEntity['short_url'] ?? '';
        $paymentEnt = $data['payload']['payment']['entity'] ?? [];

        $paymentId  = $paymentEnt['id'] ?? null;

        if (!$shortUrl) {
            writeLog("❌ Missing payment link URL");
            http_response_code(200);
            exit;
        }

        $pdo = get_pdo();

        /* -------------------------
           4. FIND ORDER
        ------------------------- */
        $stmt = $pdo->prepare(
            "SELECT * FROM orders 
             WHERE razorpay_payment_link = :link 
             LIMIT 1"
        );
        $stmt->execute([':link' => $shortUrl]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            writeLog("❌ No order found for link: {$shortUrl}");
            http_response_code(200);
            exit;
        }

        writeLog("Order Found: ID {$order['id']} | Status {$order['payment_status']}");

        /* -------------------------
           5. IDPOTENCY CHECK
        ------------------------- */
        if ($order['payment_status'] === 'paid') {
            writeLog("ℹ️ Order already paid, skipping");
            http_response_code(200);
            exit;
        }

        /* -------------------------
           6. UPDATE ORDER (NO updated_at)
        ------------------------- */
        $update = $pdo->prepare(
            "UPDATE orders SET 
                payment_status = 'paid',
                order_status   = 'accepted',
                payment_id     = :pid,
                paid_at        = NOW()
             WHERE id = :id"
        );
        $update->execute([
            ':pid' => $paymentId,
            ':id'  => $order['id']
        ]);

        writeLog("✅ Order marked as PAID");

        /* -------------------------
           7. GENERATE INVOICE
        ------------------------- */
        $invoiceUrl = generateInvoiceImage($order);
        writeLog("Invoice Generated: {$invoiceUrl}");

        /* -------------------------
           8. SEND WHATSAPP MESSAGE
        ------------------------- */
        $client = new WawpClient();

        $text = "🎉 *Payment Received Successfully!*\n\n"
              . "Order *#{$order['order_code']}* is confirmed.\n"
              . "🧾 Invoice attached below.";

        $client->sendText($order['chat_id'], $text);
        $client->sendImage(
            $order['chat_id'],
            $invoiceUrl,
            "Invoice #{$order['order_code']}"
        );

        writeLog("📤 WhatsApp message + invoice sent");
    }

    http_response_code(200);
    echo "OK";

} catch (Throwable $e) {
    writeLog("🔥 FATAL ERROR: " . $e->getMessage());
    http_response_code(500);
}
