<?php

require __DIR__ . '/../config.php';
require __DIR__ . '/client_auth.php';
require_any_login();

$pdo = db();
$userId = (int)($_POST['user_id'] ?? 0);
$date = trim($_POST['date'] ?? '');

if (!$userId || $date === '') {
  http_response_code(400);
  exit('Invalid input');
}

$dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $date);
if (!$dateObj) {
  http_response_code(400);
  exit('Invalid date');
}

if (is_client()) {
  $clientId = (int) current_client()['id'];
  $stmt = $pdo->prepare("SELECT id FROM users WHERE id = :uid AND client_id = :cid");
  $stmt->execute([':uid' => $userId, ':cid' => $clientId]);
  if (!$stmt->fetch()) {
    http_response_code(403);
    exit('Forbidden');
  }
}

$stmt = $pdo->prepare("DELETE FROM attendance WHERE user_id = :uid AND check_date = :dt");
$stmt->execute([':uid' => $userId, ':dt' => $dateObj->format('Y-m-d')]);

echo "✅ 削除しました";
