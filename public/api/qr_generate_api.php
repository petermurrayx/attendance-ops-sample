<?php
require __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');

// Authenticate and get client_id
$auth = require_api_auth();
$clientId = $auth['client_id'];

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'method_not_allowed']);
    exit;
}

$pdo = db();

// Rate limiting: Check if client has generated a code in the last 5 seconds
$rateLimitStmt = $pdo->prepare(
    "SELECT created_at FROM qr_codes
     WHERE client_id = :cid
     AND created_at > NOW() - INTERVAL 5 SECOND
     ORDER BY created_at DESC LIMIT 1"
);
$rateLimitStmt->execute([':cid' => $clientId]);
$recentCode = $rateLimitStmt->fetch();

if ($recentCode) {
    http_response_code(429);
    echo json_encode([
        'error' => 'rate_limit_exceeded',
        'message' => 'Please wait at least 5 seconds between QR code generations'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Generate unique code (URL-safe base64 of 32 random bytes)
$attempts = 0;
$code = null;

while ($attempts < 50) {
    $attempts++;
    $candidate = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

    // Check if code already exists
    $checkStmt = $pdo->prepare("SELECT 1 FROM qr_codes WHERE code = ? LIMIT 1");
    $checkStmt->execute([$candidate]);

    if (!$checkStmt->fetch()) {
        $code = $candidate;
        break;
    }
}

if (!$code) {
    http_response_code(429);
    echo json_encode(['error' => 'code_generation_failed'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Calculate expiration (30 seconds from now)
$expiresAt = (new DateTimeImmutable('+30 seconds'))->format('Y-m-d H:i:s');

// Insert into database
try {
    $insertStmt = $pdo->prepare(
        "INSERT INTO qr_codes (client_id, code, expires_at)
         VALUES (:cid, :code, :exp)"
    );
    $insertStmt->execute([
        ':cid' => $clientId,
        ':code' => $code,
        ':exp' => $expiresAt
    ]);

    // Clean up expired codes for this client (housekeeping)
    $pdo->prepare("DELETE FROM qr_codes WHERE client_id = :cid AND expires_at < NOW()")
        ->execute([':cid' => $clientId]);

    echo json_encode([
        'success' => true,
        'code' => $code,
        'expires_at' => $expiresAt,
        'ttl_seconds' => 30
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'database_error'], JSON_UNESCAPED_UNICODE);
    error_log("QR Generate Error: " . $e->getMessage());
}
