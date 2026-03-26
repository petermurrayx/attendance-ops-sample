<?php
require_once __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');

$auth = require_api_auth();
$hash = hash('sha256', $auth['raw_token']);

$pdo = db();
$pdo->prepare("UPDATE api_tokens SET revoked=1 WHERE token_hash = :h")->execute([':h'=>$hash]);
echo json_encode(['status'=>'ok']);
