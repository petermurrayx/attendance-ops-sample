<?php
require __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

$pdo = db();

// Accept JSON or form-data
$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: 'null', true);

$nfc_id   = $_POST['nfc_id'] ?? ($payload['nfc_id'] ?? null);
$username = $payload['username'] ?? null; // only used for auto-create
$email    = $payload['email'] ?? null;    // only used for auto-create

if (!$nfc_id) {
  http_response_code(400);
  echo json_encode(['error' => 'nfc_id required']);
  exit;
}

// Find user by NFC-ID
$stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE nfc_id = :n LIMIT 1");
$stmt->execute([':n' => $nfc_id]);
$user = $stmt->fetch();

if (!$user) {
  // Optional auto-create if JSON included username+email
  if ($username && $email) {
    try {
      $insUser = $pdo->prepare("
        INSERT INTO users (username, email, nfc_id, nfc_settings)
        VALUES (:u, :e, :n, :s)
      ");
      $insUser->execute([
        ':u' => $username,
        ':e' => $email,
        ':n' => $nfc_id,
        ':s' => json_encode(['auto_created' => true], JSON_UNESCAPED_UNICODE),
      ]);
      $user = ['id' => (int)$pdo->lastInsertId(), 'username' => $username, 'email' => $email];
    } catch (PDOException $e) {
      http_response_code(500);
      echo json_encode(['error' => 'failed_to_create_user', 'message' => $e->getMessage()]);
      exit;
    }
  } else {
    http_response_code(404);
    echo json_encode(['error' => 'user_not_found']);
    exit;
  }
}

$userId = (int)$user['id'];
$today  = date('Y-m-d');

try {
  // 1) Idempotent CHECK-IN (ignore dup for same day)
  $ins = $pdo->prepare("
    INSERT IGNORE INTO attendance (user_id, check_date, check_in)
    VALUES (:u, :d, NOW())
  ");
  $ins->execute([':u' => $userId, ':d' => $today]);

  if ($ins->rowCount() === 1) {
    // check-in happened
    $time = date('H:i');
    if (!empty($user['email'])) {
      sendMail(
        $user['email'],
        "【NFC出席】入室: {$user['username']} {$time}",
        "<p>{$user['username']} さんが <strong>{$time}</strong> に入室しました。</p><p>日付: {$today}</p>"
      );
    }
    echo json_encode(['status' => 'check_in', 'user' => $user['username'], 'time' => $time]);
    exit;
  }

  // 2) If already present, attempt CHECK-OUT (only if not set yet)
  $upd = $pdo->prepare("
    UPDATE attendance
       SET check_out = NOW()
     WHERE user_id = :u AND check_date = :d AND check_out IS NULL
  ");
  $upd->execute([':u' => $userId, ':d' => $today]);

  if ($upd->rowCount() === 1) {
    $time = date('H:i');
    if (!empty($user['email'])) {
      sendMail(
        $user['email'],
        "【NFC出席】退室: {$user['username']} {$time}",
        "<p>{$user['username']} さんが <strong>{$time}</strong> に退室しました。</p><p>日付: {$today}</p>"
      );
    }
    echo json_encode(['status' => 'check_out', 'user' => $user['username'], 'time' => $time]);
    exit;
  }

  // 3) Nothing changed
  echo json_encode(['status' => 'already_recorded', 'user' => $user['username']]);
} catch (PDOException $e) {
  http_response_code(500);
  echo json_encode(['error' => 'db_error', 'message' => $e->getMessage()]);
}
