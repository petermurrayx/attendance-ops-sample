<?php
require __DIR__ . '/client_auth.php';
require_client_login();

$pdo = db();
$userId = $_POST['id'] ?? '';

if (!ctype_digit($userId)) {
    http_response_code(400);
    exit('❌ Invalid user ID');
}

// If client is logged in, ensure user belongs to their company
$sql = "SELECT id, username, email, client_id FROM users WHERE id = ?";
$params = [(int)$userId];

if (is_client()) {
    $clientId = (int)current_client()['id'];
    $sql .= " AND client_id = ?";
    $params[] = $clientId;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$user = $stmt->fetch();

if (!$user) {
    http_response_code(404);
    exit('❌ ユーザーが見つかりません');
}

try {
    // Generate new codes
    $newQrCode = 'QR_' . strtoupper(bin2hex(random_bytes(16)));
    $newNfcCode = 'NFC' . str_pad(rand(100000, 999999), 6, '0', STR_PAD_LEFT) . chr(rand(65, 90));

    // Update user
    $updateStmt = $pdo->prepare("
        UPDATE users
        SET qr_provision_code = ?, nfc_id = ?
        WHERE id = ?
    ");
    $updateStmt->execute([$newQrCode, $newNfcCode, (int)$userId]);

    // Log the regeneration
    $clientId = is_client() ? (int)current_client()['id'] : null;
    $pdo->prepare("
        INSERT INTO user_edit_audit (user_id, edited_by_client_id, field_changed, new_value, ip_address, user_agent)
        VALUES (?, ?, 'provision_codes_regenerated', ?, ?, ?)
    ")->execute([
        (int)$userId,
        $clientId,
        "QR: {$newQrCode}, NFC: {$newNfcCode}",
        $_SERVER['REMOTE_ADDR'] ?? null,
        $_SERVER['HTTP_USER_AGENT'] ?? null
    ]);

    // Send notification emails
    if (!empty($user['email'])) {
        sendMail(
            $user['email'],
            "【NFC出席】QR/NFCコード再生成通知",
            "<p>{$user['username']} さん、</p>
             <p>あなたのQRコードとNFCカードが再生成されました。</p>
             <p><strong>既存のQRアプリとNFCカードは使用できなくなりました。</strong></p>
             <p>管理者から新しいQRコードまたはNFCカードを受け取ってください。</p>
             <p>再生成日時: " . date('Y-m-d H:i') . "</p>"
        );
    }

    // Email to client
    if ($user['client_id']) {
        $clientStmt = $pdo->prepare("SELECT login_email FROM clients WHERE id = ?");
        $clientStmt->execute([$user['client_id']]);
        $clientData = $clientStmt->fetch();

        if ($clientData && !empty($clientData['login_email'])) {
            sendMail(
                $clientData['login_email'],
                "【NFC出席】コード再生成 - {$user['username']}",
                "<p><strong>{$user['username']}</strong> のQR/NFCコードを再生成しました。</p>
                 <p>新しいNFC ID: {$newNfcCode}</p>
                 <p>再生成日時: " . date('Y-m-d H:i') . "</p>"
            );
        }
    }

    echo "✅ QR/NFCコードを再生成しました\n新しいNFC ID: {$newNfcCode}";

} catch (PDOException $e) {
    http_response_code(500);
    exit('❌ 再生成に失敗しました: ' . $e->getMessage());
}
