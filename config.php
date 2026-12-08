<?php
declare(strict_types=1);

$DB_HOST = getenv('XERON_DB_HOST') ?: '127.0.0.1';
$DB_PORT = getenv('XERON_DB_PORT') ?: '3306';
$DB_NAME = getenv('XERON_DB_NAME') ?: 'xeron_wifi_hub';
$DB_USER = getenv('XERON_DB_USER') ?: 'root';
$DB_PASS = getenv('XERON_DB_PASS') ?: '';

function get_pdo(): PDO {
    global $DB_HOST, $DB_PORT, $DB_NAME, $DB_USER, $DB_PASS;
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME};charset=utf8mb4";
        $pdo = new PDO($dsn, $DB_USER, $DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function ensure_default_accounts(PDO $pdo): void {
    $count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, role, customer_id) VALUES (?, ?, ?, ?)");
        $stmt->execute(['admin', password_hash('XeronAdmin!2026', PASSWORD_DEFAULT), 'admin', null]);
        $stmt->execute(['kwame', password_hash('KwameUser!2026', PASSWORD_DEFAULT), 'user', 1]);
    }
}
