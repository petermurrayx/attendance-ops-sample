<?php
require __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');

$auth = require_api_auth();
$hdr  = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
preg_match('/Bearer\s+([A-Za-z0-9\-_]+)/', $hdr, $m);
$hash = hash('sha256', $m[1]);

$pdo = db();
$pdo->prepare("UPDATE api_tokens SET revoked=1 WHERE token_hash = :h")->execute([':h'=>$hash]);
echo json_encode(['status'=>'ok']);
