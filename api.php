<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';

$pdo = get_pdo();
ensure_default_accounts($pdo);

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_body(): array {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '{}', true);
    return is_array($decoded) ? $decoded : [];
}

function get_bearer_session(PDO $pdo): ?array {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (stripos($auth, 'Bearer ') !== 0) {
        return null;
    }
    $token = trim(substr($auth, 7));
    if ($token === '') {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT s.token, s.role, s.expires_at, u.id AS user_id, u.username, u.customer_id
        FROM auth_sessions s
        JOIN users u ON u.id = s.user_id
        WHERE s.token = ? AND s.expires_at > NOW()
        LIMIT 1
    ");
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    return $row ?: null;
}

$action = $_GET['action'] ?? '';

if ($action === 'packages' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query("SELECT * FROM packages WHERE is_active = 1 ORDER BY price_ghs ASC")->fetchAll();
    json_response($rows);
}

if ($action === 'signup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = read_json_body();
    $fullName = trim((string)($body['full_name'] ?? ''));
    $phone = trim((string)($body['phone'] ?? ''));
    $device = trim((string)($body['device_label'] ?? 'Personal Device'));
    $username = trim((string)($body['username'] ?? ''));
    $password = (string)($body['password'] ?? '');

    if ($fullName === '' || $phone === '' || $username === '' || strlen($password) < 6) {
        json_response(['error' => 'Please complete all required fields (password min 6 chars).'], 400);
    }

    $check = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $check->execute([$username]);
    if ($check->fetch()) {
        json_response(['error' => 'Username is already taken.'], 409);
    }

    $pdo->beginTransaction();
    try {
        $custStmt = $pdo->prepare("SELECT id FROM customers WHERE phone = ? LIMIT 1");
        $custStmt->execute([$phone]);
        $cust = $custStmt->fetch();
        if ($cust) {
            $customerId = (int)$cust['id'];
        } else {
            $insCust = $pdo->prepare("INSERT INTO customers (full_name, phone, device_label) VALUES (?, ?, ?)");
            $insCust->execute([$fullName, $phone, $device]);
            $customerId = (int)$pdo->lastInsertId();
        }

        $insUser = $pdo->prepare("INSERT INTO users (username, password_hash, role, customer_id) VALUES (?, ?, 'user', ?)");
        $insUser->execute([$username, password_hash($password, PASSWORD_DEFAULT), $customerId]);
        $userId = (int)$pdo->lastInsertId();

        $token = bin2hex(random_bytes(32));
        $insSess = $pdo->prepare("INSERT INTO auth_sessions (token, user_id, role, expires_at) VALUES (?, ?, 'user', DATE_ADD(NOW(), INTERVAL 12 HOUR))");
        $insSess->execute([$token, $userId]);
        $pdo->commit();

        json_response([
            'token' => $token,
            'username' => $username,
            'role' => 'user',
            'customer_id' => $customerId
        ], 201);
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['error' => 'Registration failed.'], 500);
    }
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = read_json_body();
    $username = trim((string)($body['username'] ?? ''));
    $password = (string)($body['password'] ?? '');

    $stmt = $pdo->prepare("SELECT id, username, password_hash, role, customer_id FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_response(['error' => 'Invalid username or password.'], 401);
    }

    $token = bin2hex(random_bytes(32));
    $ins = $pdo->prepare("INSERT INTO auth_sessions (token, user_id, role, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 12 HOUR))");
    $ins->execute([$token, $user['id'], $user['role']]);

    json_response([
        'token' => $token,
        'username' => $user['username'],
        'role' => $user['role'],
        'customer_id' => $user['customer_id']
    ]);
}

if ($action === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (stripos($auth, 'Bearer ') === 0) {
        $token = trim(substr($auth, 7));
        $stmt = $pdo->prepare("DELETE FROM auth_sessions WHERE token = ?");
        $stmt->execute([$token]);
    }
    json_response(['status' => 'logged_out']);
}

if ($action === 'buy' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sess = get_bearer_session($pdo);
    if (!$sess) {
        json_response(['error' => 'Sign in required before buying a Wi-Fi pass.'], 401);
    }

    $body = read_json_body();
    $packageId = (int)($body['package_id'] ?? 0);
    $method = (string)($body['payment_method'] ?? 'MTN MoMo');
    $customerId = (int)($sess['customer_id'] ?? ($body['customer_id'] ?? 0));

    $pkgStmt = $pdo->prepare("SELECT * FROM packages WHERE id = ? AND is_active = 1 LIMIT 1");
    $pkgStmt->execute([$packageId]);
    $pkg = $pkgStmt->fetch();
    if (!$pkg || $customerId <= 0) {
        json_response(['error' => 'Invalid package or customer profile.'], 400);
    }

    $code = 'XRN-' . random_int(1000, 9999) . '-' . chr(random_int(65, 90)) . chr(random_int(65, 90));
    $ref = 'TXN-' . date('ymd') . '-' . random_int(1000, 9999);

    $pdo->beginTransaction();
    try {
        $vStmt = $pdo->prepare("
            INSERT INTO vouchers (voucher_code, package_id, customer_id, status, data_used_mb, issued_at, activated_at, expires_at)
            VALUES (?, ?, ?, 'active', 0, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL ? HOUR))
        ");
        $vStmt->execute([$code, $packageId, $customerId, (int)$pkg['duration_hours']]);
        $voucherId = (int)$pdo->lastInsertId();

        $pStmt = $pdo->prepare("INSERT INTO payments (voucher_id, customer_id, amount_ghs, method, reference) VALUES (?, ?, ?, ?, ?)");
        $pStmt->execute([$voucherId, $customerId, $pkg['price_ghs'], $method, $ref]);
        $pdo->commit();

        json_response([
            'voucher_code' => $code,
            'package_name' => $pkg['name'],
            'amount_ghs' => $pkg['price_ghs'],
            'payment_reference' => $ref
        ], 201);
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['error' => 'Payment processing failed.'], 500);
    }
}

if ($action === 'track_usage' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sess = get_bearer_session($pdo);
    if (!$sess) {
        json_response(['error' => 'Authentication required.'], 401);
    }
    $body = read_json_body();
    $voucherId = (int)($body['voucher_id'] ?? 0);
    $mbDown = max(0.0, (float)($body['mb_down'] ?? 0));
    $mbUp = max(0.0, (float)($body['mb_up'] ?? 0));

    $vStmt = $pdo->prepare("SELECT v.id, v.data_used_mb, p.data_cap_mb FROM vouchers v JOIN packages p ON p.id = v.package_id WHERE v.id = ? LIMIT 1");
    $vStmt->execute([$voucherId]);
    $v = $vStmt->fetch();
    if (!$v) {
        json_response(['error' => 'Voucher not found.'], 404);
    }

    $newUsed = (float)$v['data_used_mb'] + $mbDown + $mbUp;
    $status = 'active';
    if ($v['data_cap_mb'] !== null && $newUsed >= (float)$v['data_cap_mb']) {
        $newUsed = (float)$v['data_cap_mb'];
        $status = 'exhausted';
    }

    $upd = $pdo->prepare("UPDATE vouchers SET data_used_mb = ?, status = ? WHERE id = ?");
    $upd->execute([$newUsed, $status, $voucherId]);

    $log = $pdo->prepare("INSERT INTO usage_logs (voucher_id, log_date, mb_downloaded, mb_uploaded, session_minutes) VALUES (?, CURDATE(), ?, ?, 15)");
    $log->execute([$voucherId, $mbDown, $mbUp]);

    json_response(['voucher_id' => $voucherId, 'data_used_mb' => $newUsed, 'status' => $status]);
}

if ($action === 'records' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $sess = get_bearer_session($pdo);
    if (!$sess || $sess['role'] !== 'admin') {
        json_response(['error' => 'Only administrators can access full database records.'], 403);
    }
    $rows = $pdo->query("SELECT * FROM customer_report_view ORDER BY paid_at DESC")->fetchAll();
    json_response($rows);
}

// Password Reset Endpoint (appended for customer self-service)
if (($action ?? '') === 'reset_password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = read_json_body();
    $username = trim((string)($body['username'] ?? ''));
    $phone = trim((string)($body['phone'] ?? ''));
    $newPass = (string)($body['new_password'] ?? '');
    if ($username === '' || $phone === '' || strlen($newPass) < 6) {
        json_response(['error' => 'Username, phone, and a password of at least 6 characters are required.'], 400);
    }
    $stmt = $pdo->prepare("
        SELECT u.id FROM users u
        JOIN customers c ON c.id = u.customer_id
        WHERE u.username = ? AND c.phone = ? AND u.role = 'user'
        LIMIT 1
    ");
    $stmt->execute([$username, $phone]);
    $u = $stmt->fetch();
    if (!$u) {
        json_response(['error' => 'Account not found for that username and phone.'], 404);
    }
    $upd = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
    $upd->execute([password_hash($newPass, PASSWORD_DEFAULT), $u['id']]);
    json_response(['status' => 'password_updated']);
}


json_response(['error' => 'Unknown endpoint'], 404);
