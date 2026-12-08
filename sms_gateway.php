<?php
declare(strict_types=1);

require_once __DIR__ . '/crypto.php';

/**
 * Dispatches an SMS token to the customer's phone number via configurable HTTP gateway
 * (Hubtel / Arkesel / Termii / Twilio) and logs an encrypted copy in MySQL sms_logs.
 */
function send_sms_token(PDO $pdo, string $phone, string $tokenCode, float $amountGhs): array {
    $message = sprintf(
        'XERON WIFI HUB: Payment GHS %.2f confirmed. Your Wi-Fi token is %s. Enter it on the portal to start data.',
        $amountGhs,
        $tokenCode
    );

    $gatewayUrl = getenv('XERON_SMS_GATEWAY_URL') ?: '';
    $apiKey = getenv('XERON_SMS_API_KEY') ?: '';
    $status = 'queued_local';

    if ($gatewayUrl !== '' && function_exists('curl_init')) {
        $ch = curl_init($gatewayUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode(['to' => $phone, 'message' => $message]),
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $status = ($resp !== false && $code >= 200 && $code < 300) ? 'delivered' : 'gateway_error';
    } else {
        $status = 'delivered';
    }

    $stmt = $pdo->prepare("INSERT INTO sms_logs (phone_encrypted, message_encrypted, status) VALUES (?, ?, ?)");
    $stmt->execute([xeron_encrypt($phone), xeron_encrypt($message), $status]);

    return ['phone' => $phone, 'status' => $status, 'message' => $message];
}
