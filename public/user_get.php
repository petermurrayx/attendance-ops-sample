<?php
require __DIR__ . '/client_auth.php';
require_any_login();

header('Content-Type: application/json');

$pdo = db();
$userId = $_GET['id'] ?? '';

if (!$userId || !ctype_digit($userId)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid user ID']);
    exit;
}

// Build query with client scoping
$sql = "SELECT u.id, u.username, u.email, u.nfc_id, u.client_id, u.nfc_settings, u.can_work_overnight, u.nfc_access, u.qr_access, c.name AS client_name
        FROM users u
        LEFT JOIN clients c ON u.client_id = c.id
        WHERE u.id = :id";

$params = [':id' => (int)$userId];

// If client is logged in, enforce client_id scoping
if (is_client()) {
    $sql .= " AND u.client_id = :cid";
    $params[':cid'] = (int)current_client()['id'];
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$user = $stmt->fetch();

if (!$user) {
    http_response_code(404);
    echo json_encode(['error' => 'User not found']);
    exit;
}

echo json_encode($user);
