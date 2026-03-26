<?php
require __DIR__ . '/../config.php';
header('Content-Type: text/plain; charset=utf-8');

$pdo = db();

$id          = $_POST['id']          ?? '';
$client_code = trim($_POST['client_code'] ?? '');
$name        = trim($_POST['name'] ?? '');
$contact     = trim($_POST['contact'] ?? '');
$usage_limit = $_POST['usage_limit'] ?? '可能';

// --- ADDED: Collect login_email and password ---
$login_email = trim($_POST['login_email'] ?? '');
$password    = $_POST['password'] ?? '';
// ------------------------------------------------

if ($client_code === '' || $name === '') {
  http_response_code(400);
  exit("必須項目が不足しています（クライアントID / クライアント名）");
}

// check duplicate client_code (exclude self when editing)
$dupSql = "SELECT id FROM clients WHERE client_code = :code";
$params = [':code' => $client_code];
if ($id !== '' && ctype_digit($id)) {
  $dupSql .= " AND id <> :id";
  $params[':id'] = (int)$id;
}
$dup = $pdo->prepare($dupSql);
$dup->execute($params);
if ($dup->fetch()) {
  http_response_code(409);
  exit("このクライアントID（{$client_code}）は既に存在します。");
}

try {
  if ($id !== '' && ctype_digit($id)) {
    // update
    
    // --- UPDATED: Construct the SET clause and parameters for update ---
    $set = "client_code = :code, name = :name, contact = :contact, usage_limit = :usage, login_email = :email";
    $params = [
      ':code' => $client_code,
      ':name' => $name,
      ':contact' => $contact,
      ':usage' => $usage_limit,
      ':email' => ($login_email ?: null), // Use NULL if empty string
      ':id' => (int)$id
    ];
    
    // if password provided on edit → update hash
    if ($password) {
      $set .= ", password_hash = :phash";
      $params[':phash'] = password_hash($password, PASSWORD_DEFAULT);
    }

    $stmt = $pdo->prepare("UPDATE clients SET $set WHERE id = :id");
    $stmt->execute($params);
    // --------------------------------------------------------------------
    
    echo "更新しました";
    
  } else {
    // insert
    
    // --- UPDATED: Use the new INSERT statement for login_email and password_hash ---
    $stmt = $pdo->prepare("
      INSERT INTO clients (client_code, name, contact, usage_limit, login_email, password_hash)
      VALUES (:code, :name, :contact, :usage, :email, :phash)
    ");
    
    // Hash password if provided, otherwise NULL. Use NULL for empty email.
    $stmt->execute([
      ':code' => $client_code,
      ':name' => $name,
      ':contact' => $contact,
      ':usage' => $usage_limit,
      ':email' => ($login_email ?: null),
      ':phash' => ($password ? password_hash($password, PASSWORD_DEFAULT) : null)
    ]);
    // --------------------------------------------------------------------------------
    
    echo "登録しました (ID: ".$pdo->lastInsertId().")";
  }
} catch (Throwable $e) {
  http_response_code(500);
  exit("保存に失敗しました: " . $e->getMessage());
}