<?php
/**
 * QR Provision API
 * Generates QR provision codes for USER_APP setup
 * Uses Bearer token authentication (CLIENT_APP login)
 */

require __DIR__ . '/api_auth.php';

header('Content-Type: application/json; charset=utf-8');
$pdo = db();
date_default_timezone_set('Asia/Tokyo');

// Validate Bearer token from CLIENT_APP
$auth = require_api_auth();
$clientId = $auth['client_id'];

// Parse request
$data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$nfcId = $data['nfc_id'] ?? '';

if (empty($nfcId)) {
    http_response_code(400);
    echo json_encode(['error' => 'nfc_id_required', 'message' => 'NFC ID is required']);
    exit;
}

// Get user by NFC ID (scoped to authenticated client)
$sql = "SELECT id, username, email, nfc_id, client_id, can_work_overnight, qr_access, nfc_access
        FROM users WHERE nfc_id = :nfc AND client_id = :cid LIMIT 1";
$params = [':nfc' => $nfcId, ':cid' => $clientId];

$userStmt = $pdo->prepare($sql);
$userStmt->execute($params);
$user = $userStmt->fetch();

if (!$user) {
    http_response_code(404);
    echo json_encode(['error' => 'user_not_found', 'message' => 'User not found or access denied']);
    exit;
}

// Check if QR access is enabled
if (!$user['qr_access']) {
    http_response_code(403);
    echo json_encode([
        'error' => 'qr_access_disabled',
        'message' => 'QRコードアクセスが無効化されています。管理者に連絡してください。'
    ]);
    exit;
}

// Generate new QR provision code
$qrProvisionCode = 'QR_' . strtoupper(bin2hex(random_bytes(16)));

try {
    // Update user with new provision code
    $updateStmt = $pdo->prepare("
        UPDATE users
        SET qr_provision_code = ?
        WHERE id = ?
    ");
    $updateStmt->execute([$qrProvisionCode, $user['id']]);

    // Log the provision code generation
    $pdo->prepare("
        INSERT INTO user_edit_audit (user_id, edited_by_client_id, field_changed, new_value, ip_address, user_agent)
        VALUES (?, ?, 'qr_provision_code_generated', ?, ?, ?)
    ")->execute([
        $user['id'],
        $clientId,
        $qrProvisionCode,
        $_SERVER['REMOTE_ADDR'] ?? null,
        $_SERVER['HTTP_USER_AGENT'] ?? null
    ]);

    // Get client name
    $clientName = null;
    if ($user['client_id']) {
        $clientStmt = $pdo->prepare("SELECT name FROM clients WHERE id = ?");
        $clientStmt->execute([$user['client_id']]);
        $clientData = $clientStmt->fetch();
        $clientName = $clientData['name'] ?? null;
    }

    // Return user data for QR code
    echo json_encode([
        'success' => true,
        'user' => [
            'nfc_id' => $user['nfc_id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'client_id' => $user['client_id'],
            'client_name' => $clientName,
            'qr_provision_code' => $qrProvisionCode,
            'can_work_overnight' => (bool)$user['can_work_overnight']
        ]
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'database_error', 'message' => 'Failed to generate provision code']);
    error_log("QR Provision Error: " . $e->getMessage());
}
