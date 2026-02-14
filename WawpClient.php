<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

class WawpClient
{
    private string $instanceId;
    private string $accessToken;
    // Base URL for the API
    private string $baseUrl = 'https://wawp.net/wp-json/awp/v1';

    public function __construct() {
        $this->instanceId  = defined('WAWP_INSTANCE_ID') ? WAWP_INSTANCE_ID : '';
        $this->accessToken = defined('WAWP_ACCESS_TOKEN') ? WAWP_ACCESS_TOKEN : '';
    }

    /**
     * Core Request Handler
     * Moves ALL data into the URL Query String to match your working Login/cURL logic.
     */
    private function request(string $endpoint, array $params): array {
        // 1. Merge Credentials into the params
        $params['instance_id']  = $this->instanceId;
        $params['access_token'] = $this->accessToken;

        // 2. Build the Full URL with Query Parameters
        // http_build_query automatically handles encoding (spaces -> %20, etc.)
        // and nested arrays like file[url]
        $fullUrl = $this->baseUrl . $endpoint . '?' . http_build_query($params);

        // 3. Execute cURL
        $ch = curl_init($fullUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,  // Method is POST
            CURLOPT_RETURNTRANSFER => true,  // Return response as string
            CURLOPT_SSL_VERIFYPEER => false, // Disable SSL for test compatibility
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_POSTFIELDS     => ''     // Body is empty, data is in URL
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            error_log("WAWP cURL Error: " . $err);
            return ['status' => 'error', 'message' => $err];
        }

        return json_decode($response, true) ?? [];
    }

    /**
     * Helper: Clean phone number
     */
    private function formatPhone($phone) {
        // Remove non-digits
        $p = preg_replace('/\D/', '', (string)$phone);
        
        // Add 91 if length is 10
        if (strlen($p) === 10) {
            $p = '91' . $p;
        }
        
        return $p;
    }

    // --- PUBLIC METHODS ---

    /**
     * Send Text Message
     * Uses endpoint: /send (Matches your login.php)
     */
    public function sendText($phone, $message): array {
        return $this->request('/send', [
            'chatId'  => $this->formatPhone($phone),
            'message' => $message
        ]);
    }

    /**
     * Send Image
     * Uses endpoint: /sendImage (Matches your cURL example)
     */
    public function sendImage($phone, $imageUrl, $caption = ''): array {
        return $this->request('/sendImage', [
            'chatId'  => $this->formatPhone($phone),
            'caption' => $caption,
            'file'    => [
                'url'      => $imageUrl,
                'filename' => 'image.jpg',
                'mimetype' => 'image/jpeg'
            ]
        ]);
    }

    /**
     * Send Document/PDF
     * Uses endpoint: /sendFile (Matches your cURL example)
     */
    public function sendFile($phone, $fileUrl, $filename = 'document.pdf', $caption = ''): array {
        return $this->request('/sendFile', [
            'chatId'  => $this->formatPhone($phone),
            'caption' => $caption,
            'file'    => [
                'url'      => $fileUrl,
                'filename' => $filename,
                'mimetype' => 'application/pdf'
            ]
        ]);
    }
}
?>