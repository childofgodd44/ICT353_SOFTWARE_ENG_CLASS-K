<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/sms_gateway.php';

$pdo = get_pdo();
$action = $_GET['action'] ?? 'items';

function store_json(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'items' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query("SELECT * FROM store_items ORDER BY id ASC")->fetchAll();
    store_json($rows);
}

if ($action === 'order' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
    $itemId = (int)($body['item_id'] ?? 0);
    $name = trim((string)($body['customer_name'] ?? ''));
    $phone = trim((string)($body['phone'] ?? ''));
    $studentId = strtoupper(trim((string)($body['student_id'] ?? '')));
    $method = (string)($body['payment_method'] ?? 'MTN MoMo');

    if ($itemId <= 0 || $name === '' || $phone === '') {
        store_json(['error' => 'Name, phone, and item are required.'], 400);
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT * FROM store_items WHERE id = ? FOR UPDATE");
        $stmt->execute([$itemId]);
        $item = $stmt->fetch();

        if (!$item || !(int)$item['is_active'] || (int)$item['stock_qty'] <= 0) {
            $pdo->rollBack();
            store_json(['error' => 'Offer paused or out of stock.'], 409);
        }

        if ((int)$item['student_only'] === 1) {
            if ($studentId === '') {
                $pdo->rollBack();
                store_json(['error' => 'Student ID is required for the GH₵ 250 Student MiFi offer.'], 400);
            }
            $chk = $pdo->prepare("SELECT COUNT(*) FROM store_orders WHERE item_id = ? AND student_id = ?");
            $chk->execute([$itemId, $studentId]);
            if ((int)$chk->fetchColumn() >= (int)$item['max_per_customer']) {
                $pdo->rollBack();
                store_json(['error' => 'Offer regulation: limit of 1 Student MiFi per student reached.'], 409);
            }
        }

        $upd = $pdo->prepare("UPDATE store_items SET stock_qty = stock_qty - 1 WHERE id = ?");
        $upd->execute([$itemId]);

        $pickupCode = 'STR-' . random_int(1000, 9999);
        $ins = $pdo->prepare("
            INSERT INTO store_orders (pickup_code, item_id, customer_name, phone_encrypted, student_id, amount_ghs, payment_method)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([$pickupCode, $itemId, $name, xeron_encrypt($phone), $studentId ?: null, $item['price_ghs'], $method]);

        send_sms_token($pdo, $phone, $pickupCode, (float)$item['price_ghs']);
        $pdo->commit();

        store_json(['pickup_code' => $pickupCode, 'item_name' => $item['name'], 'amount_ghs' => $item['price_ghs']], 201);
    } catch (Throwable $e) {
        $pdo->rollBack();
        store_json(['error' => 'Could not complete store order.'], 500);
    }
}

store_json(['error' => 'Unknown store action'], 404);
