<?php
require __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');
$auth = require_api_auth();               // ← validates Bearer and returns client_id/role
$clientId = $auth['client_id'];           // ← scope by this

header('Access-Control-Allow-Origin: *');

$pdo = db();

$nfc_id = $_GET['nfc_id'] ?? '';
if ($nfc_id === '') {
  http_response_code(400);
  echo json_encode(['error' => 'nfc_id required']);
  exit;
}

$sql = "
  SELECT u.id, u.username, u.email, u.nfc_id, u.client_id, c.name AS client_name,
         u.created_at, u.updated_at
  FROM users u
  LEFT JOIN clients c ON u.client_id = c.id
  WHERE u.nfc_id = :n LIMIT 1
";
$stmt = $pdo->prepare($sql);
$stmt->execute([':n' => $nfc_id]);
$user = $stmt->fetch();

if (!$user) {
  http_response_code(404);
  echo json_encode(['error' => 'not_found']);
  exit;
}

echo json_encode($user, JSON_UNESCAPED_UNICODE);
