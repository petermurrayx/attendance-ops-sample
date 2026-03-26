<?php
require __DIR__ . '/../config.php';
$pdo = db();

$id         = $_POST['id'] ?? '';
$username   = $_POST['username'] ?? '';
$client_id  = $_POST['client_id'] ?? '';
$email      = $_POST['email'] ?? '';
$nfc_id     = $_POST['nfc_id'] ?? '';
$nfc_json   = $_POST['nfc_settings'] ?? '';
$can_work_overnight = isset($_POST['can_work_overnight']) && $_POST['can_work_overnight'] == '1' ? 1 : 0;
$nfc_access = isset($_POST['nfc_access']) && $_POST['nfc_access'] == '1' ? 1 : 0;
$qr_access = isset($_POST['qr_access']) && $_POST['qr_access'] == '1' ? 1 : 0;

if (!$username || !$client_id || !$email || !$nfc_id) {
  http_response_code(400);
  exit('❌ 必須項目が足りません');
}

// Normalize JSON field (null if empty)
$nfc_settings = null;
if (trim($nfc_json) !== '') {
  $nfc_settings = $nfc_json; // assume valid json; DB column is JSON type
}

// Audit logging functions
function logUserChange($pdo, $userId, $field, $oldValue, $newValue, $clientId = null) {
    $pdo->prepare("
        INSERT INTO user_edit_audit (user_id, edited_by_client_id, field_changed, old_value, new_value, ip_address, user_agent)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ")->execute([
        $userId,
        $clientId,
        $field,
        $oldValue,
        $newValue,
        $_SERVER['REMOTE_ADDR'] ?? null,
        $_SERVER['HTTP_USER_AGENT'] ?? null
    ]);
}

function sendEditNotification($pdo, $user, $changes) {
    if (empty($changes)) return;

    $changeList = implode("\n", $changes);
    $editDate = date('Y-m-d H:i');

    // Email to user
    if (!empty($user['email'])) {
        sendMail(
            $user['email'],
            "【NFC出席】アカウント情報変更通知",
            "<p>{$user['username']} さん、</p>
             <p>あなたのアカウント情報が <strong>{$editDate}</strong> に変更されました。</p>
             <p><strong>変更内容:</strong></p>
             <pre>" . htmlspecialchars($changeList) . "</pre>
             <p>心当たりがない場合は、すぐに管理者に連絡してください。</p>"
        );
    }

    // Email to client
    if (!empty($user['client_id'])) {
        $clientStmt = $pdo->prepare("SELECT login_email, name FROM clients WHERE id = ?");
        $clientStmt->execute([$user['client_id']]);
        $client = $clientStmt->fetch();

        if ($client && !empty($client['login_email'])) {
            sendMail(
                $client['login_email'],
                "【NFC出席】ユーザー情報変更 - {$user['username']}",
                "<p><strong>{$user['username']}</strong> のアカウント情報が {$editDate} に変更されました。</p>
                 <p><strong>変更内容:</strong></p>
                 <pre>" . htmlspecialchars($changeList) . "</pre>"
            );
        }
    }
}

try {
  if ($id) {
    // Fetch old values for comparison
    $oldStmt = $pdo->prepare("SELECT username, email, can_work_overnight, nfc_access, qr_access FROM users WHERE id = ?");
    $oldStmt->execute([(int)$id]);
    $oldUser = $oldStmt->fetch();

    // Update user
    $stmt = $pdo->prepare("
      UPDATE users
      SET username=?, client_id=?, email=?, nfc_id=?, nfc_settings=?, can_work_overnight=?, nfc_access=?, qr_access=?
      WHERE id=?
    ");
    $stmt->execute([$username, (int)$client_id, $email, $nfc_id, $nfc_settings, $can_work_overnight, $nfc_access, $qr_access, (int)$id]);

    // Track changes for audit log
    $changes = [];
    $clientId = null; // Could be set from session if you track which client edited

    if ($oldUser) {
      if ($oldUser['username'] !== $username) {
        logUserChange($pdo, (int)$id, 'username', $oldUser['username'], $username, $clientId);
        $changes[] = "ユーザー名: {$oldUser['username']} → {$username}";
      }
      if ($oldUser['email'] !== $email) {
        logUserChange($pdo, (int)$id, 'email', $oldUser['email'], $email, $clientId);
        $changes[] = "メール: {$oldUser['email']} → {$email}";
      }
      if ((bool)$oldUser['can_work_overnight'] !== (bool)$can_work_overnight) {
        logUserChange($pdo, (int)$id, 'can_work_overnight', $oldUser['can_work_overnight'], $can_work_overnight, $clientId);
        $changes[] = "夜勤: " . ($can_work_overnight ? '有効' : '無効');
      }
      if ((bool)$oldUser['nfc_access'] !== (bool)$nfc_access) {
        logUserChange($pdo, (int)$id, 'nfc_access', $oldUser['nfc_access'], $nfc_access, $clientId);
        $changes[] = "NFCアクセス: " . ($nfc_access ? '有効' : '無効');
      }
      if ((bool)$oldUser['qr_access'] !== (bool)$qr_access) {
        logUserChange($pdo, (int)$id, 'qr_access', $oldUser['qr_access'], $qr_access, $clientId);
        $changes[] = "QRアクセス: " . ($qr_access ? '有効' : '無効');
      }

      // Send notifications if changes were made
      if (!empty($changes)) {
        $userWithClient = array_merge($oldUser, ['client_id' => $client_id, 'username' => $username, 'email' => $email]);
        sendEditNotification($pdo, $userWithClient, $changes);
      }
    }

    echo "✅ ユーザーを更新しました";
  } else {
    $stmt = $pdo->prepare("
      INSERT INTO users (username, client_id, email, nfc_id, nfc_settings, can_work_overnight, nfc_access, qr_access)
      VALUES (?,?,?,?,?,?,?,?)
    ");
    $stmt->execute([$username, (int)$client_id, $email, $nfc_id, $nfc_settings, $can_work_overnight, $nfc_access, $qr_access]);
    echo "✅ ユーザーを追加しました";
  }
} catch (PDOException $e) {
  // Common uniqueness errors
  if (str_contains($e->getMessage(), 'uq_email')) {
    http_response_code(409); exit('❌ そのメールアドレスは既に存在します');
  }
  if (str_contains($e->getMessage(), 'uq_nfc_id')) {
    http_response_code(409); exit('❌ そのNFC-IDは既に存在します');
  }
  http_response_code(500); exit('❌ 保存に失敗しました: '.$e->getMessage());
}
