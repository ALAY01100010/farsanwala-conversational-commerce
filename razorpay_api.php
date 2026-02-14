<?php
declare(strict_types=1);

/**
 * razorpay_api.php - RAZORPAY API INTEGRATION
 */

require_once __DIR__ . '/config.php';

class RazorpayAPI
{
    private string $key;
    private string $secret;

    public function __construct(string $key, string $secret)
    {
        $this->key    = $key;
        $this->secret = $secret;
    }

    private function request(string $method, string $url, array $payload = []): array
    {
        $ch = curl_init();
        $opts = [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_USERPWD        => $this->key . ':' . $this->secret,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ];

        if (!empty($payload)) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
        }

        curl_setopt_array($ch, $opts);

        $response = curl_exec($ch);
        $code     = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($response === false) {
            throw new Exception("CURL ERROR: " . curl_error($ch));
        }

        $json = json_decode($response, true);
        if (!is_array($json)) {
            throw new Exception("Invalid Razorpay JSON (HTTP $code): $response");
        }

        return $json;
    }

    /* ---------------------------------------------------------
       CREATE RAZORPAY ORDER  (REQUIRED)
    --------------------------------------------------------- */
    public function createOrder(int $amountPaise, string $receipt): array
    {
        return $this->request("POST", "https://api.razorpay.com/v1/orders", [
            "amount"          => $amountPaise,
            "currency"        => "INR",
            "receipt"         => $receipt,
            "payment_capture" => 1
        ]);
    }

    /* ---------------------------------------------------------
       CREATE PAYMENT LINK + AUTO QR CODE  (A2 MODE)
    --------------------------------------------------------- */
    public function createPaymentLinkWithQR(string $chatId, float $amount, string $orderId, string $razorpayOrderId): array
    {
        $payload = [
            "amount"          => intval($amount * 100),
            "currency"        => "INR",
            "expire_by"       => time() + 3600, // link valid 1 hour
            "reference_id"    => $razorpayOrderId,
            "description"     => "Payment for order $orderId",

            "customer" => [
                "name"  => "WhatsApp User",
                "contact" => $chatId
            ],

            "notify" => [
                "sms"   => false,
                "email" => false
            ],

            "options" => [
                "payment" => [
                    "method" => ["upi"]
                ],
                "upi" => [
                    "qr" => true  // <<<<< VERY IMPORTANT
                ]
            ]
        ];

        return $this->request("POST", "https://api.razorpay.com/v1/payment_links", $payload);
    }
}
