<?php
declare(strict_types=1);

/**
 * AES-256-GCM Authenticated Encryption for Stakeholder Data at Rest.
 * Set XERON_ENC_KEY in Apache/XAMPP environment variables in production.
 */
function xeron_enc_key(): string {
    $raw = getenv('XERON_ENC_KEY') ?: 'XERON-STAKEHOLDER-AES256-KEY-2026';
    return hash('sha256', $raw, true);
}

function xeron_encrypt(string $plaintext): string {
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', xeron_enc_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        throw new RuntimeException('Encryption failed.');
    }
    return base64_encode($iv . $tag . $cipher);
}

function xeron_decrypt(string $encoded): string {
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 28) {
        return '';
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', xeron_enc_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return $plain === false ? '' : $plain;
}
