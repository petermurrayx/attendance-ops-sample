<?php
require __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

$pdo = db();

// Make a 6-digit zero-padded code like "000123"
function make_client_code(): string {
  return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

for ($i = 0; $i < 50; $i++) {
  $code = make_client_code();
  $st = $pdo->prepare("SELECT 1 FROM clients WHERE client_code = ? LIMIT 1");
  $st->execute([$code]);
  if (!$st->fetch()) {
    echo json_encode(['client_code' => $code], JSON_UNESCAPED_UNICODE);
    exit;
  }
}
http_response_code(429);
echo json_encode(['error' => 'generate_failed'], JSON_UNESCAPED_UNICODE);
