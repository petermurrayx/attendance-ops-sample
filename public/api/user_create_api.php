<?php
require __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');
$auth = require_api_auth();               // ← validates Bearer and returns client_id/role
$clientId = $auth['client_id'];           // ← scope by this
$clientName = $auth['client_name'] ?? null;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

$pdo = db();

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: 'null', true);

if (!is_array($data)) {
  http_response_code(400);
  echo json_encode(['error' => 'invalid_json']);
  exit;
}

$username   = trim($data['username'] ?? '');
$email      = trim($data['email'] ?? '');
$nfc_id     = trim($data['nfc_id'] ?? '');
$client_id  = $clientId !== null ? (int)$clientId : null; // enforce authenticated client
$clientName = $data['client_name'] ?? $clientName;

$errors = [];
if ($username === '') $errors[] = 'username required';
if ($email    === '') $errors[] = 'email required';
if ($nfc_id   === '') $errors[] = 'nfc_id required';
if ($client_id !== null && !is_int($client_id)) $errors[] = 'client_id must be numeric';

if ($errors) {
  http_response_code(400);
  echo json_encode(['error' => 'validation', 'details' => $errors], JSON_UNESCAPED_UNICODE);
  exit;
}

try {
  // optional: check duplicates first for cleaner messages
  $chk = $pdo->prepare("SELECT 
      SUM(email = :e)  AS email_dup,
      SUM(nfc_id = :n) AS nfc_dup
    FROM users WHERE email = :e OR nfc_id = :n
  ");
  $chk->execute([':e'=>$email, ':n'=>$nfc_id]);
  $dup = $chk->fetch();

  if (($dup['email_dup'] ?? 0) > 0) {
    http_response_code(409);
    echo json_encode(['error'=>'conflict', 'field'=>'email', 'message'=>'email already exists']);
    exit;
  }
  if (($dup['nfc_dup'] ?? 0) > 0) {
    http_response_code(409);
    echo json_encode(['error'=>'conflict', 'field'=>'nfc_id', 'message'=>'nfc_id already exists']);
    exit;
  }

  $stmt = $pdo->prepare("
    INSERT INTO users (username, email, nfc_id, client_id, nfc_settings)
    VALUES (:u, :e, :n, :cid, :s)
  ");
  $stmt->execute([
    ':u' => $username,
    ':e' => $email,
    ':n' => $nfc_id,
    ':cid' => $client_id,
    ':s' => json_encode([
      'created_via' => 'mobile_api',
      'client_name' => $clientName
    ], JSON_UNESCAPED_UNICODE)
  ]);

  echo json_encode(['status'=>'ok', 'id' => (int)$pdo->lastInsertId()], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
  // falls back to DB uniqueness (uq_email / uq_nfc_id) if raced
  http_response_code(500);
  echo json_encode(['error'=>'db_error', 'message'=>$e->getMessage()]);
}
