<?php
require __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

$pdo = db();

// Pattern: NFC + 6 digits + 1 uppercase letter (e.g., NFC123456B)
function make_candidate(): string {
  $digits = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  $letter = chr(random_int(65, 90)); // A-Z
  return "NFC{$digits}{$letter}";
}

for ($i = 0; $i < 20; $i++) {
  $candidate = make_candidate();
  $stmt = $pdo->prepare("SELECT 1 FROM users WHERE nfc_id = ? LIMIT 1");
  $stmt->execute([$candidate]);
  if (!$stmt->fetch()) {
    echo json_encode(['nfc_id' => $candidate]);
    exit;
  }
}

http_response_code(429);
echo json_encode(['error' => 'Could not generate unique NFC-ID, try again']);
