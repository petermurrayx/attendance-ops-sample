<?php
require __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

$pdo = db();
$user_id = (int)($_GET['user_id'] ?? 0);
$date    = $_GET['date'] ?? null;

if (!$user_id || !$date) {
  http_response_code(400);
  echo json_encode(['error' => 'invalid params']); exit;
}

$stmt = $pdo->prepare("
  SELECT check_in, check_out
  FROM attendance
  WHERE user_id = :u AND check_date = :d
  LIMIT 1
");
$stmt->execute([':u'=>$user_id, ':d'=>$date]);
$row = $stmt->fetch();

echo json_encode([
  'check_in'  => $row['check_in']  ?? null,
  'check_out' => $row['check_out'] ?? null,
]);
