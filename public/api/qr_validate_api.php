<?php
require __DIR__ . '/../../config.php';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-App-API-Key');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

// Validate embedded API key from USER_APP
$apiKey = $_SERVER['HTTP_X_APP_API_KEY'] ?? '';
if (empty($apiKey)) {
    http_response_code(401);
    echo json_encode(['error' => 'missing_api_key'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = db();

// Validate API key
$keyHash = hash('sha256', $apiKey);
$keyStmt = $pdo->prepare("
    SELECT id FROM app_api_keys
    WHERE key_hash = :hash AND is_active = 1 AND purpose = 'check_in'
");
$keyStmt->execute([':hash' => $keyHash]);
if (!$keyStmt->fetch()) {
    http_response_code(401);
    echo json_encode(['error' => 'invalid_api_key'], JSON_UNESCAPED_UNICODE);
    exit;
}

date_default_timezone_set('Asia/Tokyo');

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    exit;
}

// Parse JSON input
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

$code = $data['code'] ?? null;
$nfcId = $data['nfc_id'] ?? null;
$mode = $data['mode'] ?? null;

// Validate required fields
if (!$code || !$nfcId || !$mode) {
    http_response_code(400);
    echo json_encode(['error' => 'missing_required_fields', 'required' => ['code', 'nfc_id', 'mode']], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($mode !== 'in' && $mode !== 'out') {
    http_response_code(400);
    echo json_encode(['error' => 'mode must be "in" or "out"'], JSON_UNESCAPED_UNICODE);
    exit;
}

// 1. Validate QR code
$qrStmt = $pdo->prepare(
    "SELECT id, client_id, expires_at, used_count
     FROM qr_codes
     WHERE code = :code LIMIT 1"
);
$qrStmt->execute([':code' => $code]);
$qrCode = $qrStmt->fetch();

if (!$qrCode) {
    http_response_code(404);
    echo json_encode(['error' => 'qr_code_not_found'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Check if expired
if (strtotime($qrCode['expires_at']) < time()) {
    http_response_code(401);
    echo json_encode([
        'error' => 'qr_code_expired',
        'expired_at' => $qrCode['expires_at']
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$qrClientId = (int)$qrCode['client_id'];
$qrCodeId = (int)$qrCode['id'];

// 2. Look up user by NFC ID (including overnight shift capability and provision code)
$userStmt = $pdo->prepare("
    SELECT id, username, email, client_id, can_work_overnight, nfc_access, qr_access, qr_provision_code
    FROM users WHERE nfc_id = :nfc LIMIT 1
");
$userStmt->execute([':nfc' => $nfcId]);
$user = $userStmt->fetch();

if (!$user) {
    http_response_code(404);
    echo json_encode(['error' => 'user_not_found'], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int)$user['id'];
$userAssignedClientId = $user['client_id'] ? (int)$user['client_id'] : null;
$canWorkOvernight = (bool)$user['can_work_overnight'];

// 2.5. Validate provision code from USER_APP
$provisionCode = $data['qr_provision_code'] ?? '';

if (empty($provisionCode) || $provisionCode !== $user['qr_provision_code']) {
    http_response_code(403);
    echo json_encode([
        'error' => 'invalid_provision_code',
        'message' => 'QRコードが無効です。QRコードを再スキャンしてセットアップしてください。'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2.6. Check QR access is enabled
if (!$user['qr_access']) {
    http_response_code(403);
    echo json_encode([
        'error' => 'qr_access_disabled',
        'message' => 'QRコードアクセスが無効化されています。管理者に連絡してください。'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 3. Verify user belongs to same client as the QR code (multi-tenant security)
// Note: Some users might be admin users with null client_id - they can use any terminal
if ($userAssignedClientId !== null && $userAssignedClientId !== $qrClientId) {
    http_response_code(403);
    echo json_encode([
        'error' => 'client_mismatch',
        'message' => 'User does not belong to this terminal\'s client'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 4. Process attendance (similar logic to attendance_api.php)
$today = date('Y-m-d');

try {
    if ($mode === 'in') {
        // Check for any open attendance
        $openStmt = $pdo->prepare(
            "SELECT id, check_date, check_in
             FROM attendance
             WHERE user_id = :u AND check_out IS NULL
             ORDER BY check_date DESC, id DESC
             LIMIT 1"
        );
        $openStmt->execute([':u' => $userId]);
        $openRow = $openStmt->fetch();

        if ($openRow) {
            $openDate = $openRow['check_date'];
            $openId = (int)$openRow['id'];

            // Check if open record is from a different day
            if ($openDate !== $today) {
                if ($canWorkOvernight) {
                    // Overnight worker with open shift from previous day
                    // Allow this - they'll check out later (could be today or another day)
                    // Mark as overnight_pending
                    $pdo->prepare("UPDATE attendance SET check_out_status = 'overnight_pending' WHERE id = :id")
                        ->execute([':id' => $openId]);

                    // For overnight workers, we still require them to check out first
                    // This prevents multiple open shifts
                    echo json_encode([
                        'status' => 'requires_checkout_first',
                        'message' => "前回の入室（{$openDate}）が未処理です。先に「退室」を実行してください。",
                        'open' => [
                            'id' => $openId,
                            'check_date' => $openDate,
                            'check_in' => $openRow['check_in'],
                            'is_overnight' => true
                        ]
                    ], JSON_UNESCAPED_UNICODE);
                    exit;
                } else {
                    // Non-overnight worker with missed checkout from previous day
                    // Auto-close the old record and send notifications
                    $pdo->prepare("UPDATE attendance SET check_out_status = 'missed' WHERE id = :id")
                        ->execute([':id' => $openId]);

                    // Get client email for notifications
                    $clientEmail = null;
                    if ($userAssignedClientId) {
                        $clientStmt = $pdo->prepare("SELECT login_email, name FROM clients WHERE id = :cid LIMIT 1");
                        $clientStmt->execute([':cid' => $userAssignedClientId]);
                        $clientData = $clientStmt->fetch();
                        $clientEmail = $clientData['login_email'] ?? null;
                        $clientName = $clientData['name'] ?? 'Management';
                    }

                    // Send email to user
                    if (!empty($user['email'])) {
                        sendMail(
                            $user['email'],
                            "【NFC出席】退室記録漏れ: {$openDate}",
                            "<p>{$user['username']} さん、</p>
                             <p><strong>{$openDate}</strong> の退室記録が見つかりませんでした。</p>
                             <p>管理者に連絡して、正しい退室時間を報告してください。</p>"
                        );
                    }

                    // Send email to management
                    if ($clientEmail) {
                        sendMail(
                            $clientEmail,
                            "【NFC出席】退室記録漏れ - {$user['username']}",
                            "<p>ユーザー <strong>{$user['username']}</strong> が {$openDate} の退室記録を忘れました。</p>
                             <p>本人に確認の上、出退勤管理画面から手動で退室時間を編集してください。</p>
                             <p>該当レコードID: {$openId}</p>"
                        );
                    }

                    // Allow new check-in to proceed (don't exit here)
                }
            } else {
                // Open record is from TODAY - block check-in
                echo json_encode([
                    'status' => 'requires_checkout_first',
                    'message' => '本日の退室が未処理です。先に「退室」を実行してください。',
                    'open' => [
                        'id' => $openId,
                        'check_date' => $openDate,
                        'check_in' => $openRow['check_in'],
                    ]
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        // Create today's check-in row with QR scan method
        $insertStmt = $pdo->prepare(
            "INSERT IGNORE INTO attendance (user_id, check_date, check_in, check_method)
             VALUES (:u, :d, NOW(), 'qr_scan')"
        );
        $insertStmt->execute([':u' => $userId, ':d' => $today]);

        if ($insertStmt->rowCount() === 1) {
            $time = date('H:i');

            // Increment QR code usage count
            $pdo->prepare("UPDATE qr_codes SET used_count = used_count + 1 WHERE id = :id")
                ->execute([':id' => $qrCodeId]);

            // Send email
            if (!empty($user['email'])) {
                sendMail(
                    $user['email'],
                    "【NFC出席】入室: {$user['username']} {$time}",
                    "<p>{$user['username']} さんが <strong>{$time}</strong> に入室しました。</p><p>日付: {$today}</p><p>方法: QRコードスキャン</p>"
                );
            }

            echo json_encode([
                'status' => 'check_in',
                'user' => $user['username'],
                'date' => $today,
                'time' => $time,
                'method' => 'qr_scan'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Already checked in today
        echo json_encode([
            'status' => 'already_checked_in_today',
            'user' => $user['username'],
            'date' => $today
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // mode === 'out'
    // Close the most recent open record
    $selectStmt = $pdo->prepare(
        "SELECT id, check_date, check_in
         FROM attendance
         WHERE user_id = :u AND check_out IS NULL
         ORDER BY check_date DESC, id DESC
         LIMIT 1"
    );
    $selectStmt->execute([':u' => $userId]);
    $row = $selectStmt->fetch();

    if (!$row) {
        echo json_encode([
            'status' => 'no_open_record',
            'user' => $user['username']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Update checkout time and mark as completed
    $updateStmt = $pdo->prepare("UPDATE attendance SET check_out = NOW(), check_out_status = 'completed' WHERE id = :id");
    $updateStmt->execute([':id' => (int)$row['id']]);

    if ($updateStmt->rowCount() === 1) {
        $time = date('H:i');

        // Increment QR code usage count
        $pdo->prepare("UPDATE qr_codes SET used_count = used_count + 1 WHERE id = :id")
            ->execute([':id' => $qrCodeId]);

        // Send email
        if (!empty($user['email'])) {
            sendMail(
                $user['email'],
                "【NFC出席】退室: {$user['username']} {$time}",
                "<p>{$user['username']} さんが <strong>{$time}</strong> に退室しました。</p><p>日付: {$row['check_date']}</p><p>方法: QRコードスキャン</p>"
            );
        }

        echo json_encode([
            'status' => 'check_out',
            'user' => $user['username'],
            'date' => $row['check_date'],
            'closed_at' => $time,
            'method' => 'qr_scan'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['status' => 'no_change'], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'database_error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    error_log("QR Validate Error: " . $e->getMessage());
}
