<?php
require __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');

$pdo = db();
$raw = file_get_contents('php://input');
$in  = $raw ? json_decode($raw, true) : $_POST;
$email = trim($in['email'] ?? '');
$pw    = $in['password'] ?? '';

if ($email === '' || $pw === '') {
  http_response_code(400); echo json_encode(['error'=>'email_and_password_required']); exit;
}

// Client login (using clients.login_email/password_hash)
$st = $pdo->prepare("SELECT id, name, login_email, password_hash FROM clients WHERE login_email = :e LIMIT 1");
$st->execute([':e'=>$email]);
$c = $st->fetch();

if (!$c || empty($c['password_hash']) || !password_verify($pw, $c['password_hash'])) {
  http_response_code(401); echo json_encode(['error'=>'invalid_credentials']); exit;
}

$token = issue_token((int)$c['id'], 'client', '+30 days'); // adjust TTL as needed
echo json_encode([
  'token'   => $token['token'],
  'expires' => $token['expires_at'],
  'client'  => ['id'=>(int)$c['id'],'name'=>$c['name']]
], JSON_UNESCAPED_UNICODE);
