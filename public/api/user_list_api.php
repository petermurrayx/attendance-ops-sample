<?php
require __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');
$auth = require_api_auth();               // ← validates Bearer and returns client_id/role
$clientId = $auth['client_id'];           // ← scope by this

header('Access-Control-Allow-Origin: *');

$pdo = db();

$limit    = isset($_GET['limit'])  && ctype_digit($_GET['limit'])  ? (int)$_GET['limit']  : 200;
$offset   = isset($_GET['offset']) && ctype_digit($_GET['offset']) ? (int)$_GET['offset'] : 0;

$sql = "SELECT id, username, email, nfc_id, client_id FROM users";
$params = [];
if ($clientId !== null) {
  $sql .= " WHERE client_id = :cid";
  $params[':cid'] = (int)$clientId;
}
$sql .= " ORDER BY id DESC LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
foreach ($params as $k=>$v) $stmt->bindValue($k, $v, PDO::PARAM_INT);
$stmt->execute();

echo json_encode([
  'items'  => $stmt->fetchAll(),
  'limit'  => $limit,
  'offset' => $offset
], JSON_UNESCAPED_UNICODE);
