<?php
require __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');
$auth = require_api_auth();               // ← validates Bearer and returns client_id/role
$clientId = $auth['client_id'];           // ← scope by this

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

$pdo = db();

// Pattern: NFC + 6 digits + 1 uppercase letter (e.g., NFC123456B)
function make_candidate(): string {
  $digits = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  $letter = chr(random_int(65, 90)); // A-Z
  return "NFC{$digits}{$letter}";
}

// Optional: allow generating multiple, capped (default 1, max 10)
$count = isset($_GET['count']) && ctype_digit($_GET['count']) ? (int)$_GET['count'] : 1;
$count = max(1, min(10, $count));

$out = [];
$attempts = 0;
$needed = $count;

while ($needed > 0 && $attempts < 200) { // safety cap
  $attempts++;
  $candidate = make_candidate();
  $stmt = $pdo->prepare("SELECT 1 FROM users WHERE nfc_id = ? LIMIT 1");
  $stmt->execute([$candidate]);
  if (!$stmt->fetch()) {
    $out[] = $candidate;
    $needed--;
  }
}

if (count($out) === $count) {
  echo json_encode(
    $count === 1 ? ['nfc_id' => $out[0]] : ['nfc_ids' => $out],
    JSON_UNESCAPED_UNICODE
  );
} else {
  http_response_code(429);
  echo json_encode(['error' => 'Could not generate unique NFC-ID(s), try again'], JSON_UNESCAPED_UNICODE);
}
