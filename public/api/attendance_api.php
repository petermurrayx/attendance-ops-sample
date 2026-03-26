<?php
require __DIR__ . '/api_auth.php';
header('Content-Type: application/json; charset=utf-8');
$auth = require_api_auth();               // ← validates Bearer and returns client_id/role
$clientId = $auth['client_id'];           // ← scope by this

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

$pdo = db();
// Ensure server TZ is correct for your business rules
date_default_timezone_set('Asia/Tokyo');

// Accept JSON or form
$raw  = file_get_contents('php://input');
$data = $raw ? json_decode($raw, true) : null;

$nfc_id = $_POST['nfc_id'] ?? ($data['nfc_id'] ?? null);
$mode   = $_POST['mode']   ?? ($data['mode']   ?? null); // "in" or "out"

// (optional for auto-create; you can remove if not using)
$username = $data['username'] ?? null;
$email    = $data['email']    ?? null;

if (!$nfc_id) {
  http_response_code(400);
  echo json_encode(['error' => 'nfc_id required']);
  exit;
}
if ($mode !== 'in' && $mode !== 'out') {
  http_response_code(400);
  echo json_encode(['error' => 'mode must be "in" or "out"']);
  exit;
}

// Find user by NFC
$stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE nfc_id = :n LIMIT 1");
$stmt->execute([':n' => $nfc_id]);
$user = $stmt->fetch();

if (!$user) {
  // (Optional) auto-create if enough info provided
  if ($username && $email) {
    try {
      $insU = $pdo->prepare("
        INSERT INTO users (username, email, nfc_id, nfc_settings)
        VALUES (:u,:e,:n,:s)
      ");
      $insU->execute([
        ':u'=>$username, ':e'=>$email, ':n'=>$nfc_id,
        ':s'=> json_encode(['auto_created'=>true], JSON_UNESCAPED_UNICODE)
      ]);
      $user = ['id'=>$pdo->lastInsertId(), 'username'=>$username, 'email'=>$email];
    } catch (PDOException $e) {
      http_response_code(404);
      echo json_encode(['error'=>'user_not_found']);
      exit;
    }
  } else {
    http_response_code(404);
    echo json_encode(['error'=>'user_not_found']);
    exit;
  }
}

$userId = (int)$user['id'];
$today  = date('Y-m-d');

try {
  if ($mode === 'in') {
    // 1) BLOCK if there is ANY open attendance (user forgot to check out)
    $open = $pdo->prepare("
      SELECT id, check_date, check_in
      FROM attendance
      WHERE user_id = :u AND check_out IS NULL
      ORDER BY check_date DESC, id DESC
      LIMIT 1
    ");
    $open->execute([':u'=>$userId]);
    $openRow = $open->fetch();

    if ($openRow) {
      echo json_encode([
        'status' => 'requires_checkout_first',
        'message'=> '前回の退室が未処理です。先に「退室」を実行してください。',
        'open'   => [
          'id'         => (int)$openRow['id'],
          'check_date' => $openRow['check_date'],
          'check_in'   => $openRow['check_in'],
        ]
      ], JSON_UNESCAPED_UNICODE);
      exit;
    }

    // 2) Create today's row (idempotent per unique (user_id, check_date))
    $ins = $pdo->prepare("
      INSERT IGNORE INTO attendance (user_id, check_date, check_in)
      VALUES (:u, :d, NOW())
    ");
    $ins->execute([':u'=>$userId, ':d'=>$today]);

    if ($ins->rowCount() === 1) {
      $time = date('H:i');

      // email 入室
      if (!empty($user['email'])) {
        sendMail(
          $user['email'],
          "【NFC出席】入室: {$user['username']} {$time}",
          "<p>{$user['username']} さんが <strong>{$time}</strong> に入室しました。</p><p>日付: {$today}</p>"
        );
      }

      echo json_encode(['status'=>'check_in','user'=>$user['username'],'date'=>$today,'time'=>$time], JSON_UNESCAPED_UNICODE);
      exit;
    }

    // Already has a row for today (maybe checked in already)
    echo json_encode(['status'=>'already_checked_in_today','user'=>$user['username'],'date'=>$today], JSON_UNESCAPED_UNICODE);
    exit;
  }

  // mode === 'out'
  // Close the MOST RECENT open record (any date) to support "catch-up checkout"
  $sel = $pdo->prepare("
    SELECT id, check_date, check_in
    FROM attendance
    WHERE user_id = :u AND check_out IS NULL
    ORDER BY check_date DESC, id DESC
    LIMIT 1
  ");
  $sel->execute([':u'=>$userId]);
  $row = $sel->fetch();

  if (!$row) {
    // No open record to close
    echo json_encode(['status'=>'no_open_record','user'=>$user['username']], JSON_UNESCAPED_UNICODE);
    exit;
  }

  $upd = $pdo->prepare("UPDATE attendance SET check_out = NOW() WHERE id = :id");
  $upd->execute([':id'=>(int)$row['id']]);

  if ($upd->rowCount() === 1) {
    $time = date('H:i');

    // email 退室
    if (!empty($user['email'])) {
      sendMail(
        $user['email'],
        "【NFC出席】退室: {$user['username']} {$time}",
        "<p>{$user['username']} さんが <strong>{$time}</strong> に退室しました。</p><p>日付: {$row['check_date']}</p>"
      );
    }

    echo json_encode([
      'status'     => 'check_out',
      'user'       => $user['username'],
      'date'       => $row['check_date'], // the in-day (could be yesterday)
      'closed_at'  => $time
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }

  // Fallback (rare)
  echo json_encode(['status'=>'no_change'], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
  http_response_code(500);
  echo json_encode(['error'=>'db_error','message'=>$e->getMessage()]);
}
